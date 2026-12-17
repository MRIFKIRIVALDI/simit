<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require dirname(__DIR__).'/bootstrap.php';
use Simit\Core\{Database,Sort};
use Simit\Policies\TaskPolicy;

function checkLogbook(bool $ok,string $message): void { if (!$ok) throw new RuntimeException($message); }
function renderLogbookView(string $view,array $data): string {
    extract($data,EXTR_SKIP); ob_start();
    try { require BASE_PATH.'/src/Views/'.$view.'.php'; return (string)ob_get_contents(); }
    finally { ob_end_clean(); }
}

try {
    $manifest=json_decode(file_get_contents($argv[1]??BASE_PATH.'/storage/imports/logbook/manifest.json'),true,512,JSON_THROW_ON_ERROR);
    $pdo=Database::connection();
    $find=$pdo->prepare("SELECT t.*,u.name assignee FROM audit_logs a JOIN tasks t ON t.id=a.entity_id JOIN users u ON u.id=t.assignee_id WHERE a.action='import_logbook' AND a.entity_type='tasks' AND a.detail=?");
    $owners=[]; $numbers=[]; $minutes=['rifki'=>0,'hawari'=>0]; $counts=['rifki'=>0,'hawari'=>0];
    foreach ($manifest['tasks'] as $expected) {
        $find->execute(['logbook:v1:'.$expected['fingerprint']]); $found=$find->fetchAll();
        checkLogbook(count($found)===1,'Missing/duplicated task: '.$expected['key']); $task=$found[0];
        foreach (['title','description','instructions','category','priority','estimate_minutes','status','due_at','result'] as $field) checkLogbook((string)$task[$field]===(string)$expected[$field],'Mismatch '.$field.': '.$expected['key']);
        checkLogbook((bool)preg_match('/\b'.preg_quote($expected['owner'],'/').'\b/i',$task['assignee']),'Wrong owner');
        checkLogbook($task['verified_by']===null && $task['completed_at']===null,'Invented approval/completion time');
        $owner=['id'=>(int)$task['assignee_id'],'role'=>'user'];
        checkLogbook(TaskPolicy::view($owner,$task),'Owner cannot view task');
        checkLogbook(TaskPolicy::view(['id'=>1,'role'=>'admin'],$task),'Admin cannot view task');
        checkLogbook(!TaskPolicy::view(['id'=>-1,'role'=>'user'],$task),'Unrelated user can view task');
        $html=renderLogbookView('tasks/result_v2',['task'=>$task,'attachments'=>[]]);
        foreach (['title','description','instructions','result','due_at','category'] as $field) checkLogbook(str_contains($html,e($task[$field])),'Detail does not render '.$field);
        checkLogbook(!str_contains($html,'<textarea'),'Completed history is editable as submission');
        $owners[$expected['owner']]=$owner['id']; $numbers[]=$task['number'];
        $counts[$expected['owner']]++; $minutes[$expected['owner']]+=(int)$task['estimate_minutes'];
    }
    for ($i=1;$i<count($numbers);$i++) checkLogbook((int)substr($numbers[$i],4)===(int)substr($numbers[$i-1],4)+1,'Numbers not sequential in manifest order');
    foreach ($counts as $owner=>$count) {
        checkLogbook($count===$manifest['summary'][$owner]['count'],'Count mismatch');
        checkLogbook($minutes[$owner]===$manifest['summary'][$owner]['minutes'],'Minutes mismatch');
        $_SESSION['user_id']=$owners[$owner];
        $stmt=$pdo->prepare("SELECT t.*,u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.status<>'Menunggu Verifikasi' AND (t.assignee_id IS NULL OR t.assignee_id=?) ORDER BY t.number ASC,t.id DESC");
        $stmt->execute([$owners[$owner]]); $rows=$stmt->fetchAll();
        $sort=Sort::resolve(['number'=>['Nomor','x.number']],'number','ASC');
        $html=renderLogbookView('crud/index',['module'=>'tugas','q'=>'','rows'=>$rows,'sort'=>$sort]);
        foreach ($rows as $row) checkLogbook(str_contains($html,e($row['number'])),'Task absent from list');
        echo $owner.': '.$count.' tugas; '.$minutes[$owner]." menit; list/detail/policy OK.\n";
    }
    $_SESSION=[]; session_destroy();
    echo "PASS: semua field sesuai manifest, nomor berurutan, relasi pemilik, daftar dan detail terverifikasi. Tidak ada data domain yang diubah.\n";
} catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
