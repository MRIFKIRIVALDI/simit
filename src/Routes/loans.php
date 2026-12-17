<?php
declare(strict_types=1);

use Simit\Core\{Auth,Csrf,Upload,View};

if ($path !== 'peminjaman' && !str_starts_with($path, 'peminjaman/')) return;

$userId = (int) Auth::user()['id'];
$isAdmin = Auth::isAdmin();
$segments = explode('/', $path);
$loanId = isset($segments[2]) && ctype_digit($segments[2]) ? (int) $segments[2] : 0;
$action = $segments[1] ?? '';

if ($action === 'surat' && $method === 'GET' && $loanId > 0) {
    $stmt = $pdo->prepare('SELECT requester_id,responsible_user_id,letter_stored_name,letter_mime_type FROM loans WHERE id=?');
    $stmt->execute([$loanId]); $loan = $stmt->fetch();
    if (!$loan || (!$isAdmin && (int)$loan['requester_id'] !== $userId && (int)$loan['responsible_user_id'] !== $userId)) { http_response_code(404); exit('Tidak ditemukan.'); }
    $file = BASE_PATH . '/storage/loan-letters/' . basename((string)$loan['letter_stored_name']);
    if (!is_file($file)) { http_response_code(404); exit('Surat tidak tersedia.'); }
    header('Content-Type: ' . $loan['letter_mime_type']);
    header('Content-Disposition: attachment; filename="surat-peminjaman-' . $loanId . '.' . (['application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png'][$loan['letter_mime_type']] ?? 'bin') . '"');
    header('Content-Length: ' . filesize($file)); header('Cache-Control: private, no-store'); readfile($file); exit;
}

if ($path === 'peminjaman/ketersediaan' && $method === 'GET') {
    $start = (string)($_GET['starts_on'] ?? ''); $end = (string)($_GET['ends_on'] ?? '');
    $startDate = DateTimeImmutable::createFromFormat('!Y-m-d',$start);
    $endDate = DateTimeImmutable::createFromFormat('!Y-m-d',$end);
    if (!$startDate || !$endDate || $startDate->format('Y-m-d')!==$start || $endDate->format('Y-m-d')!==$end || $start>$end) { http_response_code(400); exit('Periode tidak valid.'); }
    $stmt=$pdo->prepare("SELECT a.id,a.quantity-COALESCE((SELECT SUM(li.quantity) FROM loan_items li JOIN loans l ON l.id=li.loan_id WHERE li.asset_id=a.id AND l.status IN ('Diajukan','Disetujui') AND l.starts_on<=? AND (l.ends_on>=? OR (l.status='Disetujui' AND l.ends_on<CURDATE()))),0) available FROM assets a WHERE a.archived_at IS NULL AND a.status='Baik' AND a.quantity>0");
    $stmt->execute([$end,$start]);
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store, private');
    echo json_encode(array_column($stmt->fetchAll(), 'available', 'id'), JSON_THROW_ON_ERROR); exit;
}

if ($path === 'peminjaman/baru' && $method === 'GET') {
    $users = $pdo->query('SELECT id,name,role FROM users WHERE is_active=1 ORDER BY name')->fetchAll();
    $assets = $pdo->query("SELECT id,code,name,type,quantity FROM assets WHERE archived_at IS NULL AND status='Baik' AND quantity>0 ORDER BY type,code")->fetchAll();
    View::render('loans/form', ['title'=>__('Ajukan peminjaman','Request a loan'),'users'=>$users,'assets'=>$assets,'userId'=>$userId]); exit;
}

if ($path === 'peminjaman/simpan' && $method === 'POST') {
    Csrf::verify();
    $borrower = trim((string)($_POST['borrower_name'] ?? ''));
    $responsible = filter_var($_POST['responsible_user_id'] ?? null, FILTER_VALIDATE_INT);
    $start = trim((string)($_POST['starts_on'] ?? '')); $end = trim((string)($_POST['ends_on'] ?? ''));
    $startDate = DateTimeImmutable::createFromFormat('!Y-m-d', $start); $endDate = DateTimeImmutable::createFromFormat('!Y-m-d', $end);
    $items = [];
    foreach ((array)($_POST['quantity'] ?? []) as $assetId => $quantity) {
        if (ctype_digit((string)$assetId) && ctype_digit((string)$quantity) && (int)$quantity > 0) $items[(int)$assetId] = (int)$quantity;
    }
    $letter = null;
    try {
        if ($borrower === '' || mb_strlen($borrower) > 190) throw new RuntimeException('Nama peminjam wajib diisi, maksimal 190 karakter.');
        if (!$startDate || !$endDate || $startDate->format('Y-m-d') !== $start || $endDate->format('Y-m-d') !== $end || $start > $end) throw new RuntimeException('Periode peminjaman tidak valid.');
        if (!$responsible) throw new RuntimeException('Pilih pengguna yang bertanggung jawab.');
        if (!$items || count($items) > 100) throw new RuntimeException('Pilih sedikitnya satu alat, maksimal 100 jenis.');
        $pdo->beginTransaction();
        $userStmt = $pdo->prepare('SELECT id FROM users WHERE id=? AND is_active=1'); $userStmt->execute([$responsible]);
        if (!$userStmt->fetchColumn()) throw new RuntimeException('Penanggung jawab tidak aktif.');
        $assetStmt = $pdo->prepare("SELECT id,code,quantity FROM assets WHERE id=? AND archived_at IS NULL AND status='Baik' FOR UPDATE");
        $reservedStmt = $pdo->prepare("SELECT COALESCE(SUM(li.quantity),0) FROM loan_items li JOIN loans l ON l.id=li.loan_id WHERE li.asset_id=? AND l.status IN ('Diajukan','Disetujui') AND l.starts_on<=? AND (l.ends_on>=? OR (l.status='Disetujui' AND l.ends_on<CURDATE()))");
        ksort($items);
        foreach ($items as $assetId => $quantity) {
            $assetStmt->execute([$assetId]); $asset = $assetStmt->fetch();
            if (!$asset) throw new RuntimeException('Alat yang dipilih tidak tersedia.');
            $reservedStmt->execute([$assetId,$end,$start]);
            if ($quantity > (int)$asset['quantity'] - (int)$reservedStmt->fetchColumn()) throw new RuntimeException('Stok alat ' . $asset['code'] . ' tidak cukup pada periode tersebut.');
        }
        $letter = Upload::loanLetter($_FILES['letter'] ?? []);
        $pdo->prepare('INSERT INTO loans(requester_id,borrower_name,responsible_user_id,starts_on,ends_on,letter_original_name,letter_stored_name,letter_mime_type,letter_size_bytes) VALUES(?,?,?,?,?,?,?,?,?)')
            ->execute([$userId,$borrower,$responsible,$start,$end,$letter['original_name'],$letter['stored_name'],$letter['mime_type'],$letter['size_bytes']]);
        $newId = (int)$pdo->lastInsertId(); $number = 'PJM-' . date('Y') . '-' . str_pad((string)$newId, 5, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE loans SET number=? WHERE id=?')->execute([$number,$newId]);
        $itemStmt = $pdo->prepare('INSERT INTO loan_items(loan_id,asset_id,quantity) VALUES(?,?,?)');
        foreach ($items as $assetId => $quantity) $itemStmt->execute([$newId,$assetId,$quantity]);
        Auth::audit('create','loans',$newId,'Pengajuan peminjaman ' . $number); $pdo->commit();
        try {
            $admins = $pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($admins as $adminId) notify_user((int)$adminId,'Pengajuan peminjaman baru',$number . ' diajukan oleh ' . Auth::user()['name'],'/peminjaman/detail/'.$newId);
        } catch (Throwable $notificationError) { error_log('[SIMIT] loan notification: ' . $notificationError->getMessage()); }
        flash('success','Pengajuan ' . $number . ' berhasil disimpan dan menunggu persetujuan admin.'); redirect('peminjaman/detail/'.$newId,303);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack(); Upload::remove($letter['path'] ?? null);
        error_log('[SIMIT] loan create: ' . $e->getMessage());
        flash('error',$e instanceof RuntimeException ? $e->getMessage() : 'Pengajuan gagal disimpan. Periksa data dan coba lagi.'); redirect('peminjaman/baru',303);
    }
}

if ($action === 'status' && $loanId > 0 && $method === 'POST') {
    Auth::requireAdmin(); Csrf::verify();
    $newStatus = (string)($_POST['status'] ?? '');
    if (!in_array($newStatus,['Disetujui','Ditolak','Dikembalikan'],true)) { http_response_code(400); exit('Status tidak valid.'); }
    try {
        $pdo->beginTransaction(); $stmt = $pdo->prepare('SELECT * FROM loans WHERE id=? FOR UPDATE'); $stmt->execute([$loanId]); $loan = $stmt->fetch();
        if (!$loan || !(($loan['status']==='Diajukan' && in_array($newStatus,['Disetujui','Ditolak'],true)) || ($loan['status']==='Disetujui' && $newStatus==='Dikembalikan'))) throw new RuntimeException('Perubahan status tidak tersedia.');
        if ($newStatus === 'Disetujui') {
            $items = $pdo->prepare('SELECT asset_id,quantity FROM loan_items WHERE loan_id=? ORDER BY asset_id'); $items->execute([$loanId]);
            $assetStmt = $pdo->prepare("SELECT code,quantity FROM assets WHERE id=? AND archived_at IS NULL AND status='Baik' FOR UPDATE");
            $reservedStmt = $pdo->prepare("SELECT COALESCE(SUM(li.quantity),0) FROM loan_items li JOIN loans l ON l.id=li.loan_id WHERE li.asset_id=? AND l.id<>? AND l.status IN ('Diajukan','Disetujui') AND l.starts_on<=? AND (l.ends_on>=? OR (l.status='Disetujui' AND l.ends_on<CURDATE()))");
            foreach ($items->fetchAll() as $item) {
                $assetStmt->execute([$item['asset_id']]); $asset = $assetStmt->fetch();
                $reservedStmt->execute([$item['asset_id'],$loanId,$loan['ends_on'],$loan['starts_on']]);
                if (!$asset || (int)$item['quantity'] > (int)$asset['quantity'] - (int)$reservedStmt->fetchColumn()) throw new RuntimeException('Stok alat tidak lagi cukup; periksa inventaris dan periode.');
            }
        }
        if ($newStatus === 'Dikembalikan') {
            $returnNote = trim((string)($_POST['review_note'] ?? ''));
            $combinedNote = $returnNote === '' ? $loan['review_note'] : mb_substr(trim((string)$loan['review_note'] . "\nPengembalian: " . $returnNote),0,500);
            $pdo->prepare("UPDATE loans SET status='Dikembalikan',returned_at=CURRENT_TIMESTAMP,review_note=?,updated_at=CURRENT_TIMESTAMP WHERE id=?")->execute([$combinedNote,$loanId]);
        } else {
            $note = mb_substr(trim((string)($_POST['review_note'] ?? '')),0,500);
            $pdo->prepare('UPDATE loans SET status=?,reviewed_by=?,reviewed_at=CURRENT_TIMESTAMP,review_note=?,updated_at=CURRENT_TIMESTAMP WHERE id=?')
                ->execute([$newStatus,$userId,$note ?: null,$loanId]);
        }
        Auth::audit('status','loans',$loanId,$loan['status'].' -> '.$newStatus); $pdo->commit();
        try {
            foreach (array_unique([(int)$loan['requester_id'],(int)$loan['responsible_user_id']]) as $notifyId) notify_user($notifyId,'Status peminjaman',$loan['number'].' '.$newStatus,'/peminjaman/detail/'.$loanId);
        } catch (Throwable $notificationError) { error_log('[SIMIT] loan notification: ' . $notificationError->getMessage()); }
        flash('success','Status peminjaman diperbarui.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('error',$e instanceof RuntimeException ? $e->getMessage() : 'Status gagal diperbarui.');
    }
    redirect('peminjaman/detail/'.$loanId,303);
}

if ($action === 'detail' && $loanId > 0 && $method === 'GET') {
    $stmt = $pdo->prepare('SELECT l.*,requester.name requester_name,responsible.name responsible_name,reviewer.name reviewer_name FROM loans l JOIN users requester ON requester.id=l.requester_id JOIN users responsible ON responsible.id=l.responsible_user_id LEFT JOIN users reviewer ON reviewer.id=l.reviewed_by WHERE l.id=?');
    $stmt->execute([$loanId]); $loan = $stmt->fetch();
    if (!$loan || (!$isAdmin && (int)$loan['requester_id'] !== $userId && (int)$loan['responsible_user_id'] !== $userId)) { http_response_code(404); View::render('crud/error',['title'=>'Tidak ditemukan','message'=>'Peminjaman tidak tersedia.']); exit; }
    $stmt = $pdo->prepare('SELECT li.quantity,a.code,a.name,a.type FROM loan_items li JOIN assets a ON a.id=li.asset_id WHERE li.loan_id=? ORDER BY a.code');
    $stmt->execute([$loanId]); $items = $stmt->fetchAll();
    View::render('loans/detail',['title'=>__('Detail peminjaman','Loan details'),'loan'=>$loan,'items'=>$items,'isAdmin'=>$isAdmin]); exit;
}

if ($path === 'peminjaman' && $method === 'GET') {
    $sql = 'SELECT l.*,requester.name requester_name,responsible.name responsible_name,(SELECT COUNT(*) FROM loan_items li WHERE li.loan_id=l.id) asset_count FROM loans l JOIN users requester ON requester.id=l.requester_id JOIN users responsible ON responsible.id=l.responsible_user_id';
    $args = [];
    if (!$isAdmin) { $sql .= ' WHERE l.requester_id=? OR l.responsible_user_id=?'; $args=[$userId,$userId]; }
    $sql .= ' ORDER BY l.created_at DESC,l.id DESC LIMIT 200';
    $stmt=$pdo->prepare($sql); $stmt->execute($args);
    View::render('loans/index',['title'=>__('Peminjaman','Loans'),'rows'=>$stmt->fetchAll(),'isAdmin'=>$isAdmin]); exit;
}

http_response_code(404); View::render('crud/error',['title'=>'Tidak ditemukan','message'=>'Halaman peminjaman tidak tersedia.']); exit;
