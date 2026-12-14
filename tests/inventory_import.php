<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

$db = Simit\Core\Database::connection();
$count = $db->query("SELECT type,COUNT(*) total FROM assets WHERE archived_at IS NULL GROUP BY type")->fetchAll(PDO::FETCH_KEY_PAIR);
if ((int)($count['PC'] ?? 0) < 42 || (int)($count['Perangkat'] ?? 0) < 67) throw new RuntimeException('Jumlah inventaris hasil import kurang.');
if ((int)$db->query("SELECT COUNT(*) FROM pc_details WHERE ip_address='192.168.56.1'")->fetchColumn() !== 1) throw new RuntimeException('IP ganda masih tersimpan.');
$stmt = $db->prepare('SELECT p.ip_address FROM pc_details p JOIN assets a ON a.id=p.asset_id WHERE a.code=?');
foreach (['INV-LAB2-PC-002','INV-LAB2-PC-011'] as $code) {
    $stmt->execute([$code]);
    if ($stmt->fetchColumn() !== null) throw new RuntimeException("IP $code belum kosong.");
}
if ((int)$db->query("SELECT COUNT(*) FROM assets WHERE code LIKE 'INV-IMP-PL-%'")->fetchColumn() !== 22) throw new RuntimeException('ID sementara perangkat belum lengkap.');
$mapped = $db->query("SELECT p.additional_devices,p.last_checked_at,a.location_id FROM pc_details p JOIN assets a ON a.id=p.asset_id WHERE a.code='INV-LAB1-PC-001'")->fetch();
if (!$mapped || $mapped['additional_devices'] !== 'Webcam' || $mapped['last_checked_at'] !== '2026-07-01') throw new RuntimeException('Detail PC tidak sesuai sumber.');
$device = $db->query("SELECT a.name,a.status FROM assets a WHERE a.code='INV-IMP-PL-001'")->fetch();
if (!$device || $device['name'] !== 'Router' || $device['status'] !== 'Belum diperiksa') throw new RuntimeException('Perangkat tanpa ID tidak sesuai sumber.');
echo "Inventory import verified: PC={$count['PC']}, Perangkat={$count['Perangkat']}, generated IDs=22.\n";
