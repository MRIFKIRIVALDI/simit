<?php
declare(strict_types=1);

// CLI only: preview by default; no web endpoint and no automatic seeding.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
use Simit\Core\Database;

function logbookArg(array $args, string $key): ?string {
    foreach ($args as $arg) if (str_starts_with($arg,$key.'=')) return substr($arg,strlen($key)+1);
    return null;
}

$pdo = null;
$locked = false;
try {
    if (env('APP_ENV') !== 'local' || !in_array(env('DB_HOST'),['localhost','127.0.0.1','::1'],true)) throw new RuntimeException('Importir ini hanya untuk database lokal.');
    $file = logbookArg($argv,'--file');
    if (!$file || !is_file($file)) throw new RuntimeException('Gunakan --file=manifest.json --rifki-id=ID --hawari-id=ID. Default hanya pratinjau.');
    $bytes = file_get_contents($file);
    $hash = hash('sha256',$bytes);
    $manifest = json_decode($bytes,true,512,JSON_THROW_ON_ERROR);
    if (($manifest['version']??0)!==1 || empty($manifest['tasks'])) throw new RuntimeException('Manifest tidak valid.');
    $apply = in_array('--apply',$argv,true);
    if ($apply && !hash_equals($hash,(string)logbookArg($argv,'--reviewed-sha256'))) throw new RuntimeException('Jalankan pratinjau lebih dahulu dan gunakan --reviewed-sha256 dari hasil pratinjau.');
    $pdo=Database::connection();
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='mysql') throw new RuntimeException('Importir membutuhkan MySQL/MariaDB.');
    $lock=$pdo->query("SELECT GET_LOCK('simit_import_task_logbooks',10)");
    if ((int)$lock->fetchColumn()!==1) throw new RuntimeException('Importir logbook lain sedang berjalan.');
    $locked=true;
    $owners=[];
    foreach (['rifki','hawari'] as $owner) {
        $id=filter_var(logbookArg($argv,'--'.$owner.'-id'),FILTER_VALIDATE_INT);
        if (!$id || $id<1) throw new RuntimeException('ID akun '.$owner.' wajib ditentukan.');
        $stmt=$pdo->prepare('SELECT id,name,is_active FROM users WHERE id=?'); $stmt->execute([$id]); $user=$stmt->fetch();
        if (!$user || !$user['is_active'] || !preg_match('/\b'.preg_quote($owner,'/').'\b/i',$user['name'])) throw new RuntimeException('Identitas akun '.$owner.' tidak cocok atau tidak aktif.');
        $owners[$owner]=$user;
    }
    if ($owners['rifki']['id']===$owners['hawari']['id']) throw new RuntimeException('Pemilik harus berbeda.');
    $counts=['rifki'=>0,'hawari'=>0]; $minutes=$counts; $fingerprints=[]; $pending=[]; $skipped=[];
    $markerQuery=$pdo->prepare("SELECT a.entity_id,t.id,t.assignee_id FROM audit_logs a LEFT JOIN tasks t ON t.id=a.entity_id WHERE a.action='import_logbook' AND a.entity_type='tasks' AND a.detail=?");
    $existingQuery=$pdo->prepare('SELECT id FROM tasks WHERE assignee_id=? AND due_at=? AND title=? AND description=? AND category=? AND estimate_minutes=?');
    foreach ($manifest['tasks'] as $row) {
        $owner=$row['owner']??'';
        if (!isset($owners[$owner])) throw new RuntimeException('Pemilik tidak dikenali.');
        foreach (['title','description','instructions','result','category','due_at','fingerprint','key'] as $field) if (!is_string($row[$field]??null) || trim($row[$field])==='') throw new RuntimeException('Kolom kosong: '.$field);
        if (mb_strlen($row['title'])>255 || mb_strlen($row['category'])>100) throw new RuntimeException('Panjang judul/kategori melebihi kolom database.');
        foreach (['description','instructions','result'] as $field) if (strlen($row[$field])>65535) throw new RuntimeException('Teks terlalu panjang: '.$field);
        $date=DateTimeImmutable::createFromFormat('!Y-m-d',$row['due_at']);
        if (!$date || $date->format('Y-m-d')!==$row['due_at']) throw new RuntimeException('Tanggal tidak valid.');
        if (!is_int($row['estimate_minutes']) || $row['estimate_minutes']<1 || $row['estimate_minutes']>4294967295) throw new RuntimeException('Estimasi tidak valid.');
        if ($row['status']!=='Selesai' || !in_array($row['priority'],['Tinggi','Sedang','Rendah'],true)) throw new RuntimeException('Status/prioritas tidak valid.');
        $identity=[$owner,$row['due_at'],$row['title'],$row['description'],$row['category'],$row['estimate_minutes'],$row['notes']??''];
        $fingerprint=hash('sha256',json_encode($identity,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        if (!hash_equals($fingerprint,$row['fingerprint']) || isset($fingerprints[$fingerprint])) throw new RuntimeException('Fingerprint tidak sesuai/duplikat: '.$row['key']);
        $fingerprints[$fingerprint]=true; $counts[$owner]++; $minutes[$owner]+=$row['estimate_minutes'];
        $row['assignee_id']=(int)$owners[$owner]['id'];
        $markerQuery->execute(['logbook:v1:'.$fingerprint]); $markers=$markerQuery->fetchAll();
        if ($markers) {
            if (count($markers)!==1 || !$markers[0]['id'] || (int)$markers[0]['assignee_id']!==$row['assignee_id']) throw new RuntimeException('Riwayat impor berubah; tinjau manual: '.$row['key']);
            $skipped[]=['key'=>$row['key'],'id'=>$markers[0]['id'],'reason'=>'Sudah diimpor']; continue;
        }
        $existingQuery->execute([$row['assignee_id'],$row['due_at'],$row['title'],$row['description'],$row['category'],$row['estimate_minutes']]);
        $existing=$existingQuery->fetchAll(PDO::FETCH_COLUMN);
        if ($existing) { $skipped[]=['key'=>$row['key'],'id'=>$existing[0],'reason'=>'Aktivitas sudah ada; tidak ditimpa']; continue; }
        $pending[]=$row;
    }
    foreach ($counts as $owner=>$count) if ($count!==($manifest['summary'][$owner]['count']??null) || $minutes[$owner]!==($manifest['summary'][$owner]['minutes']??null)) throw new RuntimeException('Jumlah/estimasi tidak cocok dengan sumber.');
    echo json_encode(['mode'=>$apply?'APPLY':'PREVIEW','database'=>$pdo->query('SELECT DATABASE()')->fetchColumn(),'owners'=>$owners,'counts'=>$counts,'minutes'=>$minutes,'new'=>count($pending),'skipped'=>count($skipped),'reviewed_sha256'=>$hash],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
    if (!$apply || !$pending) exit(0);

    // Full rows of affected tables only; no user credentials are copied.
    $pdo->beginTransaction();
    $backup=['manifest_sha256'=>$hash,'database'=>$pdo->query('SELECT DATABASE()')->fetchColumn(),'created_at'=>date(DATE_ATOM),'tables'=>[]];
    foreach (['tasks','audit_logs','notifications','task_status_history'] as $table) $backup['tables'][$table]=$pdo->query('SELECT * FROM '.$table)->fetchAll();
    $folder=BASE_PATH.'/storage/backups';
    if (!is_dir($folder) && !mkdir($folder,0775,true)) throw new RuntimeException('Folder backup gagal dibuat.');
    $backupPath=$folder.'/logbook-before-'.date('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
    $encoded=json_encode($backup,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    if (file_put_contents($backupPath,$encoded,LOCK_EX)!==strlen($encoded)) throw new RuntimeException('Backup gagal ditulis; impor dibatalkan.');
    $next=1;
    foreach ($pdo->query('SELECT number FROM tasks')->fetchAll(PDO::FETCH_COLUMN) as $number) if (preg_match('/^TSK-(\d+)$/',$number,$m)) $next=max($next,(int)$m[1]+1);
    $insert=$pdo->prepare("INSERT INTO tasks(number,title,description,instructions,category,priority,estimate_minutes,assignee_id,status,due_at,result) VALUES(?,?,?,?,?,?,?,?,'Selesai',?,?)");
    $audit=$pdo->prepare("INSERT INTO audit_logs(user_id,action,entity_type,entity_id,detail) VALUES(NULL,'import_logbook','tasks',?,?)");
    $history=$pdo->prepare("INSERT INTO task_status_history(task_id,from_status,to_status,changed_by,note) VALUES(?,NULL,'Selesai',NULL,?)");
    $receipt=[];
    foreach ($pending as $row) {
        $number='TSK-'.str_pad((string)$next++,3,'0',STR_PAD_LEFT);
        $insert->execute([$number,$row['title'],$row['description'],$row['instructions'],$row['category'],$row['priority'],$row['estimate_minutes'],$row['assignee_id'],$row['due_at'],$row['result']]);
        $id=(int)$pdo->lastInsertId();
        $audit->execute([$id,'logbook:v1:'.$row['fingerprint']]);
        $history->execute([$id,'Impor riwayat logbook '.$row['owner'].'; '.$row['source_file'].'; '.$row['sheet'].' baris '.$row['row'].'. Status Selesai sesuai instruksi pemilik proyek; bukan ACC baru.']);
        $receipt[]=['id'=>$id,'number'=>$number,'owner'=>$row['owner'],'source_key'=>$row['key'],'fingerprint'=>$row['fingerprint']];
    }
    $verify=$pdo->prepare("SELECT COUNT(*) FROM tasks t JOIN audit_logs a ON a.entity_id=t.id AND a.entity_type='tasks' AND a.action='import_logbook' WHERE a.detail=? AND t.assignee_id=? AND t.status='Selesai' AND t.due_at=? AND t.estimate_minutes=?");
    foreach ($pending as $row) {
        $verify->execute(['logbook:v1:'.$row['fingerprint'],$row['assignee_id'],$row['due_at'],$row['estimate_minutes']]);
        if ((int)$verify->fetchColumn()!==1) throw new RuntimeException('Verifikasi gagal; semua insert dibatalkan.');
    }
    $pdo->commit();
    $receiptPath=dirname($backupPath).'/logbook-receipt-'.basename($backupPath);
    if (file_put_contents($receiptPath,json_encode(['backup'=>$backupPath,'manifest_sha256'=>$hash,'inserted'=>$receipt],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX)===false) fwrite(STDERR,"Receipt gagal ditulis; data sudah commit dan riwayat tersedia di audit_logs.\n");
    echo 'COMMITTED: '.count($receipt).' tugas. Backup: '.$backupPath.PHP_EOL;
} catch (Throwable $e) {
    if ($pdo && $pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR,'GAGAL: '.$e->getMessage().PHP_EOL); exit(1);
} finally {
    if ($locked && $pdo) $pdo->query("SELECT RELEASE_LOCK('simit_import_task_logbooks')");
}
