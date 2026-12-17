# Dokumentasi Pemeliharaan SIMIT

Landing page dan demo telah diperbarui pada 17 Desember 2026 untuk menjelaskan peminjaman alat dan alur tugas terbaru. Pengunjung dapat membuka `/demo/peminjaman` tanpa akun menggunakan data ilustrasi. Batas akses demo dijelaskan pada [DEMO_AND_DATA_ISOLATION.md](DEMO_AND_DATA_ISOLATION.md).

Impor tugas 17 Desember 2026: [pengisian Tugas berdasarkan logbook Rifki dan Hawari](import-tugas-logbook.md) menjelaskan 161 tugas lokal, pemetaan kolom, tanggal asli, backup, dan cara impor ulang tanpa duplikasi.

Menu Peminjaman (17 Desember 2026): akun aktif dapat mengajukan alat berstatus baik dengan surat permohonan, periode, nama peminjam, dan akun penanggung jawab. Admin meninjau dan menandai pengembalian; dashboard menampilkan alat yang masih dipinjam. Rincian ada di `CHANGELOG.md`, `DATABASE_CHANGES.md`, `STORAGE_AND_UPLOAD.md`, dan `DEPLOYMENT_CPANEL.md`. Proyek ini PHP native dengan PDO MySQL, bukan Laravel.

Terakhir diperbarui: 17 Desember 2026.

## Gambaran umum

SIMIT (Sistem Informasi Manajemen Inventaris IT) adalah aplikasi web untuk inventaris PC, perangkat lain, software, tugas, persetujuan Admin, laporan, chat, notifikasi, dan profil pengguna.

## Kondisi teknis aktual

Audit lokal 14 Desember 2026 menemukan bahwa repository ini **bukan Laravel 11**. Tidak terdapat `artisan`, `composer.json`, `app/`, `routes/`, atau Eloquent. Aplikasi menggunakan:

- PHP native 8.2+;
- PDO MySQL/MariaDB;
- front controller dan routing pada `public/index.php`;
- template PHP pada `src/Views`;
- migration SQL berurutan pada `database/migrations/mysql`;
- cPanel sebagai target deployment.

Dokumentasi ini mengikuti arsitektur aktual agar tidak menyesatkan proses maintenance. Konversi ke Laravel merupakan proyek terpisah dan tidak dilakukan pada maintenance ini.

## Menjalankan lokal

1. Nyalakan MySQL/MariaDB pada XAMPP.
2. Pastikan `.env` lokal berisi koneksi database lokal.
3. Jalankan migration yang belum diterapkan:

   ```powershell
   php bin/migrate.php
   ```

4. Jalankan server:

   ```powershell
   php -S localhost:8000 -t public public/router.php
   ```

5. Buka `http://localhost:8000`.

## Pengurutan daftar

Di atas daftar PC, perangkat lain, software, tugas, ACC Tugas, akun, audit, notifikasi, dan kontak chat tersedia pilihan `Urutkan berdasarkan` beserta arah naik/turun. Kolom yang tersedia berbeda sesuai isi menu. Urutan tersimpan dalam parameter URL sehingga dapat dibagikan atau dibuka kembali. Nilai URL yang tidak dikenal dikembalikan ke pilihan bawaan.

## Chat dan Excel inventaris

Pada halaman chat, pesan sendiri berada di kanan dan pesan lawan di kiri. Pesan baru dicek otomatis setiap 3 detik ketika tab aktif; tombol Kirim mengirim tanpa memuat ulang halaman. Jika JavaScript tidak aktif, form tetap menggunakan alur submit biasa.

Pada halaman PC dan Perangkat Lain tersedia `Ekspor Excel`, `Unduh template kosong`, dan `Impor Excel / CSV`. Unduh template, isi kolom sesuai header, simpan sebagai `.xlsx` atau `.csv`, lalu unggah. Kode inventaris adalah kunci: kode baru membuat data baru, kode yang sudah ada memperbarui data dengan jenis yang sama. Baris bermasalah dilewati dan jumlah berhasil/gagal tampil setelah impor. Maksimum 5 MB dan 5.000 baris. Lakukan backup database sebelum impor besar.

## Import inventaris dari CSV

Preview sumber data tanpa mengubah database:

```powershell
php bin/import_inventory_csv.php --pc="C:\path\Data PC.csv" --devices="C:\path\Perangkat Lain.csv"
```

Pada 14 Desember 2026, sumber CSV sudah diimpor ke MySQL lokal menggunakan `--apply`: 42 PC dan 67 perangkat. Script menggunakan transaksi, membuat 22 kode perangkat sementara, serta mengosongkan IP kedua yang ganda dan IP yang tidak valid. Jalankan preview lebih dahulu jika mengimpor ulang; `--apply` dapat memperbarui baris berkode sama dan berpotensi menimpa edit manual setelah impor pertama. Script membatasi `--apply` pada `APP_ENV=local`.

Push GitHub hanya mengirim kode dan dokumentasi, bukan isi MySQL lokal. Data inventaris lokal belum otomatis tersedia di cPanel; lihat `DEPLOYMENT_CPANEL.md` sebelum memindahkan data.

## Struktur dokumentasi

- `CHANGELOG.md` — riwayat perubahan berdasarkan tanggal.
- `BUG_FIXES.md` — penyebab, solusi, dan status pengujian bug.
- `DATABASE_CHANGES.md` — perubahan schema dan migration yang aman.
- `STORAGE_AND_UPLOAD.md` — alur penyimpanan foto/lampiran.
- `DEPLOYMENT_CPANEL.md` — backup, upload, migration, rollback, dan cache.

Dokumen teknis lama tetap tersedia di `ARCHITECTURE.md`, `DEPLOYMENT_AND_MYSQL.md`, `SECURE_CODING_POLICY.md`, `SECURITY_AUDIT.md`, dan `TESTING_AND_OPERATIONS.md`.

## Aturan maintenance

- Kerjakan dan uji perubahan di lokal terlebih dahulu.
- Jangan menimpa `.env` hosting.
- Jangan menghapus `storage/uploads`, `storage/avatars`, atau database hosting.
- Perubahan schema hanya melalui migration baru yang idempoten dan dapat ditinjau.
- Backup database dan folder upload sebelum deployment.
- Jangan mengklaim pengujian berhasil sebelum perintahnya benar-benar dijalankan.

## Sebelum push GitHub

1. Tinjau `git status --short` dan `git diff`; seluruh perubahan yang belum di-commit harus dipilih secara sadar.
2. Pastikan `.env` tidak masuk Git. Pemeriksaan 14 Desember 2026: `git check-ignore -v .env` menunjukkan aturan `**/.env`; `git ls-files .env` tidak mengembalikan file.
3. Jangan tambahkan ekspor SQL, CSV yang berisi data inventaris asli, atau isi `storage/uploads`/`storage/avatars` ke repository publik.
4. Jalankan tes yang tercatat di `CHANGELOG.md` dan tinjau `DEPLOYMENT_CPANEL.md` sebelum mengunggah kode ke hosting.
