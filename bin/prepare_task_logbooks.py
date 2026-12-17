"""Read local XLSX logbooks without installing packages; never writes to the database."""
import argparse
import datetime as dt
import hashlib
import json
import posixpath
import random
import re
import zipfile
from decimal import Decimal
from pathlib import Path
from xml.etree import ElementTree as ET

NS = {'s': 'http://schemas.openxmlformats.org/spreadsheetml/2006/main'}


def read_book(path, owner):
    records, ignored = [], []
    with zipfile.ZipFile(path) as z:
        strings = []
        if 'xl/sharedStrings.xml' in z.namelist():
            strings = [''.join(t.text or '' for t in n.findall('.//s:t', NS)) for n in ET.fromstring(z.read('xl/sharedStrings.xml'))]
        workbook = ET.fromstring(z.read('xl/workbook.xml'))
        properties = workbook.find('s:workbookPr', NS)
        epoch = dt.date(1904, 1, 1) if properties is not None and properties.get('date1904') in ('1', 'true') else dt.date(1899, 12, 30)
        relations = {n.get('Id'): posixpath.normpath('xl/' + n.get('Target')) if not n.get('Target').startswith('/') else n.get('Target')[1:] for n in ET.fromstring(z.read('xl/_rels/workbook.xml.rels'))}
        for sheet in workbook.find('s:sheets', NS):
            sheet_name = sheet.get('name')
            root = ET.fromstring(z.read(relations[sheet.get('{http://schemas.openxmlformats.org/officeDocument/2006/relationships}id')]))
            header_found = False
            for row in root.findall('.//s:sheetData/s:row', NS):
                cells = {}
                for cell in row:
                    ref = re.sub(r'\d+', '', cell.get('r'))
                    value = cell.find('s:v', NS)
                    value = value.text if value is not None else ''
                    if cell.get('t') == 's': value = strings[int(value)]
                    elif cell.get('t') == 'inlineStr': value = ''.join(t.text or '' for t in cell.findall('.//s:t', NS))
                    cells[ref] = (value or '').strip()
                if cells.get('F') == 'Nama Tugas' and cells.get('B') == 'Tanggal':
                    header_found = True
                    continue
                if not header_found: continue
                key = f"{owner}:{sheet_name}:{row.get('r')}"
                if not cells.get('F'):
                    if any(cells.values()): ignored.append({'key': key, 'reason': 'Tidak memiliki nama aktivitas', 'cells': cells})
                    continue
                raw_date = cells.get('B', '')
                if re.fullmatch(r'\d+(\.0+)?', raw_date):
                    date = epoch + dt.timedelta(days=int(Decimal(raw_date)))
                else:
                    # Workbook text dates use m/d/Y, demonstrated by 10/13/2026 etc.
                    date = dt.datetime.strptime(raw_date, '%m/%d/%Y').date()
                duration = re.fullmatch(r'\s*(\d+(?:[.,]\d+)?)\s*(jam|menit)\s*', cells.get('H', ''), re.I)
                if not duration: raise ValueError(f'Estimasi tidak dikenali: {key}: {cells.get("H")}')
                minutes = Decimal(duration[1].replace(',', '.')) * (60 if duration[2].lower() == 'jam' else 1)
                if minutes <= 0 or minutes != minutes.to_integral_value(): raise ValueError(f'Estimasi tidak bulat: {key}')
                if not cells.get('D') or not cells.get('G'): raise ValueError(f'Unit/deskripsi kosong: {key}')
                records.append({'key': key, 'owner': owner, 'source_file': Path(path).name, 'sheet': sheet_name, 'row': int(row.get('r')), 'source_number': cells.get('A'), 'date_raw': raw_date, 'due_at': date.isoformat(), 'title': cells['F'], 'description': cells['G'], 'category': cells['D'], 'source_category': cells.get('E'), 'frequency': cells.get('C'), 'source_pic': cells.get('I'), 'notes': cells.get('J', ''), 'estimate_raw': cells.get('H'), 'estimate_minutes': int(minutes)})
            if not header_found: raise ValueError(f'Header tidak ditemukan: {Path(path).name}/{sheet_name}')
    return records, ignored


def main():
    p = argparse.ArgumentParser()
    p.add_argument('--rifki', required=True)
    p.add_argument('--hawari', required=True)
    p.add_argument('--output', required=True)
    p.add_argument('--enrichment')
    p.add_argument('--seed', type=int, default=20261217)
    args = p.parse_args()
    out = Path(args.output)
    out.mkdir(parents=True, exist_ok=True)
    groups, ignored, files = {}, [], {}
    for owner in ('rifki', 'hawari'):
        path = getattr(args, owner)
        groups[owner], skipped = read_book(path, owner)
        ignored += skipped
        files[owner] = {'name': Path(path).name, 'sha256': hashlib.sha256(Path(path).read_bytes()).hexdigest()}
    rows = groups['rifki'] + groups['hawari']
    summary = {owner: {'count': len(items), 'minutes': sum(r['estimate_minutes'] for r in items), 'min_date': min(r['due_at'] for r in items), 'max_date': max(r['due_at'] for r in items)} for owner, items in groups.items()}
    (out/'source.json').write_text(json.dumps({'files': files, 'rows': rows, 'ignored': ignored, 'summary': summary}, ensure_ascii=False, indent=2), encoding='utf-8')
    print(json.dumps({'summary': summary, 'ignored': ignored}, ensure_ascii=True, indent=2))
    if not args.enrichment: return
    enrichments = json.loads(Path(args.enrichment).read_text(encoding='utf-8'))
    if set(enrichments) != {r['key'] for r in rows}: raise ValueError('Enrichment harus tepat satu untuk setiap aktivitas.')
    fingerprints = set()
    for r in rows:
        enrichment = enrichments[r['key']]
        if enrichment['priority'] not in ('Tinggi', 'Sedang', 'Rendah') or not enrichment['instructions'].strip() or not enrichment['result'].strip(): raise ValueError(f'Enrichment tidak valid: {r["key"]}')
        # Do not use repeated source No or physical row as a duplicate key.
        values = [r[k] for k in ('owner', 'due_at', 'title', 'description', 'category', 'estimate_minutes', 'notes')]
        fingerprint = hashlib.sha256(json.dumps(values, ensure_ascii=False, separators=(',', ':')).encode()).hexdigest()
        if fingerprint in fingerprints: raise ValueError(f'Aktivitas identik perlu diperiksa: {r["key"]}')
        fingerprints.add(fingerprint)
        r.update(enrichment)
        r['fingerprint'] = fingerprint
        r['status'] = 'Selesai'
    rng = random.Random(args.seed)
    for items in groups.values(): rng.shuffle(items)
    owners = list(groups)
    rng.shuffle(owners)
    ordered = []
    while any(groups.values()):
        for owner in owners:
            if groups[owner]: ordered.append(groups[owner].pop())
    manifest = {'version': 1, 'seed': args.seed, 'files': files, 'summary': summary, 'ignored': ignored, 'tasks': ordered}
    (out/'manifest.json').write_text(json.dumps(manifest, ensure_ascii=False, indent=2), encoding='utf-8')
    review = ['# Pratinjau tugas dari logbook', '', 'Urutan berikut adalah urutan penomoran saat impor. Tenggat mengikuti tanggal asli workbook.', '']
    for i, r in enumerate(ordered, 1):
        review += [f'## {i}. {r["owner"].title()} — {r["title"]}', f'Sumber: {r["key"]}; tanggal: {r["due_at"]}; estimasi: {r["estimate_minutes"]} menit; prioritas: {r["priority"]}; kategori: {r["category"]}.', '', r['description'], '', '**Instruksi:** '+r['instructions'], '', '**Hasil:** '+r['result'], '']
    (out/'preview.md').write_text('\n'.join(review), encoding='utf-8')
    print(f'Manifest: {len(ordered)} tugas; tidak ada fingerprint duplikat. Preview tersimpan di {out/"preview.md"}')


if __name__ == '__main__': main()
