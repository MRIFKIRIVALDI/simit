<?php
namespace Simit\Core;

use DOMDocument;
use DOMXPath;
use PDO;
use RuntimeException;
use ZipArchive;

final class InventorySheet
{
    public static function columns(string $type): array
    {
        return $type === 'pc'
            ? ['ID PC','Nama PC','Lokasi','IP Address','Tipe Storage','RAM (GB)','Storage 1/2','Prosesor','OS','Status','Kondisi Monitor','Kondisi Keyboard/Mouse','Tanggal Cek Terakhir','Perangkat Tambahan','Update OS terakhir','Versi Windows','Catatan / Masalah','Kondisi Terakhir']
            : ['ID Inventaris','Kategori','Nama Perangkat','Merek','Tipe / Model','Jumlah Unit','Lokasi','Status','Kondisi Fisik','Tanggal Cek','Catatan','PIC'];
    }

    public static function rows(PDO $pdo, string $type): array
    {
        if ($type === 'pc') {
            $sql="SELECT a.code,p.pc_name,l.name location,p.ip_address,p.storage_type,p.ram_gb,p.storage_value,p.processor,p.os,a.status,p.monitor_condition,p.peripheral_condition,p.last_checked_at,p.additional_devices,p.last_os_update_at,p.os_version,a.notes,a.physical_condition FROM assets a LEFT JOIN pc_details p ON p.asset_id=a.id LEFT JOIN locations l ON l.id=a.location_id WHERE a.type='PC' AND a.archived_at IS NULL ORDER BY a.code";
            return array_map(static fn($r)=>array_values($r),$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC));
        }
        $sql="SELECT a.code,c.name category,a.name,a.brand,a.model,a.quantity,l.name location,a.status,a.physical_condition,a.last_checked_at,a.notes,a.pic FROM assets a LEFT JOIN asset_categories c ON c.id=a.category_id LEFT JOIN locations l ON l.id=a.location_id WHERE a.type='Perangkat' AND a.archived_at IS NULL ORDER BY a.code";
        return array_map(static fn($r)=>array_values($r),$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC));
    }

    public static function xlsx(string $type, array $rows): string
    {
        if (!class_exists(ZipArchive::class)) throw new RuntimeException('Ekstensi PHP zip belum aktif.');
        $path=tempnam(sys_get_temp_dir(),'simit_excel_');
        if ($path === false) throw new RuntimeException('File sementara tidak tersedia.');
        $zip=new ZipArchive();
        if ($zip->open($path,ZipArchive::OVERWRITE)!==true) throw new RuntimeException('Workbook tidak dapat dibuat.');
        $xml='<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
        foreach (array_merge([self::columns($type)],$rows) as $index=>$row) {
            $xml.='<row r="'.($index+1).'">';
            foreach ($row as $i=>$value) {
                $column='';$n=$i+1;while($n>0){$n--; $column=chr(65+$n%26).$column;$n=intdiv($n,26);}
                $text=htmlspecialchars((string)($value??''),ENT_XML1|ENT_QUOTES,'UTF-8');
                $xml.='<c r="'.$column.($index+1).'" t="inlineStr"><is><t xml:space="preserve">'.$text.'</t></is></c>';
            }
            $xml.='</row>';
        }
        $xml.='</sheetData></worksheet>';
        $zip->addFromString('[Content_Types].xml','<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
        $zip->addFromString('_rels/.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml','<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Inventaris" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels','<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
        $zip->addFromString('xl/worksheets/sheet1.xml',$xml);$zip->close();
        return $path;
    }

    public static function read(string $path, string $type, string $extension): array
    {
        if ($extension==='csv') {
            $handle=fopen($path,'rb');if(!$handle)throw new RuntimeException('CSV tidak dapat dibaca.');
            $raw=[];while(($row=fgetcsv($handle))!==false){$raw[]=$row;if(count($raw)>5001){fclose($handle);throw new RuntimeException('Maksimal 5.000 baris data per file.');}}fclose($handle);
        } else {
            if(!class_exists(ZipArchive::class))throw new RuntimeException('Ekstensi PHP zip belum aktif.');
            $zip=new ZipArchive();if($zip->open($path)!==true)throw new RuntimeException('Berkas Excel tidak valid.');
            $sheet=$zip->getFromName('xl/worksheets/sheet1.xml');
            if($sheet===false||strlen($sheet)>12000000){$zip->close();throw new RuntimeException('Sheet pertama kosong atau terlalu besar.');}
            $shared=[];$sharedXml=$zip->getFromName('xl/sharedStrings.xml');
            if($sharedXml!==false){if(strlen($sharedXml)>12000000){$zip->close();throw new RuntimeException('Teks bersama Excel terlalu besar.');}$doc=self::xml($sharedXml);$xp=new DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');foreach($xp->query('//s:si') as $item){$text='';foreach($xp->query('.//s:t',$item) as $part)$text.=$part->textContent;$shared[]=$text;}}
            $zip->close();$doc=self::xml($sheet);$xp=new DOMXPath($doc);$xp->registerNamespace('s','http://schemas.openxmlformats.org/spreadsheetml/2006/main');$raw=[];
            foreach($xp->query('//s:sheetData/s:row') as $row){$cells=[];foreach($xp->query('./s:c',$row) as $cell){preg_match('/^[A-Z]+/',(string)$cell->getAttribute('r'),$m);$pos=0;foreach(str_split($m[0]??'A') as $ch)$pos=$pos*26+ord($ch)-64;$pos--; $v=$xp->query('./s:v',$cell)->item(0);$inline=$xp->query('.//s:is//s:t',$cell);$text='';foreach($inline as $part)$text.=$part->textContent;$cells[$pos]=$cell->getAttribute('t')==='s'?($shared[(int)($v?->textContent??0)]??''):($v?->textContent??$text);}if($cells){$end=max(array_keys($cells));$raw[]=array_replace(array_fill(0,$end+1,''),$cells);}if(count($raw)>5001)throw new RuntimeException('Maksimal 5.000 baris data per file.');}
        }
        $columns=self::columns($type);$headerIndex=null;$positions=[];
        foreach(array_slice($raw,0,10) as $i=>$row){$normalized=array_map(static fn($v)=>trim(preg_replace('/^\xEF\xBB\xBF/', '', (string)$v)??(string)$v),$row);if(in_array($columns[0],$normalized,true)){$headerIndex=$i;foreach($columns as $col){$position=array_search($col,$normalized,true);if($position===false&&$col==='Update OS terakhir')$position=array_search('Update OS terahir',$normalized,true);$positions[]=$position;}break;}}
        if($headerIndex===null||in_array(false,$positions,true))throw new RuntimeException('Judul kolom tidak cocok dengan template '.strtoupper($type).'.');
        $result=[];foreach(array_slice($raw,$headerIndex+1) as $row){$values=array_map(static fn($pos)=>trim((string)($row[$pos]??'')),$positions);if(implode('',$values)==='')continue;if(str_starts_with(strtoupper($values[0]),'TOTAL'))continue;$result[]=$values;}
        return $result;
    }

    private static function xml(string $input): DOMDocument
    {
        $doc=new DOMDocument();if(!@$doc->loadXML($input,LIBXML_NONET))throw new RuntimeException('XML Excel tidak valid.');return $doc;
    }

    public static function import(PDO $pdo, string $type, array $rows, bool $dryRun = false): array
    {
        if (!in_array($type,['pc','perangkat'],true)) throw new RuntimeException('Jenis inventaris tidak valid.');
        $result=['created'=>0,'updated'=>0,'skipped'=>0,'errors'=>[]];$seen=[];
        $find=$pdo->prepare('SELECT id,type FROM assets WHERE code=?');
        $lookup=$pdo->prepare('INSERT INTO locations(name) VALUES(?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $category=$pdo->prepare('INSERT INTO asset_categories(name) VALUES(?) ON DUPLICATE KEY UPDATE id=LAST_INSERT_ID(id)');
        $insert=$pdo->prepare('INSERT INTO assets(code,type,category_id,location_id,name,brand,model,quantity,status,physical_condition,last_checked_at,pic,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $update=$pdo->prepare('UPDATE assets SET category_id=?,location_id=?,name=?,brand=?,model=?,quantity=?,status=?,physical_condition=?,last_checked_at=?,pic=?,notes=?,updated_at=CURRENT_TIMESTAMP WHERE id=?');
        $insertPc=$pdo->prepare('INSERT INTO pc_details(asset_id,pc_name,ip_address,processor,ram_gb,storage_type,storage_value,os,os_version,monitor_condition,peripheral_condition,last_checked_at,additional_devices,last_os_update_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $updatePc=$pdo->prepare('UPDATE pc_details SET pc_name=?,ip_address=?,processor=?,ram_gb=?,storage_type=?,storage_value=?,os=?,os_version=?,monitor_condition=?,peripheral_condition=?,last_checked_at=?,additional_devices=?,last_os_update_at=? WHERE asset_id=?');
        $ipOwner=$pdo->prepare('SELECT asset_id FROM pc_details WHERE ip_address=? AND asset_id<>? LIMIT 1');
        $asNull=static fn($v)=>trim((string)$v)===''?null:trim((string)$v);
        $date=static function($v) use($asNull){$v=$asNull($v);if($v===null)return null;if(ctype_digit($v)&&(int)$v>20000&&(int)$v<100000)return (new \DateTimeImmutable('1899-12-30'))->modify('+'.$v.' days')->format('Y-m-d');foreach(['!Y-m-d','!d/m/Y'] as $format){$d=\DateTimeImmutable::createFromFormat($format,$v);if($d&&$d->format($format==='!Y-m-d'?'Y-m-d':'d/m/Y')===$v)return $d->format('Y-m-d');}throw new RuntimeException('Format tanggal tidak valid.');};
        $pdo->beginTransaction();
        try {
            foreach($rows as $index=>$r){
                $code=trim((string)($r[0]??''));$line=$index+2;
                if($code===''||isset($seen[$code])){$result['skipped']++;$result['errors'][]="Baris $line: ID kosong atau berulang dalam file.";continue;}$seen[$code]=true;
                $pdo->exec('SAVEPOINT inventory_row');
                try {
                    $find->execute([$code]);$existing=$find->fetch();
                    if($existing&&$existing['type']!==($type==='pc'?'PC':'Perangkat'))throw new RuntimeException('ID sudah dipakai jenis inventaris lain.');
                    if($type==='pc'){
                        $location=$asNull($r[2]??'');$location=match(strtolower($location??'')){'ruang lab 1'=>'Lab 1','ruang lab 2'=>'Lab 2','ruang staff'=>'Ruang Staf',default=>$location};
                        $ip=$asNull($r[3]??'');if($ip!==null&&filter_var($ip,FILTER_VALIDATE_IP)===false)throw new RuntimeException('IP tidak valid.');
                        if($ip!==null){$ipOwner->execute([$ip,(int)($existing['id']??0)]);if($ipOwner->fetchColumn())throw new RuntimeException('IP sudah digunakan PC lain.');}
                        $ram=$asNull($r[5]??'');if($ram!==null&&(!ctype_digit($ram)||(int)$ram<1||(int)$ram>65535))throw new RuntimeException('RAM tidak valid.');
                        $name=$asNull($r[1]??'')??$code;$status=$asNull($r[9]??'')??'Belum diperiksa';$condition=$asNull($r[17]??'')??'Belum diperiksa';
                        $pc=[$name,$ip,$asNull($r[7]??''),$ram===null?null:(int)$ram,$asNull($r[4]??''),$asNull($r[6]??''),$asNull($r[8]??''),$asNull($r[15]??''),$asNull($r[10]??''),$asNull($r[11]??''),$date($r[12]??''),$asNull($r[13]??''),$date($r[14]??'')];
                        $asset=[null,null,$name,null,null,1,$status,$condition,null,null,$asNull($r[16]??'')];
                    }else{
                        $location=$asNull($r[6]??'');$location=match(strtolower($location??'')){'ruang lab 1'=>'Lab 1','ruang lab 2'=>'Lab 2','ruang staff'=>'Ruang Staf',default=>$location};
                        $categoryName=$asNull($r[1]??'');$name=$asNull($r[2]??'')??$code;$quantity=$asNull($r[5]??'')??'1';
                        if(!ctype_digit($quantity)||(int)$quantity<1)throw new RuntimeException('Jumlah unit tidak valid.');
                        $asset=[null,null,$name,$asNull($r[3]??''),$asNull($r[4]??''),(int)$quantity,$asNull($r[7]??'')??'Belum diperiksa',$asNull($r[8]??'')??'Belum diperiksa',$date($r[9]??''),$asNull($r[11]??''),$asNull($r[10]??'')];
                        if($categoryName!==null){$category->execute([$categoryName]);$asset[0]=(int)$pdo->lastInsertId();}
                    }
                    if($location!==null){$lookup->execute([$location]);$asset[1]=(int)$pdo->lastInsertId();}
                    if($existing){$id=(int)$existing['id'];$update->execute([...$asset,$id]);if($type==='pc'){$has=$pdo->prepare('SELECT id FROM pc_details WHERE asset_id=?');$has->execute([$id]);if($has->fetchColumn())$updatePc->execute([...$pc,$id]);else $insertPc->execute([$id,...$pc]);}$result['updated']++;}
                    else{$insert->execute([$code,$type==='pc'?'PC':'Perangkat',...$asset]);$id=(int)$pdo->lastInsertId();if($type==='pc')$insertPc->execute([$id,...$pc]);$result['created']++;}
                }catch(\Throwable $e){$pdo->exec('ROLLBACK TO SAVEPOINT inventory_row');$result['skipped']++;$result['errors'][]="Baris $line ($code): ".($e instanceof \PDOException?'Konflik data unik atau panjang kolom tidak valid.':$e->getMessage());}
            }
            if($dryRun)$pdo->rollBack();else $pdo->commit();
        }catch(\Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
        return $result;
    }
}
