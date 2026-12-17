<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

$pdo = Simit\Core\Database::connection();
if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') { fwrite(STDERR, "Test requires local MySQL.\n"); exit(1); }
foreach (['loans','loan_items'] as $table) {
    $stmt = $pdo->prepare('SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?'); $stmt->execute([$table]);
    if (!$stmt->fetchColumn()) { fwrite(STDERR, "Missing table: $table\n"); exit(1); }
}
$userId = $pdo->query('SELECT id FROM users WHERE is_active=1 ORDER BY id LIMIT 1')->fetchColumn();
$assetId = $pdo->query("SELECT id FROM assets WHERE archived_at IS NULL AND status='Baik' ORDER BY id LIMIT 1")->fetchColumn();
if (!$userId || !$assetId) { echo "Schema OK; transactional relation test skipped (no active user or available asset).\n"; exit(0); }

$before = (int)$pdo->query('SELECT COUNT(*) FROM loans')->fetchColumn();
$pdo->beginTransaction();
try {
    $pdo->prepare('INSERT INTO loans(requester_id,borrower_name,responsible_user_id,starts_on,ends_on,letter_original_name,letter_stored_name,letter_mime_type,letter_size_bytes) VALUES(?,?,?,?,?,?,?,?,?)')
        ->execute([$userId,'Test rollback',$userId,'2099-01-01','2099-01-02','test.pdf','test-only.pdf','application/pdf',1]);
    $loanId = (int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO loan_items(loan_id,asset_id,quantity) VALUES(?,?,?)')->execute([$loanId,$assetId,1]);
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM loans l JOIN loan_items li ON li.loan_id=l.id JOIN assets a ON a.id=li.asset_id WHERE l.id=? AND l.requester_id=?');
    $stmt->execute([$loanId,$userId]);
    if ((int)$stmt->fetchColumn() !== 1) throw new RuntimeException('Loan relation failed.');
    $reserved = $pdo->prepare("SELECT COALESCE(SUM(li.quantity),0) FROM loan_items li JOIN loans l ON l.id=li.loan_id WHERE li.asset_id=? AND l.status IN ('Diajukan','Disetujui') AND l.starts_on<=? AND (l.ends_on>=? OR (l.status='Disetujui' AND l.ends_on<CURDATE()))");
    $reserved->execute([$assetId,'2099-01-02','2099-01-01']);
    if ((int)$reserved->fetchColumn() < 1) throw new RuntimeException('Overlapping loan did not reserve stock.');
    echo "Schema and loan/user/asset relations OK. Test transaction rolled back.\n";
} finally {
    if ($pdo->inTransaction()) $pdo->rollBack();
}
if ((int)$pdo->query('SELECT COUNT(*) FROM loans')->fetchColumn() !== $before) { fwrite(STDERR,"Rollback failed.\n"); exit(1); }
