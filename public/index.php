<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

use Simit\Core\{Auth,Csrf,Database,Demo,InventorySheet,LookupOptions,Sort,Sql,Upload,View};
use Simit\Policies\{AccountPolicy,AttachmentPolicy,Gate,ModulePolicy,ProfilePolicy,TaskPolicy};

$path = trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '', '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($path === 'language' && $method === 'POST') {
    Csrf::verify(); $_SESSION['lang'] = ($_POST['lang'] ?? 'id') === 'en' ? 'en' : 'id';
    $back = parse_url((string)($_SERVER['HTTP_REFERER'] ?? '/'), PHP_URL_PATH) ?: '/'; header('Location: ' . $back); exit;
}

if ($path === 'motion') {
    if ($method !== 'GET') { http_response_code(405); header('Allow: GET'); exit('Method not allowed.'); }
    View::renderStandalone('motion/index',['title'=>__('Identitas SIMIT','SIMIT Identity')]); exit;
}

if ($path === 'demo' || str_starts_with($path, 'demo/')) {
    if ($method !== 'GET') { http_response_code(405); header('Allow: GET'); exit('Demo hanya dapat dilihat.'); }
    $module=$path==='demo'?'dashboard':substr($path,5);
    $titles=['dashboard'=>'Dashboard','pc'=>__('Inventaris PC','PC Inventory'),'perangkat'=>__('Perangkat Lain','Other Devices'),'software'=>'Software','tugas'=>__('Tugas IT','IT Tasks'),'peminjaman'=>__('Peminjaman','Loans'),'chat'=>'Chat','laporan'=>__('Laporan','Reports'),'profil'=>__('Profil Saya','My Profile')];
    if(!isset($titles[$module])){http_response_code(404);exit('Demo page not found.');}
    View::renderDemo('demo/app',['title'=>$titles[$module],'module'=>$module,'demo'=>Demo::preview()]); exit;
}

if ($path === 'api' || str_starts_with($path, 'api/')) { http_response_code(404); exit('Not found.'); }

$pdo = Database::connection();

if ($path === 'login') {
    if (Auth::user()) redirect('', $method === 'POST' ? 303 : 302);
    if ($method === 'POST') {
        Csrf::verify();
        if (Auth::attempt((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''))) redirect('', 303);
        flash('error', 'Email atau kata sandi tidak sesuai.');
    }
    View::render('auth/login', ['title' => 'Masuk']); exit;
}
if ($path === 'logout' && $method === 'POST') { Csrf::verify(); Auth::logout(); redirect('login', 303); }
if ($path === '' && !Auth::user()) {
    View::render('landing/index', ['title' => __('SIMIT — Sistem Inventaris dan Manajemen IT','SIMIT — IT Inventory and Management System')]); exit;
}
Auth::requireLogin();
require BASE_PATH . '/src/Routes/loans.php';

if ($path === 'notifikasi') {
    $uid=(int)Auth::user()['id'];
    if($method==='POST'){Csrf::verify();$pdo->prepare('UPDATE notifications SET read_at=CURRENT_TIMESTAMP WHERE user_id=? AND read_at IS NULL')->execute([$uid]);flash('success',__('Semua notifikasi ditandai sudah dibaca.','All notifications marked as read.'));redirect('notifikasi');}
    $sort=Sort::resolve(['newest'=>[__('Waktu','Time'),'created_at'],'title'=>[__('Judul','Title'),'title'],'read'=>[__('Status baca','Read status'),'read_at']],'newest');
    $stmt=$pdo->prepare('SELECT * FROM notifications WHERE user_id=? ORDER BY '.$sort['order'].',id DESC LIMIT 100');$stmt->execute([$uid]);View::render('notifications/index',['title'=>__('Notifikasi','Notifications'),'rows'=>$stmt->fetchAll(),'sort'=>$sort]);exit;
}

if (preg_match('#^notifikasi/buka/(\d+)$#',$path,$m)) {
    $stmt=$pdo->prepare('SELECT link_url FROM notifications WHERE id=? AND user_id=?');$stmt->execute([(int)$m[1],Auth::user()['id']]);$notification=$stmt->fetch();
    if(!$notification){http_response_code(404);exit('Notifikasi tidak ditemukan.');}$pdo->prepare('UPDATE notifications SET read_at=COALESCE(read_at,CURRENT_TIMESTAMP) WHERE id=? AND user_id=?')->execute([(int)$m[1],Auth::user()['id']]);$target=(string)($notification['link_url']?:'/notifikasi');if(!str_starts_with($target,'/')||str_starts_with($target,'//'))$target='/notifikasi';header('Location: '.$target);exit;
}

if ($path === 'chat/poll' && $method === 'GET') {
    $uid=(int)Auth::user()['id']; $peerId=(int)($_GET['user']??0); $after=max(0,(int)($_GET['after']??0));
    header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');
    $peerCheck=$pdo->prepare('SELECT id FROM users WHERE id=? AND is_active=1');$peerCheck->execute([$peerId]);
    if(!$peerId||$peerId===$uid||!$peerCheck->fetchColumn()){http_response_code(404);echo json_encode(['error'=>'Percakapan tidak ditemukan']);exit;}
    $stmt=$pdo->prepare('SELECT id,sender_id,body,created_at FROM messages WHERE id>? AND ((sender_id=? AND recipient_id=?) OR (sender_id=? AND recipient_id=?)) ORDER BY id ASC LIMIT 100');
    $stmt->execute([$after,$uid,$peerId,$peerId,$uid]);$new=$stmt->fetchAll();
    $mark=$pdo->prepare('UPDATE messages SET read_at=CURRENT_TIMESTAMP WHERE sender_id=? AND recipient_id=? AND read_at IS NULL');$mark->execute([$peerId,$uid]);
    $notices=$pdo->prepare('UPDATE notifications SET read_at=CURRENT_TIMESTAMP WHERE user_id=? AND link_url=? AND read_at IS NULL');$notices->execute([$uid,'/chat?user='.$peerId]);
    echo json_encode(['messages'=>$new,'user_id'=>$uid],JSON_INVALID_UTF8_SUBSTITUTE);exit;
}
if ($path === 'chat' || $path === 'chat/send') {
    $uid=(int)Auth::user()['id'];$peerId=(int)($_GET['user']??$_POST['recipient_id']??0);
    if($path==='chat/send'&&$method==='POST'){Csrf::verify();$body=trim((string)($_POST['body']??''));$json=str_contains((string)($_SERVER['HTTP_ACCEPT']??''),'application/json');if($peerId===$uid||$body===''||mb_strlen($body)>2000){if($json){http_response_code(422);header('Content-Type: application/json');echo json_encode(['error'=>__('Pesan tidak valid.','Invalid message.')]);exit;}flash('error',__('Pesan tidak valid.','Invalid message.'));redirect('chat'.($peerId?'?user='.$peerId:''));}$check=$pdo->prepare('SELECT id FROM users WHERE id=? AND is_active=1');$check->execute([$peerId]);if(!$check->fetchColumn()){if($json){http_response_code(404);header('Content-Type: application/json');echo json_encode(['error'=>__('Penerima tidak ditemukan.','Recipient not found.')]);exit;}flash('error',__('Penerima tidak ditemukan.','Recipient not found.'));redirect('chat');}$pdo->prepare('INSERT INTO messages(sender_id,recipient_id,body) VALUES(?,?,?)')->execute([$uid,$peerId,$body]);$sentId=(int)$pdo->lastInsertId();notify_user($peerId,__('Pesan chat baru','New chat message'),Auth::user()['name'].': '.mb_strimwidth($body,0,90,'…'),'/chat?user='.$uid);if($json){header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store, private');echo json_encode(['id'=>$sentId,'sender_id'=>$uid,'body'=>$body,'created_at'=>date('Y-m-d H:i:s')],JSON_INVALID_UTF8_SUBSTITUTE);exit;}redirect('chat?user='.$peerId);}
    if($path==='chat'){
        $pdo->prepare("UPDATE notifications SET read_at=CURRENT_TIMESTAMP WHERE user_id=? AND link_url LIKE '/chat?user=%' AND read_at IS NULL")->execute([$uid]);
        if($peerId>0&&$peerId!==$uid)$pdo->prepare('UPDATE messages SET read_at=CURRENT_TIMESTAMP WHERE sender_id=? AND recipient_id=? AND read_at IS NULL')->execute([$peerId,$uid]);
    }
    $sort=Sort::resolve(['recent'=>[__('Pesan terakhir','Last message'),'last_message'],'name'=>[__('Nama','Name'),'u.name'],'unread'=>[__('Belum dibaca','Unread'),'unread']],'recent');
    $users=$pdo->prepare("SELECT u.id,u.name,u.role,(SELECT COUNT(*) FROM messages m WHERE m.sender_id=u.id AND m.recipient_id=? AND m.read_at IS NULL) unread,(SELECT MAX(created_at) FROM messages m2 WHERE (m2.sender_id=u.id AND m2.recipient_id=?) OR (m2.sender_id=? AND m2.recipient_id=u.id)) last_message FROM users u WHERE u.is_active=1 AND u.id<>? ORDER BY ".$sort['order'].',u.name ASC');$users->execute([$uid,$uid,$uid,$uid]);$contacts=$users->fetchAll();$messages=[];$peer=null;if($peerId){$s=$pdo->prepare('SELECT id,name,role FROM users WHERE id=? AND is_active=1');$s->execute([$peerId]);$peer=$s->fetch();if($peer){$pdo->prepare('UPDATE messages SET read_at=CURRENT_TIMESTAMP WHERE sender_id=? AND recipient_id=? AND read_at IS NULL')->execute([$peerId,$uid]);$s=$pdo->prepare('SELECT m.*,s.name sender_name FROM messages m JOIN users s ON s.id=m.sender_id WHERE (m.sender_id=? AND m.recipient_id=?) OR (m.sender_id=? AND m.recipient_id=?) ORDER BY m.created_at ASC,m.id ASC LIMIT 300');$s->execute([$uid,$peerId,$peerId,$uid]);$messages=$s->fetchAll();}}
    View::render('chat/index',['title'=>'Chat','contacts'=>$contacts,'messages'=>$messages,'peer'=>$peer,'sort'=>$sort]);exit;
}

if ($path === 'profil') {
    $user=Auth::user();
    Gate::authorize(ProfilePolicy::update($user,(int)$user['id']));
    if($method==='POST'){
        Csrf::verify();$name=trim((string)($_POST['name']??''));$email=strtolower(trim((string)($_POST['email']??'')));$phone=trim((string)($_POST['phone']??''));$bio=trim((string)($_POST['bio']??''));$employeeId=trim((string)($_POST['employee_id']??''));$position=trim((string)($_POST['position']??''));$department=trim((string)($_POST['department']??''));$address=trim((string)($_POST['address']??''));$birthDate=trim((string)($_POST['birth_date']??''));$password=(string)($_POST['password']??'');
        if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||($password!==''&&!Auth::passwordIsStrong($password))||($birthDate!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$birthDate))){flash('error',__('Data profil belum valid. Kata sandi baru minimal 12 karakter dan harus berisi huruf besar, huruf kecil, angka, serta simbol.','Profile data is invalid. A new password must be at least 12 characters and include uppercase, lowercase, a number, and a symbol.'));redirect('profil');}
        $newAvatar=null;$newAvatarMime=null;$oldAvatar=null;
        try{
            if(isset($_FILES['avatar'])&&$_FILES['avatar']['error']!==UPLOAD_ERR_NO_FILE){$f=$_FILES['avatar'];if($f['error']!==UPLOAD_ERR_OK||$f['size']>2097152)throw new RuntimeException(__('Foto profil maksimal 2 MB.','Profile photo may not exceed 2 MB.'));$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$allowed=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];if(!isset($allowed[$mime])||!getimagesize($f['tmp_name']))throw new RuntimeException(__('Foto harus berformat JPG, PNG, atau WebP.','Photo must be JPG, PNG, or WebP.'));$avatarDir=BASE_PATH.'/storage/avatars';if(!is_dir($avatarDir)&&!mkdir($avatarDir,0775,true)&&!is_dir($avatarDir))throw new RuntimeException(__('Folder foto tidak dapat dibuat.','Photo folder could not be created.'));$newAvatar=bin2hex(random_bytes(20)).'.'.$allowed[$mime];if(!move_uploaded_file($f['tmp_name'],$avatarDir.'/'.$newAvatar))throw new RuntimeException(__('Foto gagal disimpan.','Photo could not be saved.'));$newAvatarMime=$mime;$old=$pdo->prepare('SELECT avatar_stored_name FROM users WHERE id=?');$old->execute([$user['id']]);$oldAvatar=$old->fetchColumn()?:null;}
            $sql='UPDATE users SET name=?,email=?,phone=?,bio=?,employee_id=?,position=?,department=?,address=?,birth_date=?,updated_at=CURRENT_TIMESTAMP';$args=[$name,$email,$phone?:null,$bio?:null,$employeeId?:null,$position?:null,$department?:null,$address?:null,$birthDate?:null];if($newAvatar){$sql.=',avatar_stored_name=?,avatar_mime_type=?';$args[]=$newAvatar;$args[]=$newAvatarMime;}if($password!==''){$sql.=',password_hash=?';$args[]=Auth::hashPassword($password);}$sql.=' WHERE id=?';$args[]=$user['id'];$pdo->prepare($sql)->execute($args);if($oldAvatar&&$newAvatar&&is_file(BASE_PATH.'/storage/avatars/'.$oldAvatar))unlink(BASE_PATH.'/storage/avatars/'.$oldAvatar);Auth::audit('update','users',(int)$user['id'],'Profile updated');flash('success',__('Profil berhasil diperbarui.','Profile updated successfully.'));
        }catch(Throwable $e){if($newAvatar&&is_file(BASE_PATH.'/storage/avatars/'.$newAvatar))unlink(BASE_PATH.'/storage/avatars/'.$newAvatar);flash('error',$e instanceof PDOException?__('Email atau ID pegawai sudah digunakan.','Email or employee ID is already in use.'):$e->getMessage());}redirect('profil');
    }
    $stmt=$pdo->prepare('SELECT id,name,email,role,phone,bio,employee_id,position,department,address,birth_date,avatar_stored_name FROM users WHERE id=?');$stmt->execute([$user['id']]);View::render('profile/index',['title'=>__('Profil Saya','My Profile'),'profile'=>$stmt->fetch()]);exit;
}

if (preg_match('#^tugas/hasil/(\d+)$#',$path,$m) && $method !== 'GET') {
    $taskId=(int)$m[1];$stmt=$pdo->prepare('SELECT t.*,u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.id=?');$stmt->execute([$taskId]);$task=$stmt->fetch();
    if($task)Gate::authorize(TaskPolicy::submit(Auth::user(),$task),__('Anda tidak dapat mengirim hasil untuk tugas ini.','You cannot submit a result for this task.'),true);
    if($task && $task['assignee_id']===null){Csrf::verify();$result=trim((string)($_POST['result']??''));$isFinal=isset($_POST['final_submission'])?1:0;if($result===''){flash('error',__('Teks kontribusi wajib diisi.','Contribution text is required.'));redirect('tugas/hasil/'.$taskId);}if(!in_array($task['status'],['Tersedia','Dikerjakan','Tertunda'],true)){flash('error',__('Tugas sedang menunggu ACC atau sudah selesai.','The task is awaiting approval or already completed.'));redirect('tugas/hasil/'.$taskId);}$pdo->beginTransaction();$storedAttachment=null;try{$pdo->prepare('INSERT INTO task_contributions(task_id,user_id,body,is_final) VALUES(?,?,?,?)')->execute([$taskId,Auth::user()['id'],$result,$isFinal]);if(isset($_FILES['attachment'])){$storedAttachment=Upload::taskAttachment($_FILES['attachment']);if($storedAttachment)$pdo->prepare('INSERT INTO attachments(task_id,uploader_id,original_name,stored_name,mime_type,size_bytes) VALUES(?,?,?,?,?,?)')->execute([$taskId,Auth::user()['id'],$storedAttachment['original_name'],$storedAttachment['stored_name'],$storedAttachment['mime_type'],$storedAttachment['size_bytes']]);}$pdo->prepare("UPDATE tasks SET status=?,result=?,updated_at=CURRENT_TIMESTAMP WHERE id=? AND assignee_id IS NULL")->execute([$isFinal?'Menunggu Verifikasi':'Dikerjakan',$isFinal?$result:null,$taskId]);if($isFinal){$pdo->prepare('UPDATE tasks SET assignee_id=? WHERE id=? AND status=\'Menunggu Verifikasi\' AND assignee_id IS NULL')->execute([Auth::user()['id'],$taskId]);$admins=$pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1")->fetchAll(PDO::FETCH_COLUMN);foreach($admins as $adminId)notify_user((int)$adminId,'Tugas menunggu ACC',Auth::user()['name'].' mengajukan tugas: '.$task['title'],'/persetujuan');}else{notify_all_users('Bantuan baru pada tugas',Auth::user()['name'].' menambahkan kontribusi: '.$task['title'],(int)Auth::user()['id'],'/tugas/hasil/'.$taskId);}Auth::audit('contribution','tasks',$taskId,'Collaborative task contribution');$pdo->commit();flash('success',$isFinal?__('Tugas diajukan untuk ACC Admin.','Task submitted for Admin approval.'):__('Kontribusi berhasil ditambahkan.','Contribution added successfully.'));}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();Upload::remove($storedAttachment['path']??null);flash('error',$e->getMessage());}redirect('tugas/hasil/'.$taskId);}
}

if (preg_match('#^foto-profil/(\d+)$#',$path,$m)) {
    Gate::authorize(ProfilePolicy::viewAvatar(Auth::user()));
    $stmt=$pdo->prepare('SELECT avatar_stored_name,avatar_mime_type FROM users WHERE id=? AND is_active=1');$stmt->execute([(int)$m[1]]);$avatar=$stmt->fetch();$full=$avatar&&$avatar['avatar_stored_name']?BASE_PATH.'/storage/avatars/'.$avatar['avatar_stored_name']:'';
    if(!$full||!is_file($full)){http_response_code(404);exit('Foto tidak ditemukan.');}header('Content-Type: '.$avatar['avatar_mime_type']);header('Content-Length: '.filesize($full));header('Cache-Control: private, max-age=3600');readfile($full);exit;
}

if (preg_match('#^lampiran/(\d+)$#',$path,$m)) {
    $stmt=$pdo->prepare('SELECT a.*,t.assignee_id,t.created_by,t.title,EXISTS(SELECT 1 FROM task_contributions tc WHERE tc.task_id=t.id AND tc.user_id=?) AS is_contributor FROM attachments a JOIN tasks t ON t.id=a.task_id WHERE a.id=?');$stmt->execute([(int)(Auth::user()['id']??0),(int)$m[1]]);$file=$stmt->fetch();
    $current=Auth::user();
    $allowed=$file && $current && AttachmentPolicy::download($current,$file);
    if(!$file || !$allowed){http_response_code(404);exit('File tidak ditemukan.');}$full=BASE_PATH.'/storage/uploads/'.$file['stored_name'];if(!is_file($full)){http_response_code(404);exit('File tidak tersedia.');}
    header('Content-Type: '.$file['mime_type']);header('Content-Length: '.filesize($full));header('Content-Disposition: attachment; filename="'.rawurlencode($file['original_name']).'"');readfile($full);exit;
}

if (preg_match('#^tugas/hasil/(\d+)$#',$path,$m) && $method === 'GET') {
    $taskId=(int)$m[1];$stmt=$pdo->prepare('SELECT t.*,u.name assignee,EXISTS(SELECT 1 FROM task_contributions tc WHERE tc.task_id=t.id AND tc.user_id=?) AS is_contributor FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.id=?');$stmt->execute([Auth::user()['id'],$taskId]);$task=$stmt->fetch();if($task)Gate::authorize(TaskPolicy::view(Auth::user(),$task),__('Anda tidak dapat melihat tugas ini.','You cannot view this task.'),true);if($task&&$task['assignee_id']===null){$a=$pdo->prepare('SELECT a.*,u.name uploader FROM attachments a LEFT JOIN users u ON u.id=a.uploader_id WHERE task_id=? ORDER BY a.id DESC');$a->execute([$taskId]);$c=$pdo->prepare('SELECT tc.*,u.name user_name FROM task_contributions tc JOIN users u ON u.id=tc.user_id WHERE tc.task_id=? ORDER BY tc.created_at ASC,tc.id ASC');$c->execute([$taskId]);View::render('tasks/result_collaborative',['title'=>__('Kolaborasi tugas','Task collaboration'),'task'=>$task,'attachments'=>$a->fetchAll(),'contributions'=>$c->fetchAll()]);exit;}
}

if (preg_match('#^tugas/hasil/(\d+)$#',$path,$m)) {
    $taskId=(int)$m[1];$stmt=$pdo->prepare('SELECT t.*,u.name assignee,EXISTS(SELECT 1 FROM task_contributions tc WHERE tc.task_id=t.id AND tc.user_id=?) AS is_contributor FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.id=?');$stmt->execute([Auth::user()['id'],$taskId]);$task=$stmt->fetch();if(!$task){http_response_code(404);exit('Tugas tidak ditemukan.');}Gate::authorize(TaskPolicy::view(Auth::user(),$task),__('Anda tidak dapat melihat tugas ini.','You cannot view this task.'),true);
    if($method==='POST'){
        Gate::authorize(TaskPolicy::submit(Auth::user(),$task),__('Anda tidak dapat mengirim hasil untuk tugas ini.','You cannot submit a result for this task.'),true);
        if(!in_array($task['status'],['Tersedia','Dikerjakan','Tertunda'],true)){flash('error',__('Tugas sedang menunggu ACC atau sudah selesai.','The task is awaiting approval or already completed.'));redirect('tugas/hasil/'.$taskId);}
        Csrf::verify();$result=trim((string)($_POST['result']??''));if($result===''){flash('error',__('Teks hasil wajib diisi.','Result text is required.'));redirect('tugas/hasil/'.$taskId);}
        $pdo->beginTransaction();$storedAttachment=null;try{$claim=$pdo->prepare("UPDATE tasks SET assignee_id=COALESCE(assignee_id,?),result=?,status='Menunggu Verifikasi',updated_at=CURRENT_TIMESTAMP WHERE id=? AND status IN ('Tersedia','Dikerjakan','Tertunda') AND (assignee_id IS NULL OR assignee_id=?)");$claim->execute([Auth::user()['id'],$result,$taskId,Auth::user()['id']]);if(!$claim->rowCount())throw new RuntimeException('Tugas sudah dikerjakan pengguna lain.');
            if(isset($_FILES['attachment'])){$storedAttachment=Upload::taskAttachment($_FILES['attachment']);if($storedAttachment)$pdo->prepare('INSERT INTO attachments(task_id,uploader_id,original_name,stored_name,mime_type,size_bytes) VALUES(?,?,?,?,?,?)')->execute([$taskId,Auth::user()['id'],$storedAttachment['original_name'],$storedAttachment['stored_name'],$storedAttachment['mime_type'],$storedAttachment['size_bytes']]);}
            $admins=$pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1")->fetchAll(PDO::FETCH_COLUMN);foreach($admins as $adminId)notify_user((int)$adminId,'Tugas menunggu ACC',Auth::user()['name'].' mengumpulkan: '.$task['title'],'/persetujuan');Auth::audit('result','tasks',$taskId,'Task result submitted');$pdo->commit();flash('success',__('Hasil pekerjaan berhasil disimpan.','Work result saved successfully.'));}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();Upload::remove($storedAttachment['path']??null);flash('error',$e->getMessage());}redirect('tugas/hasil/'.$taskId);
    }
    $stmt=$pdo->prepare('SELECT a.*,u.name uploader FROM attachments a LEFT JOIN users u ON u.id=a.uploader_id WHERE task_id=? ORDER BY a.id DESC');$stmt->execute([$taskId]);View::render('tasks/result_v2',['title'=>__('Hasil Pekerjaan','Work Result'),'task'=>$task,'attachments'=>$stmt->fetchAll()]);exit;
}

if ($path === '') {
    $stats = [
        'pc' => (int)$pdo->query("SELECT COUNT(*) FROM assets WHERE type='PC' AND archived_at IS NULL")->fetchColumn(),
        'problem' => (int)$pdo->query("SELECT COUNT(*) FROM assets WHERE status IN ('Perlu Servis','Rusak') AND archived_at IS NULL")->fetchColumn(),
        'units' => (int)$pdo->query("SELECT COALESCE(SUM(quantity),0) FROM assets WHERE type='Perangkat' AND archived_at IS NULL")->fetchColumn(),
        'device_groups' => (int)$pdo->query("SELECT COUNT(*) FROM assets WHERE type='Perangkat' AND archived_at IS NULL")->fetchColumn(),
        'open_tasks' => (int)$pdo->query("SELECT COUNT(*) FROM tasks WHERE status NOT IN ('Selesai','Dibatalkan','Menunggu Verifikasi')")->fetchColumn(),
    ];
    $attention=$pdo->query("SELECT a.*,l.name location FROM assets a LEFT JOIN locations l ON l.id=a.location_id WHERE a.status IN ('Perlu Servis','Rusak') AND a.archived_at IS NULL ORDER BY a.updated_at DESC LIMIT 5")->fetchAll();
    if(Auth::isAdmin()){$tasks=$pdo->query("SELECT t.*,u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.status NOT IN ('Selesai','Dibatalkan','Menunggu Verifikasi') ORDER BY CASE t.priority WHEN 'Tinggi' THEN 1 WHEN 'Sedang' THEN 2 ELSE 3 END, t.created_at DESC LIMIT 6")->fetchAll();}else{$stmt=$pdo->prepare("SELECT t.*,u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.status NOT IN ('Selesai','Dibatalkan','Menunggu Verifikasi') AND (t.assignee_id IS NULL OR t.assignee_id=?) ORDER BY CASE t.priority WHEN 'Tinggi' THEN 1 WHEN 'Sedang' THEN 2 ELSE 3 END,t.created_at DESC LIMIT 6");$stmt->execute([Auth::user()['id']]);$tasks=$stmt->fetchAll();}
    $loans=$pdo->query("SELECT l.id,l.number,l.borrower_name,l.starts_on,l.ends_on,a.code,a.name,li.quantity FROM loans l JOIN loan_items li ON li.loan_id=l.id JOIN assets a ON a.id=li.asset_id WHERE l.status='Disetujui' AND l.returned_at IS NULL AND l.starts_on<=CURDATE() ORDER BY l.ends_on,l.id")->fetchAll();
    View::render('dashboard/index',compact('stats','attention','tasks','loans')+['title'=>'Dashboard']); exit;
}

$configs = [
 'pc'=>['table'=>'assets','title'=>'Inventaris PC','type'=>'PC','fields'=>['code'=>'Kode aset','name'=>'Nama tampilan','pc_name'=>'Nama komputer','location_id'=>'Lokasi','ip_address'=>'Alamat IP','processor'=>'Prosesor','ram_gb'=>'RAM (GB)','storage_type'=>'Tipe storage','storage_value'=>'Kapasitas/ruang','os'=>'Sistem operasi','os_version'=>'Versi OS','status'=>'Status','monitor_condition'=>'Kondisi monitor','peripheral_condition'=>'Kondisi keyboard/mouse','last_checked_at'=>'Tanggal cek terakhir','additional_devices'=>'Perangkat tambahan','last_os_update_at'=>'Update OS terakhir','physical_condition'=>'Kondisi terakhir','notes'=>'Catatan / masalah'],'selects'=>['location_id'=>['table'=>'locations','fixed'=>LookupOptions::locations()],'storage_type'=>['HDD','SSD','SSD+HDD'],'status'=>['Baik','Perlu Servis','Rusak','Tidak Aktif'],'monitor_condition'=>['Baik','Perlu Servis','Rusak'],'peripheral_condition'=>['Baik','Perlu Servis','Rusak'],'physical_condition'=>['Baik','Perlu Servis','Rusak']]],
 'perangkat'=>['table'=>'assets','title'=>'Perangkat Lain','type'=>'Perangkat','fields'=>['code'=>'Kode inventaris','category_id'=>'Kategori','name'=>'Nama perangkat','brand'=>'Merek','model'=>'Tipe / model','quantity'=>'Jumlah unit','location_id'=>'Lokasi','status'=>'Status','physical_condition'=>'Kondisi fisik','last_checked_at'=>'Tanggal cek','pic'=>'PIC','notes'=>'Catatan'],'selects'=>['category_id'=>['table'=>'asset_categories','fixed'=>LookupOptions::deviceCategories()],'location_id'=>['table'=>'locations','fixed'=>LookupOptions::locations()],'status'=>['Belum diperiksa','Baik','Perlu Servis','Rusak','Tidak Aktif'],'physical_condition'=>['Belum diperiksa','Baik','Perlu Servis','Rusak']]],
 'software'=>['table'=>'software','title'=>'Software','fields'=>['name'=>'Nama aplikasi','category'=>'Kategori','version'=>'Versi','size'=>'Ukuran','status'=>'Status','purpose'=>'Keperluan','starts_at'=>'Mulai penggunaan','ends_at'=>'Selesai penggunaan','notes'=>'Catatan'],'selects'=>['status'=>['Terinstall','Perlu Install','Perlu Dihapus','Sudah Dihapus']]],
 'tugas'=>['table'=>'tasks','title'=>'Tugas IT','fields'=>['number'=>'Nomor','title'=>'Judul tugas','description'=>'Deskripsi','instructions'=>'Instruksi','category'=>'Kategori','priority'=>'Prioritas','estimate_minutes'=>'Estimasi (menit)','assignee_id'=>__('Dikerjakan oleh','Handled by'),'status'=>'Status','due_at'=>'Tenggat','result'=>'Hasil'],'selects'=>['priority'=>['Rendah','Sedang','Tinggi'],'assignee_id'=>['table'=>'users'],'status'=>['Draft','Tersedia','Dikerjakan','Tertunda','Menunggu Verifikasi','Selesai','Dibatalkan']]],
];

$parts=explode('/',$path); $module=$parts[0]; $action=$parts[1]??'index'; $id=isset($parts[2])?(int)$parts[2]:0;

if(in_array($module,['pc','perangkat'],true)&&in_array($action,['export','template','import'],true)){
    if($action==='import'){
        if($method!=='POST'){http_response_code(405);exit('Method not allowed.');}
        Gate::authorize(ModulePolicy::create(Auth::user(),$module));Csrf::verify();
        $file=$_FILES['inventory_file']??null;
        try{
            if(!$file||$file['error']!==UPLOAD_ERR_OK||$file['size']>5242880||$file['size']<1)throw new RuntimeException('Pilih file Excel/CSV maksimal 5 MB.');
            $extension=strtolower(pathinfo((string)$file['name'],PATHINFO_EXTENSION));
            if(!in_array($extension,['xlsx','csv'],true)||!is_uploaded_file($file['tmp_name']))throw new RuntimeException('Format file harus XLSX atau CSV.');
            $rows=InventorySheet::read($file['tmp_name'],$module,$extension);
            $result=InventorySheet::import($pdo,$module,$rows);
            Auth::audit('import','assets',null,sprintf('%s: %d baru, %d diperbarui, %d dilewati',$module,$result['created'],$result['updated'],$result['skipped']));
            flash('success',sprintf('Impor selesai: %d baru, %d diperbarui, %d dilewati.',$result['created'],$result['updated'],$result['skipped']));
            if($result['errors'])flash('error',implode(' ',array_slice($result['errors'],0,5)).(count($result['errors'])>5?' Lihat dan perbaiki file sumber untuk baris lainnya.':''));
        }catch(Throwable $e){error_log('[SIMIT] inventory import: '.$e->getMessage());flash('error',$e instanceof RuntimeException?$e->getMessage():'Impor gagal. Periksa format dan isi file.');}
        redirect($module,303);
    }
    if($method!=='GET'){http_response_code(405);exit('Method not allowed.');}
    $file=InventorySheet::xlsx($module,$action==='template'?[]:InventorySheet::rows($pdo,$module));
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="simit-'.$module.'-'.$action.'.xlsx"');
    header('Content-Length: '.filesize($file));header('Cache-Control: private, no-store');readfile($file);unlink($file);exit;
}

if ($module === 'laporan') {
    $rows=$pdo->query("SELECT l.name location,COUNT(a.id) asset_groups,COALESCE(SUM(a.quantity),0) units,SUM(CASE WHEN a.status='Baik' THEN 1 ELSE 0 END) healthy,SUM(CASE WHEN a.status IN ('Perlu Servis','Rusak') THEN 1 ELSE 0 END) problem FROM locations l LEFT JOIN assets a ON a.location_id=l.id AND a.archived_at IS NULL GROUP BY l.id ORDER BY l.name")->fetchAll();
    $taskStats=$pdo->query("SELECT status,COUNT(*) total FROM tasks GROUP BY status ORDER BY status")->fetchAll();
    $softwareStats=$pdo->query("SELECT status,COUNT(*) total FROM software GROUP BY status ORDER BY status")->fetchAll();
    $userStats=$pdo->query("SELECT role,COUNT(*) total,SUM(is_active) active FROM users GROUP BY role ORDER BY role")->fetchAll();
    $recent=$pdo->query("SELECT t.number,t.title,t.status,t.completed_at,u.name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.status='Selesai' ORDER BY t.completed_at DESC,t.id DESC LIMIT 10")->fetchAll();
    View::render('crud/report_v2',['title'=>'Laporan SIMIT','rows'=>$rows,'taskStats'=>$taskStats,'softwareStats'=>$softwareStats,'userStats'=>$userStats,'recent'=>$recent]); exit;
}
if ($module === 'persetujuan') {
    Gate::authorize(TaskPolicy::approve(Auth::user()));
    if(in_array($action,['approve','reject'],true)&&$method==='POST'){$ownerCheck=$pdo->prepare('SELECT id FROM tasks WHERE id=?');$ownerCheck->execute([$id]);Gate::authorize((bool)$ownerCheck->fetchColumn(),'Data tugas tidak ditemukan.',true);}
    if($action==='index'){$sort=Sort::resolve(['oldest'=>[__('Masuk antrean','Queue date'),'t.updated_at'],'number'=>[__('Nomor','Number'),'t.number'],'title'=>[__('Judul','Title'),'t.title'],'priority'=>[__('Prioritas','Priority'),"CASE t.priority WHEN 'Tinggi' THEN 3 WHEN 'Sedang' THEN 2 ELSE 1 END"],'assignee'=>[__('Dikerjakan oleh','Handled by'),'u.name']],'oldest','ASC');$rows=$pdo->query("SELECT t.*,u.name assignee,GROUP_CONCAT(DISTINCT u2.name) contributors FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id LEFT JOIN task_contributions tc ON tc.task_id=t.id LEFT JOIN users u2 ON u2.id=tc.user_id WHERE t.status='Menunggu Verifikasi' GROUP BY t.id ORDER BY ".$sort['order'].',t.id ASC')->fetchAll();View::render('tasks/approval',['title'=>'ACC Tugas','rows'=>$rows,'sort'=>$sort]);exit;}
    if(in_array($action,['approve','reject'],true)&&$method==='POST'){Csrf::verify();$note=trim((string)($_POST['note']??''));$to=$action==='approve'?'Selesai':'Dikerjakan';$taskInfo=$pdo->prepare('SELECT title,assignee_id FROM tasks WHERE id=?');$taskInfo->execute([$id]);$info=$taskInfo->fetch();$stmt=$pdo->prepare("UPDATE tasks SET status=?,verified_by=?,completed_at=CASE WHEN ?='Selesai' THEN CURRENT_TIMESTAMP ELSE NULL END,revision_note=?,updated_at=CURRENT_TIMESTAMP WHERE id=? AND status='Menunggu Verifikasi'");$stmt->execute([$to,Auth::user()['id'],$to,$note?:null,$id]);if($stmt->rowCount()){$pdo->prepare('INSERT INTO task_status_history(task_id,from_status,to_status,changed_by,note) VALUES(?,?,?,?,?)')->execute([$id,'Menunggu Verifikasi',$to,Auth::user()['id'],$note?:null]);if($info&&$info['assignee_id'])notify_user((int)$info['assignee_id'],$action==='approve'?'Tugas disetujui':'Tugas perlu revisi',($info['title']??'Tugas').($note?' — '.$note:''),'/tugas/hasil/'.$id);Auth::audit($action,'tasks',$id,'Task approval');flash('success',$action==='approve'?'Tugas disetujui dan masuk riwayat.':'Tugas dikembalikan kepada user.');}redirect('persetujuan');}
}
if ($module === 'audit') {
    Auth::requireAdmin(); $sort=Sort::resolve(['newest'=>[__('Waktu','Time'),'a.created_at'],'user'=>[__('Pengguna','User'),'u.name'],'action'=>[__('Tindakan','Action'),'a.action'],'entity'=>[__('Entitas','Entity'),'a.entity_type']],'newest');$rows=$pdo->query('SELECT a.*,u.name user_name FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id ORDER BY '.$sort['order'].',a.id DESC LIMIT 100')->fetchAll();
    View::render('crud/audit',['title'=>'Audit Aktivitas','rows'=>$rows,'sort'=>$sort]); exit;
}
if ($module === 'akun') {
    Gate::authorize(AccountPolicy::manage(Auth::user()));
    if ($action === 'index') {
        $sort=Sort::resolve(['name'=>[__('Nama','Name'),'name'],'email'=>['Email','email'],'role'=>[__('Peran','Role'),'role'],'status'=>[__('Status','Status'),'is_active'],'created'=>[__('Dibuat','Created'),'created_at']],'name','ASC');
        $rows=$pdo->query('SELECT id,name,email,role,is_active,created_at FROM users ORDER BY '.$sort['order'].',id ASC')->fetchAll();
        View::render('users/index',['title'=>__('Pengelolaan Akun','Account Management'),'rows'=>$rows,'sort'=>$sort]); exit;
    }
    if (in_array($action,['create','edit'],true)) {
        $row=[]; if($action==='edit'){$stmt=$pdo->prepare('SELECT id,name,email,role,is_active FROM users WHERE id=?');$stmt->execute([$id]);$row=$stmt->fetch()?:[];Gate::authorize((bool)$row,'Akun tidak ditemukan.',true);}
        View::render('users/form_two_roles',['title'=>$action==='create'?__('Daftarkan Akun','Register Account'):__('Ubah Akun','Edit Account'),'row'=>$row,'id'=>$id]); exit;
    }
    if ($action === 'save' && $method === 'POST') {
        Csrf::verify(); $id=(int)($_POST['id']??0); $name=trim((string)($_POST['name']??'')); $email=strtolower(trim((string)($_POST['email']??''))); $role=(string)($_POST['role']??'user'); $password=(string)($_POST['password']??''); $active=isset($_POST['is_active'])?1:0;
        if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||!in_array($role,['admin','user'],true)||(!$id&&!Auth::passwordIsStrong($password))||($password!==''&&!Auth::passwordIsStrong($password))){flash('error',__('Periksa data akun. Kata sandi minimal 12 karakter dan harus berisi huruf besar, huruf kecil, angka, serta simbol.','Check the account data. Password must be at least 12 characters and include uppercase, lowercase, a number, and a symbol.'));redirect('akun/'.($id?'edit/'.$id:'create'));}
        if($id){$existing=$pdo->prepare('SELECT role,is_active FROM users WHERE id=?');$existing->execute([$id]);$oldAccount=$existing->fetch();Gate::authorize((bool)$oldAccount,'Akun tidak ditemukan.',true);if($oldAccount['role']==='admin'&&(int)$oldAccount['is_active']===1&&($role!=='admin'||$active!==1)){$otherAdmins=$pdo->prepare("SELECT COUNT(*) FROM users WHERE role='admin' AND is_active=1 AND id<>?");$otherAdmins->execute([$id]);if(!(int)$otherAdmins->fetchColumn()){flash('error',__('Admin aktif terakhir tidak dapat dinonaktifkan atau diubah menjadi User.','The last active Admin cannot be disabled or changed to User.'));redirect('akun/edit/'.$id);}}}
        try{$accountAction=$id?'update':'create';if($id){$sql='UPDATE users SET name=?,email=?,role=?,is_active=?,updated_at=CURRENT_TIMESTAMP';$args=[$name,$email,$role,$active];if($password!==''){$sql.=',password_hash=?';$args[]=Auth::hashPassword($password);}$sql.=' WHERE id=?';$args[]=$id;}else{$sql='INSERT INTO users(name,email,password_hash,role,is_active) VALUES(?,?,?,?,?)';$args=[$name,$email,Auth::hashPassword($password),$role,$active];}$stmt=$pdo->prepare($sql);$stmt->execute($args);$id=$id?: (int)$pdo->lastInsertId();Auth::audit($accountAction,'users',$id,'Account management');flash('success',__('Akun berhasil disimpan.','Account saved successfully.'));}catch(Throwable $e){flash('error',__('Email sudah digunakan.','Email is already in use.'));}redirect('akun');
    }
    if($action==='toggle'&&$method==='POST'){Csrf::verify();if($id===(int)Auth::user()['id']){flash('error',__('Anda tidak dapat menonaktifkan akun sendiri.','You cannot deactivate your own account.'));redirect('akun');}$target=$pdo->prepare('SELECT id FROM users WHERE id=?');$target->execute([$id]);Gate::authorize((bool)$target->fetchColumn(),'Akun tidak ditemukan.',true);$stmt=$pdo->prepare('UPDATE users SET is_active=CASE is_active WHEN 1 THEN 0 ELSE 1 END,updated_at=CURRENT_TIMESTAMP WHERE id=?');$stmt->execute([$id]);Auth::audit('toggle','users',$id,'Account status');flash('success',__('Status akun diperbarui.','Account status updated.'));redirect('akun');}
    http_response_code(404); View::render('crud/error',['title'=>'404','message'=>__('Tindakan tidak tersedia.','Action unavailable.')]); exit;
}
if (!isset($configs[$module])) { http_response_code(404); View::render('crud/error',['title'=>'Tidak ditemukan','message'=>'Halaman yang Anda cari tidak tersedia.']); exit; }
$config=$configs[$module];
$config['title']=__($config['title']);
$config['fields']=array_map(fn($label)=>__($label),$config['fields']);
$table=Sql::identifier($config['table'],['assets','software','tasks']);

foreach (($config['selects']??[]) as $field=>$source) {
    if (is_array($source) && isset($source['table'])) {
        $optionTable=Sql::identifier((string)$source['table'],['users','locations','asset_categories']);
        if (isset($source['fixed'])) {
            $fixed = array_values(array_filter(array_map('strval', $source['fixed'])));
            $marks = implode(',', array_fill(0, count($fixed), '?'));
            $where = $optionTable === 'users' ? ' AND is_active=1' : '';
            $stmt = $pdo->prepare("SELECT id,name FROM $optionTable WHERE name IN ($marks)$where ORDER BY name");
            $stmt->execute($fixed);
            $found = [];
            foreach ($stmt->fetchAll() as $option) $found[(string) $option['name']] = $option;
            $config['options'][$field] = array_values(array_filter(array_map(static fn($name) => $found[$name] ?? null, $fixed)));
            if ($optionTable === 'locations') {
                $extra = $pdo->prepare('SELECT id,name FROM locations WHERE name NOT IN (' . $marks . ') ORDER BY name');
                $extra->execute($fixed);
                $config['options'][$field] = array_merge($config['options'][$field], $extra->fetchAll());
            }
        } else {
            $config['options'][$field]=$pdo->query("SELECT id,name FROM $optionTable" . ($optionTable==='users'?' WHERE is_active=1':'') . " ORDER BY name")->fetchAll();
        }
    } else $config['options'][$field]=array_map(fn($v)=>['id'=>$v,'name'=>$v],$source);
}
if(in_array($module,['pc','perangkat'],true)){
    foreach(['status','physical_condition'] as $field){
        if(isset($config['options'][$field])&&!in_array('Belum diperiksa',array_column($config['options'][$field],'id'),true))
            array_unshift($config['options'][$field],['id'=>'Belum diperiksa','name'=>'Belum diperiksa']);
    }
}

if ($action==='index') {
    $q=trim((string)($_GET['q']??'')); $where=[];$params=[];
    if(isset($config['type'])){$where[]='x.type=?';$params[]=$config['type'];}
    if($module==='tugas'){$where[]="x.status<>'Menunggu Verifikasi'";if(!Auth::isAdmin()){$where[]="(x.assignee_id IS NULL OR x.assignee_id=?)";$params[]=Auth::user()['id'];}}
    if($q!==''){$searchField=$module==='tugas'?'x.title':($module==='pemeriksaan'?'x.findings':'x.name');$where[]="($searchField LIKE ?)";$params[]="%$q%";}
    $common=['newest'=>[__('Terbaru','Newest'),'x.created_at'],'code'=>[__('Kode','Code'),'x.code'],'name'=>[__('Nama','Name'),'x.name'],'status'=>[__('Status','Status'),'x.status']];
    $choices=match($module){
        'pc'=>$common+['location'=>[__('Lokasi','Location'),'l.name'],'ram'=>['RAM','p.ram_gb'],'checked'=>[__('Terakhir diperiksa','Last checked'),'p.last_checked_at']],
        'perangkat'=>$common+['category'=>[__('Kategori','Category'),'c.name'],'location'=>[__('Lokasi','Location'),'l.name'],'quantity'=>[__('Jumlah','Quantity'),'x.quantity'],'checked'=>[__('Terakhir diperiksa','Last checked'),'x.last_checked_at']],
        'software'=>['newest'=>[__('Terbaru','Newest'),'x.created_at'],'name'=>[__('Nama aplikasi','Application name'),'x.name'],'category'=>[__('Kategori','Category'),'x.category'],'status'=>[__('Status','Status'),'x.status'],'starts'=>[__('Mulai penggunaan','Start date'),'x.starts_at'],'ends'=>[__('Selesai penggunaan','End date'),'x.ends_at']],
        'tugas'=>['newest'=>[__('Terbaru','Newest'),'x.created_at'],'number'=>[__('Nomor','Number'),'x.number'],'title'=>[__('Judul','Title'),'x.title'],'priority'=>[__('Prioritas','Priority'),"CASE x.priority WHEN 'Tinggi' THEN 3 WHEN 'Sedang' THEN 2 ELSE 1 END"],'assignee'=>[__('Dikerjakan oleh','Handled by'),'u.name'],'status'=>[__('Status','Status'),'x.status'],'due'=>[__('Tenggat','Due date'),'x.due_at']],
    };
    $sort=Sort::resolve($choices,$module==='tugas'?'number':'newest',$module==='tugas'?'ASC':'DESC');
    $sql="SELECT x.*";
    if($table==='assets')$sql.=',l.name location,c.name category'.($module==='pc'?',p.pc_name,p.ip_address,p.ram_gb,p.os_version,p.additional_devices':'');
    if($table==='tasks')$sql.=',u.name assignee';
    $sql.=" FROM $table x";
    if($table==='assets')$sql.=' LEFT JOIN locations l ON l.id=x.location_id LEFT JOIN asset_categories c ON c.id=x.category_id'.($module==='pc'?' LEFT JOIN pc_details p ON p.asset_id=x.id':'');
    if($table==='tasks')$sql.=' LEFT JOIN users u ON u.id=x.assignee_id';
    if($where)$sql.=' WHERE '.implode(' AND ',$where); $sql.=' ORDER BY '.$sort['order'].',x.id DESC';
    $stmt=$pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();
    View::render('crud/index',['title'=>$config['title'],'rows'=>$rows,'module'=>$module,'config'=>$config,'q'=>$q,'sort'=>$sort]); exit;
}
if ($action==='create'||$action==='edit') {
    Gate::authorize($action==='create'?ModulePolicy::create(Auth::user(),$module):ModulePolicy::update(Auth::user(),$module));$row=[];
    if($action==='edit'){$sql="SELECT x.*".($module==='pc'?',p.pc_name,p.ip_address,p.processor,p.ram_gb,p.storage_type,p.storage_value,p.os,p.os_version,p.monitor_condition,p.peripheral_condition,p.last_checked_at pc_last_checked_at,p.additional_devices,p.last_os_update_at':'')." FROM $table x".($module==='pc'?' LEFT JOIN pc_details p ON p.asset_id=x.id':'')." WHERE x.id=?";$stmt=$pdo->prepare($sql);$stmt->execute([$id]);$row=$stmt->fetch()?:[];if(!$row){http_response_code(404);View::render('crud/error',['title'=>'Tidak ditemukan','message'=>'Data tidak ditemukan.']);exit;}if($module==='pc'&&array_key_exists('pc_last_checked_at',$row))$row['last_checked_at']=$row['pc_last_checked_at'];}
    View::render('crud/form',['title'=>($action==='create'?__('Tambah').' ':__('Ubah').' ').$config['title'],'row'=>$row,'module'=>$module,'config'=>$config,'id'=>$id]);exit;
}
    if ($action==='save' && $method==='POST') {
    $requestedId=(int)($_POST['id']??0);Gate::authorize($requestedId?ModulePolicy::update(Auth::user(),$module):ModulePolicy::create(Auth::user(),$module));if($requestedId){$ownerCheck=$pdo->prepare("SELECT id FROM $table WHERE id=?");$ownerCheck->execute([$requestedId]);Gate::authorize((bool)$ownerCheck->fetchColumn(),'Data tidak ditemukan.',true);}Csrf::verify();$id=$requestedId;$data=[];$errors=[];
    foreach($config['fields'] as $field=>$label){$value=trim((string)($_POST[$field]??''));if(!in_array($module,['pc','perangkat'],true)&&in_array($field,['code','name','title','number','event_date','inspected_at'],true)&&$value==='')$errors[]="$label wajib diisi.";$data[$field]=$value===''?null:$value;}
    if(in_array($module,['pc','perangkat'],true)){
        if($data['code']===null&&$id){$existingCode=$pdo->prepare('SELECT code FROM assets WHERE id=?');$existingCode->execute([$id]);$data['code']=$existingCode->fetchColumn()?:null;}
        if($data['code']===null)$data['code']='INV-AUTO-'.strtoupper(bin2hex(random_bytes(6)));
        if($data['name']===null)$data['name']=$module==='pc'?($data['pc_name']??('PC '.$data['code'])):('Perangkat '.$data['code']);
        if($module==='pc'&&$data['pc_name']===null)$data['pc_name']=$data['name'];
        if($data['status']===null)$data['status']='Belum diperiksa';
        if($data['physical_condition']===null)$data['physical_condition']='Belum diperiksa';
        if($module==='perangkat'&&$data['quantity']===null)$data['quantity']=1;
    }
    if($module==='tugas'&&!Auth::isAdmin()&&$id===0){$data['assignee_id']=null;$data['status']='Tersedia';$data['created_by']=Auth::user()['id'];}
    if(isset($data['quantity']) && (!is_numeric($data['quantity'])||(int)$data['quantity']<1))$errors[]='Jumlah minimal 1.';
    if($module==='pc'&&$id===0&&!preg_match('/^[A-Z0-9-]+$/',(string)$data['code']))$errors[]='Kode aset hanya menggunakan huruf besar, angka, dan tanda hubung.';
    if($errors){flash('error',implode(' ',$errors));$_SESSION['_old']=$data;redirect($module.'/'.($id?'edit/'.$id:'create'));}
    $pcData=[];if($module==='pc'){foreach(['pc_name','ip_address','processor','ram_gb','storage_type','storage_value','os','os_version','monitor_condition','peripheral_condition','last_checked_at','additional_devices','last_os_update_at'] as $key){$pcData[$key]=$data[$key]??null;unset($data[$key]);}
        if (($pcData['ip_address'] ?? null) !== null && filter_var($pcData['ip_address'], FILTER_VALIDATE_IP) === false) $errors[]='Alamat IP tidak valid.';
        if (($pcData['ram_gb'] ?? null) !== null && (!ctype_digit((string)$pcData['ram_gb']) || (int)$pcData['ram_gb'] < 1)) $errors[]='RAM harus berupa angka minimal 1 GB.';
        $uniqueChecks=[['assets','code',$data['code']??null,'Kode aset'],['pc_details','pc_name',$pcData['pc_name']??null,'Nama komputer'],['pc_details','ip_address',$pcData['ip_address']??null,'Alamat IP']];
        foreach($uniqueChecks as [$uniqueTable,$uniqueColumn,$uniqueValue,$uniqueLabel]){
            if($uniqueValue===null||$uniqueValue==='')continue;
            if($uniqueTable==='assets'){$q='SELECT COUNT(*) FROM assets WHERE code=?'.($id?' AND id<>?':'');$args=$id?[$uniqueValue,$id]:[$uniqueValue];}
            else{$q="SELECT COUNT(*) FROM pc_details WHERE $uniqueColumn=?".($id?' AND asset_id<>?':'');$args=$id?[$uniqueValue,$id]:[$uniqueValue];}
            $check=$pdo->prepare($q);$check->execute($args);if((int)$check->fetchColumn()>0)$errors[]="$uniqueLabel sudah digunakan.";
        }
    }
    if($errors){flash('error',implode(' ',$errors));$_SESSION['_old']=$data+$pcData;redirect($module.'/'.($id?'edit/'.$id:'create'));}
    if(isset($config['type']))$data['type']=$config['type'];
    if($module==='pemeriksaan')$data['inspector_id']=Auth::user()['id'];
    try{$pdo->beginTransaction();$allowedColumns=array_values(array_unique([...array_keys($config['fields']),'type','created_by']));$columns=Sql::identifiers(array_keys($data),$allowedColumns);if($id){$set=implode(',',array_map(fn($k)=>"$k=?",$columns));$stmt=$pdo->prepare("UPDATE $table SET $set".(in_array($table,['assets','software','tasks'],true)?',updated_at=CURRENT_TIMESTAMP':'').' WHERE id=?');$stmt->execute([...array_values($data),$id]);$verb='update';}else{$cols=implode(',',$columns);$marks=implode(',',array_fill(0,count($data),'?'));$stmt=$pdo->prepare("INSERT INTO $table($cols) VALUES($marks)");$stmt->execute(array_values($data));$id=(int)$pdo->lastInsertId();$verb='create';}if($module==='pc'){$check=$pdo->prepare('SELECT COUNT(*) FROM pc_details WHERE asset_id=?');$check->execute([$id]);$exists=(int)$check->fetchColumn();$pcColumns=Sql::identifiers(array_keys($pcData),['pc_name','ip_address','processor','ram_gb','storage_type','storage_value','os','os_version','monitor_condition','peripheral_condition','last_checked_at','additional_devices','last_os_update_at']);if($exists){$set=implode(',',array_map(fn($k)=>"$k=?",$pcColumns));$stmt=$pdo->prepare("UPDATE pc_details SET $set WHERE asset_id=?");$stmt->execute([...array_values($pcData),$id]);}else{$cols=implode(',',$pcColumns);$marks=implode(',',array_fill(0,count($pcData),'?'));$stmt=$pdo->prepare("INSERT INTO pc_details(asset_id,$cols) VALUES(?,$marks)");$stmt->execute([$id,...array_values($pcData)]);}}Auth::audit($verb,$table,$id,$config['title']);$pdo->commit();flash('success','Data berhasil disimpan.');}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('[SIMIT] save '.$module.': '.$e->getMessage());$code=(int)($e instanceof PDOException?($e->errorInfo[1]??$e->getCode()):0);$message=$code===1062?($module==='pc'?'Kode aset, nama komputer, atau alamat IP sudah digunakan.':'Data dengan nilai unik tersebut sudah digunakan.'):'Data gagal disimpan. Periksa isian dan hubungan data, lalu coba lagi.';flash('error',$message);}
    if($module==='software'&&$id){
        $stmt=$pdo->prepare('SELECT * FROM software WHERE id=?');$stmt->execute([$id]);$sw=$stmt->fetch();
        if($sw&&in_array($sw['status'],['Perlu Install','Perlu Dihapus'],true)){
            $kind=$sw['status']==='Perlu Install'?'INSTALL':'REMOVE';$title=($kind==='INSTALL'?'Instal ':'Hapus ').$sw['name'];$due=$kind==='INSTALL'?($sw['starts_at']??null):($sw['ends_at']??null);$prefix=$kind==='INSTALL'?'Instal ':'Hapus ';
            $check=$pdo->prepare("SELECT COUNT(*) FROM tasks WHERE software_id=? AND title LIKE ? AND status NOT IN ('Selesai','Dibatalkan')");$check->execute([$id,$prefix.'%']);
            if(!(int)$check->fetchColumn()){
                $next=1;foreach($pdo->query("SELECT number FROM tasks WHERE number LIKE 'TSK-%'")->fetchAll(PDO::FETCH_COLUMN) as $existingNumber){if(preg_match('/^TSK-(\d+)$/',(string)$existingNumber,$match))$next=max($next,(int)$match[1]+1);}
                $number='TSK-'.str_pad((string)$next,3,'0',STR_PAD_LEFT);
                $pdo->prepare("INSERT INTO tasks(number,title,description,category,priority,status,due_at,software_id,created_by) VALUES(?,?,?,?,?,'Dikerjakan',?,?,?)")->execute([$number,$title,'Tugas otomatis dari status software: '.$sw['status'],'Software','Sedang',$due,$id,Auth::user()['id']]);
            }
        }elseif($sw){$pdo->prepare("UPDATE tasks SET status='Dibatalkan',updated_at=CURRENT_TIMESTAMP WHERE software_id=? AND status NOT IN ('Selesai','Dibatalkan')")->execute([$id]);}
    }
    redirect($module);
}
if ($action==='delete' && $method==='POST') { Gate::authorize(ModulePolicy::delete(Auth::user(),$module));$ownerCheck=$pdo->prepare("SELECT id FROM $table WHERE id=?");$ownerCheck->execute([$id]);Gate::authorize((bool)$ownerCheck->fetchColumn(),'Data tidak ditemukan.',true);Csrf::verify();$stmt=$pdo->prepare("DELETE FROM $table WHERE id=?");try{$stmt->execute([$id]);Auth::audit('delete',$table,$id,$config['title']);flash('success','Data berhasil dihapus.');}catch(Throwable $e){flash('error','Data memiliki riwayat dan tidak dapat dihapus.');}redirect($module); }
if ($module==='tugas'&&$action==='ambil'&&$method==='POST') { Csrf::verify();$check=$pdo->prepare('SELECT assignee_id FROM tasks WHERE id=? AND status=\'Tersedia\'');$check->execute([$id]);$current=$check->fetchColumn();if($current===false){flash('error',__('Tugas tidak tersedia.','Task is not available.'));redirect('tugas');}if($current===null){redirect('tugas/hasil/'.$id);} $stmt=$pdo->prepare("UPDATE tasks SET assignee_id=?,status='Dikerjakan',taken_at=CURRENT_TIMESTAMP,updated_at=CURRENT_TIMESTAMP WHERE id=? AND status='Tersedia' AND assignee_id IS NULL");$stmt->execute([Auth::user()['id'],$id]);flash($stmt->rowCount()?'success':'error',$stmt->rowCount()?__('Tugas berhasil diambil.','Task claimed successfully.'):__('Tugas sudah diambil pengguna lain.','Task was claimed by another user.'));redirect('tugas'); }
http_response_code(404);View::render('crud/error',['title'=>'Tidak ditemukan','message'=>'Tindakan tidak tersedia.']);

