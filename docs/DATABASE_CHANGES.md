# Perubahan Database SIMIT

## 17 Desember 2026 — Data historis tugas logbook

Tidak ada perubahan schema atau migration untuk impor ini. Database lokal menerima 161 baris `tasks` (Rifki 103/Hawari 58), 161 `audit_logs`, dan 161 `task_status_history`. Tidak ada perubahan akun atau data inventaris. Status Selesai mengikuti instruksi impor historis; `verified_by` dan `completed_at` tetap NULL agar tidak merekayasa ACC atau waktu selesai. Backup tabel terkait, metode deduplikasi, rincian tanggal, dan hasil validasi tercatat di [import-tugas-logbook.md](import-tugas-logbook.md). Apply ulang tidak menambah baris.

## 17 Desember 2026 — Peminjaman alat

Migration `database/migrations/mysql/005_loans.sql` menambah tabel `loans` dan `loan_items` tanpa mengubah atau menghapus tabel lama. `loans` menyimpan nomor unik, pengaju (`requester_id`), nama peminjam, akun penanggung jawab (`responsible_user_id`), tanggal mulai/akhir, status, metadata surat, peninjau, catatan, dan waktu pengembalian. Ketiga ID pengguna memakai foreign key ke `users.id`. `loan_items` menyimpan pasangan unik `loan_id`–`asset_id` dan jumlah positif dengan foreign key ke `loans.id` serta `assets.id`. Index status/periode, akun, dan alat mendukung pencarian.

Status: `Diajukan`, `Disetujui`, `Ditolak`, `Dikembalikan`. Pengajuan dan pinjaman disetujui mengurangi stok tersedia selama periode bertabrakan. Pinjaman terlambat yang belum ditandai kembali tetap menahan stok. Tidak ada seeder atau pemindahan data lama. Migration telah dijalankan dan relasi diuji di MySQL lokal; hosting belum diuji.

## Kondisi sebelum maintenance

- Driver runtime: PDO MySQL/MariaDB.
- Schema utama: `database/migrations/mysql/001_schema.sql` dan migration MySQL berikutnya.
- Tabel terkait PC: `assets` dan `pc_details`.
- Tabel lookup: `locations` dan `asset_categories`.
- Tabel lampiran: `attachments` dengan foreign key ke `tasks` dan `users`.
- Database hosting berisi data penting dan tidak boleh diganti dengan database lokal.

## Constraint PC yang terdeteksi

- `assets.code` memiliki `UNIQUE KEY uq_assets_code`.
- `pc_details.pc_name` memiliki `UNIQUE KEY uq_pc_details_name`.
- `pc_details.ip_address` nullable dan pada schema saat ini belum memiliki unique index.
- `pc_details.asset_id` unik dan foreign key ke `assets.id` dengan `ON DELETE CASCADE`.

## Migration maintenance

### `003_canonical_lookup_options.sql`

- Menambahkan `Lab 1`, `Lab 2`, `Ruang Staf` ke `locations` dengan `ON DUPLICATE KEY UPDATE`.
- Mengubah label `Ruang Staff` menjadi `Ruang Staf` hanya jika label kanonik belum ada; ID dan foreign key tetap dipertahankan.
- Menambahkan `Jaringan`, `Komputer`, `Perlengkapan`, `Multimedia`, dan `Kelistrikan` ke `asset_categories` secara idempoten.
- Tidak menghapus tabel, baris aset, pengguna, lampiran, atau tugas.
- Sudah diuji lokal: migration diterapkan sekali dan run kedua tidak mengubah schema/data lookup.

### `004_inventory_sheet_fields.sql`

- Menambah `assets.last_checked_at` dan `assets.pic` untuk kolom `Tanggal Cek` dan `PIC` pada sheet perangkat lain.
- Menambah `pc_details.additional_devices` untuk kolom `Perangkat Tambahan` pada sheet PC.
- Migration hanya menambah kolom nullable; tidak menghapus atau mengubah baris lama.
- Sudah diterapkan di database lokal pada 14 Desember 2026. Belum diterapkan ke hosting.

## Import CSV inventaris

`bin/import_inventory_csv.php` membaca ekspor CSV PC dan perangkat lain. Mode default hanya preview; database baru ditulis jika argumen `--apply` diberikan. Import memakai transaksi dan melakukan insert/update berdasarkan kode inventaris tanpa menghapus data.

Contoh preview:

```powershell
php bin/import_inventory_csv.php --pc="C:\path\Data PC.csv" --devices="C:\path\Perangkat Lain.csv"
```

Pada 14 Desember 2026, importer dijalankan dengan `--apply` pada database lokal `db_aplikasi`: 42 PC dan 67 perangkat tersimpan. Untuk 22 perangkat tanpa ID sumber, dibuat ID berurutan `INV-IMP-PL-001` sampai `INV-IMP-PL-022`; daftar ID dan nama tercetak pada preview importer. IP pertama `192.168.56.1` tetap milik `INV-LAB1-PC-011`; IP pada `INV-LAB2-PC-002` dikosongkan karena duplikat, dan `INV-LAB2-PC-011` dikosongkan karena `192.1668.1.34` tidak valid. Tiga nama PC yang ganda pada Lab 2 (`LAB-PC-10`, `LAB-PC-11`, `LAB-PC-12`) diberi akhiran kode inventaris di `pc_details.pc_name`; `assets.name` tetap menggunakan nama sumber. Data kosong lain tetap NULL jika schema memungkinkan. Untuk perangkat yang tidak memiliki status, digunakan `Belum diperiksa`; jumlah yang kosong diberi nilai 1 karena schema mewajibkan bilangan positif. Semua nilai ini dapat diperbaiki pada form.

Verifikasi lokal `php tests/inventory_import.php` menghasilkan PC=42, Perangkat=67, ID buatan=22. Impor tidak dilakukan ke database hosting. Jangan menjalankan importer pada hosting; file CSV lokal tidak disalin ke server.

Migration baru hanya boleh menambah/mengubah struktur secara aman dan idempoten. Tidak boleh menggunakan `migrate:fresh`, `migrate:refresh`, `db:wipe`, `TRUNCATE`, atau seeder otomatis di hosting.

Jika unique index IP akan ditambahkan, audit duplikasi non-NULL terlebih dahulu. Data duplikat harus diselesaikan secara bisnis sebelum index dijalankan. Tidak ada migration destruktif yang dijalankan pada maintenance ini tanpa verifikasi.

Query audit yang wajib dijalankan sebelum menambah unique index IP:

```sql
SELECT ip_address, COUNT(*) AS total
FROM pc_details
WHERE ip_address IS NOT NULL AND TRIM(ip_address) <> ''
GROUP BY ip_address
HAVING COUNT(*) > 1;
```

Jika query menghasilkan baris, jangan jalankan migration unique index sebelum pemilik data menentukan IP yang benar.

## Kompatibilitas

Migration lokal harus diuji pada MySQL/MariaDB lokal dan diimpor ke hosting hanya setelah backup. Data lama dipertahankan; migration tidak boleh mengosongkan tabel.

## Fitur pengurutan daftar

Perubahan pengurutan pada menu inventaris, software, tugas, ACC, akun, audit, notifikasi, dan chat hanya mengubah `ORDER BY` pada query baca. Fitur ini tidak membuat tabel atau kolom, tidak menjalankan migration, dan tidak mengubah data yang telah diimpor. Pilihan kolom SQL berasal dari daftar tetap pada `public/index.php` melalui `src/Core/Sort.php`.

## Impor/ekspor Excel (15 Desember 2026)

Tidak ada migration baru. File XLSX/CSV mengikuti kolom sheet PC dan Perangkat Lain. `assets.code` menjadi kunci pencocokan; ID yang sudah ada hanya boleh memperbarui jenis aset yang sama. Detail PC disimpan di `pc_details`; lokasi/kategori dibuat di tabel lookup bila belum ada. Impor memeriksa ID berulang dalam file, jumlah, RAM, tanggal, format dan kepemilikan IP, serta constraint MySQL. Baris gagal di-rollback melalui savepoint lalu dilaporkan; baris lain yang valid tetap disimpan. Kolom kosong pada baris pembaruan dapat mengganti data lama dengan NULL/default, jadi tinjau file sebelum impor. Ekspor dan template tidak mengubah database.

Data lokal yang berisi 42 PC dan 67 baris perangkat bukan bagian dari repository Git dan tidak otomatis masuk database hosting. Dashboard lokal menghitung 67 baris perangkat dan 579 unit (`SUM(quantity)`).
