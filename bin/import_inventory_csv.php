<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use Simit\Core\Database;

/**
 * Import the two inventory CSV exports without deleting existing rows.
 *
 * Dry-run is the default. Use --apply only after reviewing the preview.
 */

function argValue(array $argv, string $name): ?string
{
    $prefix = $name . '=';
    foreach ($argv as $arg) {
        if (str_starts_with($arg, $prefix)) return substr($arg, strlen($prefix));
    }
    return null;
}

function csvRows(string $path, int $skipLines): Generator
{
    $handle = fopen($path, 'rb');
    if ($handle === false) throw new RuntimeException("Tidak dapat membuka CSV: $path");
    try {
        for ($i = 0; $i < $skipLines; $i++) fgetcsv($handle);
        while (($row = fgetcsv($handle)) !== false) yield $row;
    } finally { fclose($handle); }
}

function value(array $row, int $index): ?string
{
    $value = trim((string)($row[$index] ?? ''));
    return $value === '' ? null : $value;
}

function dateValue(?string $value): ?string
{
    if ($value === null) return null;
    $date = DateTimeImmutable::createFromFormat('!d/m/Y', $value);
    return $date && $date->format('d/m/Y') === $value ? $date->format('Y-m-d') : null;
}

function canonicalLocation(?string $name): ?string
{
    if ($name === null) return null;
    $key = strtolower(preg_replace('/\s+/', ' ', trim($name)) ?? '');
    return match ($key) {
        'ruang lab 1' => 'Lab 1',
        'ruang lab 2' => 'Lab 2',
        'ruang staff', 'ruang staf' => 'Ruang Staf',
        default => trim($name),
    };
}

function lookupId(PDO $pdo, string $table, string $name): int
{
    $allowed = ['locations', 'asset_categories'];
    if (!in_array($table, $allowed, true)) throw new InvalidArgumentException('Lookup table tidak diizinkan.');
    $stmt = $pdo->prepare("INSERT INTO $table(name) VALUES(?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)");
    $stmt->execute([$name]);
    return (int)$pdo->lastInsertId();
}

$pcPath = argValue($argv, '--pc');
$devicePath = argValue($argv, '--devices');
$apply = in_array('--apply', $argv, true);
if (!$pcPath || !$devicePath) {
    fwrite(STDERR, "Usage: php bin/import_inventory_csv.php --pc=FILE --devices=FILE [--apply]\n");
    exit(2);
}

$pcRows = [];
$deviceRows = [];
$seenIps = [];
$clearedIps = [];
$seenNames = [];
$renamedPcs = [];
foreach (csvRows($pcPath, 4) as $row) {
    $code = value($row, 1);
    if ($code === null || strtoupper($code) === 'TOTAL PC') continue;
    $ip = value($row, 4);
    if ($ip !== null && (filter_var($ip, FILTER_VALIDATE_IP) === false || isset($seenIps[$ip]))) {
        $clearedIps[] = $code . ' (' . $ip . ')';
        $ip = null;
    }
    if ($ip !== null) $seenIps[$ip] = true;
    $name = value($row, 2);
    $pcName = $name ?? $code;
    if (isset($seenNames[$pcName])) {
        $pcName .= ' [' . $code . ']';
        $renamedPcs[] = $code . ' = ' . $pcName;
    }
    $seenNames[$pcName] = true;
    $pcRows[] = [
        'code' => $code,
        'name' => $name,
        'pc_name' => $pcName,
        'location' => canonicalLocation(value($row, 3)),
        'ip_address' => $ip,
        'storage_type' => value($row, 5),
        'ram_gb' => value($row, 6),
        'storage_value' => value($row, 7),
        'processor' => value($row, 8),
        'os' => value($row, 9),
        'status' => value($row, 10) ?? 'Baik',
        'monitor_condition' => value($row, 11),
        'peripheral_condition' => value($row, 12),
        'last_checked_at' => dateValue(value($row, 13)),
        'additional_devices' => value($row, 14),
        'last_os_update_at' => dateValue(value($row, 15)),
        'os_version' => value($row, 16),
        'notes' => value($row, 17),
        'physical_condition' => value($row, 18) ?? 'Baik',
    ];
}
$generatedCodes = [];
foreach (csvRows($devicePath, 4) as $row) {
    $code = value($row, 2);
    $name = value($row, 4);
    if ($code === null && $name === null) continue;
    if ($code === null) {
        $code = 'INV-IMP-PL-' . str_pad((string)(count($generatedCodes) + 1), 3, '0', STR_PAD_LEFT);
        $generatedCodes[] = $code . ' = ' . $name;
    }
    $deviceRows[] = [
        'code' => $code,
        'category' => value($row, 3),
        'name' => $name,
        'brand' => value($row, 5),
        'model' => value($row, 6),
        'quantity' => max(1, (int)(value($row, 7) ?? 1)),
        'location' => canonicalLocation(value($row, 8)),
        'status' => value($row, 9) ?? 'Belum diperiksa',
        'physical_condition' => value($row, 10) ?? 'Belum diperiksa',
        'last_checked_at' => dateValue(value($row, 11)),
        'notes' => value($row, 12),
        'pic' => value($row, 13),
    ];
}

printf("Preview sumber:\n- PC: %d\n- Perangkat: %d (ID dibuat: %d)\n- IP dikosongkan: %s\n- Nama PC diberi pembeda: %s\n", count($pcRows), count($deviceRows), count($generatedCodes), implode(', ', $clearedIps) ?: '-', implode(', ', $renamedPcs) ?: '-');
foreach ($generatedCodes as $generated) echo "  $generated\n";
if (!$apply) { echo "Mode preview: tidak ada perubahan database. Tambahkan --apply setelah konflik diperiksa.\n"; exit(0); }

if ((string)env('APP_ENV', '') !== 'local') { fwrite(STDERR, "Import hanya diizinkan di APP_ENV=local.\n"); exit(2); }
$pdo = Database::connection();
$pdo->beginTransaction();
try {
    $assetByCode = $pdo->prepare('SELECT id FROM assets WHERE code=?');
    $insertAsset = $pdo->prepare('INSERT INTO assets(code,type,category_id,location_id,name,brand,model,quantity,status,physical_condition,last_checked_at,pic,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $updateAsset = $pdo->prepare('UPDATE assets SET type=?,category_id=?,location_id=?,name=?,brand=?,model=?,quantity=?,status=?,physical_condition=?,last_checked_at=?,pic=?,notes=?,updated_at=CURRENT_TIMESTAMP WHERE id=?');
    $pcByAsset = $pdo->prepare('SELECT id FROM pc_details WHERE asset_id=?');
    $insertPc = $pdo->prepare('INSERT INTO pc_details(asset_id,pc_name,ip_address,processor,ram_gb,storage_type,storage_value,os,os_version,monitor_condition,peripheral_condition,last_checked_at,additional_devices,last_os_update_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $updatePc = $pdo->prepare('UPDATE pc_details SET pc_name=?,ip_address=?,processor=?,ram_gb=?,storage_type=?,storage_value=?,os=?,os_version=?,monitor_condition=?,peripheral_condition=?,last_checked_at=?,additional_devices=?,last_os_update_at=? WHERE asset_id=?');

    foreach ($pcRows as $row) {
        $locationId = $row['location'] ? lookupId($pdo, 'locations', $row['location']) : null;
        $assetByCode->execute([$row['code']]); $assetId = $assetByCode->fetchColumn();
        $asset = ['PC', null, $locationId, $row['name'] ?? $row['code'], null, null, 1, $row['status'], $row['physical_condition'], null, null, $row['notes']];
        if ($assetId) { $updateAsset->execute([...$asset, (int)$assetId]); }
        else { $insertAsset->execute([$row['code'], ...$asset]); $assetId = $pdo->lastInsertId(); }
        $pcByAsset->execute([$assetId]);
        $pc = [$row['pc_name'], $row['ip_address'], $row['processor'], $row['ram_gb'] !== null ? (int)$row['ram_gb'] : null, $row['storage_type'], $row['storage_value'], $row['os'], $row['os_version'], $row['monitor_condition'], $row['peripheral_condition'], $row['last_checked_at'], $row['additional_devices'], $row['last_os_update_at']];
        if ($pcByAsset->fetchColumn()) $updatePc->execute([...$pc, $assetId]); else $insertPc->execute([$assetId, ...$pc]);
    }
    foreach ($deviceRows as $row) {
        $categoryId = $row['category'] ? lookupId($pdo, 'asset_categories', $row['category']) : null;
        $locationId = $row['location'] ? lookupId($pdo, 'locations', $row['location']) : null;
        $assetByCode->execute([$row['code']]); $assetId = $assetByCode->fetchColumn();
        $asset = ['Perangkat', $categoryId, $locationId, $row['name'], $row['brand'], $row['model'], $row['quantity'], $row['status'], $row['physical_condition'], $row['last_checked_at'], $row['pic'], $row['notes']];
        if ($assetId) $updateAsset->execute([...$asset, (int)$assetId]); else { $insertAsset->execute([$row['code'], ...$asset]); $assetId = $pdo->lastInsertId(); }
    }
    $pdo->commit();
    echo "Import selesai tanpa menghapus data existing.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Import dibatalkan dan transaksi di-rollback: {$e->getMessage()}\n");
    exit(1);
}
