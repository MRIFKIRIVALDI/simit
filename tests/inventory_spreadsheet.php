<?php
declare(strict_types=1);
require dirname(__DIR__) . '/bootstrap.php';

use Simit\Core\{Database,InventorySheet};

$pdo=Database::connection();
foreach(['pc','perangkat'] as $type){
    $rows=InventorySheet::rows($pdo,$type);
    $file=InventorySheet::xlsx($type,$rows);
    try{
        $parsed=InventorySheet::read($file,$type,'xlsx');
        if(count($parsed)!==count($rows)||($rows&&$parsed[0][0]!==$rows[0][0]))throw new RuntimeException("Excel $type tidak cocok setelah dibaca kembali.");
    }finally{unlink($file);}
    $template=InventorySheet::xlsx($type,[]);
    try{if(InventorySheet::read($template,$type,'xlsx')!==[])throw new RuntimeException("Template $type tidak kosong.");}
    finally{unlink($template);}
    echo strtoupper($type).': '.count($rows)." baris; ekspor dan template terbaca.\n";
    if($rows){
        $existing=InventorySheet::import($pdo,$type,[$rows[0]],true);
        if($existing['updated']!==1||$existing['created']!==0)throw new RuntimeException("Upsert $type tidak mengenali ID lama.");
        $new=$rows[0];$new[0]='INV-TEST-'.strtoupper($type).'-CHECK';
        if($type==='pc'){$new[1]='TEST-PC-CHECK';$new[3]='';}
        $created=InventorySheet::import($pdo,$type,[$new],true);
        if($created['created']!==1)throw new RuntimeException("Upsert $type tidak mengenali ID baru.");
        $check=$pdo->prepare('SELECT COUNT(*) FROM assets WHERE code=?');$check->execute([$new[0]]);
        if((int)$check->fetchColumn()!==0)throw new RuntimeException('Simulasi import menulis data permanen.');
        echo strtoupper($type).": simulasi ID lama diperbarui dan ID baru ditambahkan; transaksi dibatalkan.\n";
    }
}
$groups=(int)$pdo->query("SELECT COUNT(*) FROM assets WHERE type='Perangkat' AND archived_at IS NULL")->fetchColumn();
$units=(int)$pdo->query("SELECT COALESCE(SUM(quantity),0) FROM assets WHERE type='Perangkat' AND archived_at IS NULL")->fetchColumn();
echo "Dashboard perangkat: $groups baris, $units unit.\n";
if(isset($argv[1],$argv[2])){
    echo 'CSV PC sumber: '.count(InventorySheet::read($argv[1],'pc','csv'))." baris.\n";
    echo 'CSV perangkat sumber: '.count(InventorySheet::read($argv[2],'perangkat','csv'))." baris.\n";
}
