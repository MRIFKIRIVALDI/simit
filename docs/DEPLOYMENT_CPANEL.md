# Deployment SIMIT ke cPanel

## Tambahan rilis 15 Desember 2026

- Perbaikan susulan tombol impor juga memerlukan `public/assets/js/inventory-import.js`, versi terbaru `src/Views/crud/index.php`, `public/assets/css/inventory-transfer.css`, dan `src/Views/layouts/app.php`. Sinkronisasi notifikasi chat memerlukan versi terbaru `public/index.php`. Tidak ada migration tambahan.

- Upload `index.php` dan `.htaccess` di root project (`public_html` jika project langsung berada di sana). Root index memuat `public/index.php`; aturan rewrite root meneruskan `/assets/*` ke `public/assets/*` serta route aplikasi ke root index. Pastikan cPanel/LiteSpeed mengaktifkan `.htaccess` dan mod_rewrite; tes `/`, `/login`, `/chat`, dan file CSS/JS setelah upload. Jangan menjadikan folder `src`, `storage`, `database`, atau `docs` dapat diakses publik.
- Upload file baru `src/Core/InventorySheet.php`, `public/assets/js/chat.js`, `public/assets/css/inventory-transfer.css` serta file yang berubah: `public/index.php`, `src/Views/chat/index.php`, `src/Views/dashboard/index.php`, `src/Views/crud/index.php`, `src/Views/layouts/app.php`. Sertakan `index.php` dan `.htaccess` root yang baru/diubah. Perubahan lain dari rilis sebelumnya tetap mengikuti daftar di bawah.
- Di PHP Selector, pastikan ekstensi `pdo_mysql`, `mbstring`, `fileinfo`, `zip`, `dom`, dan `libxml` tersedia. XLSX butuh `zip` dan pembaca XML; batas upload server (`upload_max_filesize`, `post_max_size`) harus mengizinkan file sampai 5 MB.
- Tidak ada migration baru pada rilis ini. Backup database sebelum mencoba impor dari browser karena ID yang sama memperbarui data lama. Unduh ekspor saat ini terlebih dahulu sebagai arsip pemeriksaan. Jangan memindahkan database lokal ke hosting secara otomatis.
- Uji dua akun chat untuk arah gelembung dan pesan baru tanpa refresh; uji ekspor/template PC dan perangkat, lalu lakukan impor terbatas setelah backup. Tes ini belum dijalankan pada cPanel.

## Prinsip

Deployment dilakukan dari lokal ke cPanel tanpa mengganti database hosting. `.env` hosting, folder upload, avatar, session, dan log tidak boleh ditimpa.

## Backup sebelum update

1. cPanel → phpMyAdmin → pilih database SIMIT → **Export** → Quick → SQL → simpan file dengan tanggal.
2. File Manager → arsipkan/download folder `storage/uploads` dan `storage/avatars`.
3. Simpan salinan `.env` hosting secara privat; jangan commit atau mengirimkannya.
4. Catat versi/commit yang sedang aktif.

## File yang aman diunggah

Unggah hanya file yang berubah, misalnya:

- `public/index.php` untuk routing/handler;
- `src/Views/` dan `public/assets/` untuk UI;
- `src/Core/` atau `src/Policies/` untuk logic;
- migration SQL baru di `database/migrations/mysql/`;
- dokumentasi di `docs/`.

### Daftar konkret perubahan lokal 14 Desember 2026

- Routing dan query: `public/index.php`.
- Logika: `src/Core/LookupOptions.php`, `src/Core/Upload.php`, `src/Core/Sort.php`, `src/Policies/ModulePolicy.php`.
- Tampilan: `src/Views/crud/form.php`, `src/Views/crud/index.php`, `src/Views/crud/audit.php`, `src/Views/users/index.php`, `src/Views/tasks/approval.php`, `src/Views/notifications/index.php`, `src/Views/chat/index.php`, `src/Views/layouts/app.php`, `src/Views/components/sort.php`.
- Aset UI: `public/assets/js/app.js`, `public/assets/css/theme.css`, `public/assets/css/sort.css`.
- Migration baru: `database/migrations/mysql/003_canonical_lookup_options.sql` dan `004_inventory_sheet_fields.sql`.
- Dokumentasi: enam file di `docs/`; tes lokal `tests/policy.php` dan `tests/inventory_import.php` boleh disertakan untuk pemeliharaan.
- `bin/import_inventory_csv.php` hanya alat impor lokal, tidak diperlukan oleh aplikasi saat melayani pengguna. Jika ikut diunggah, `--apply` tetap menolak lingkungan selain `APP_ENV=local`.

## File yang tidak boleh ditimpa

- `/public_html/.env`;
- `storage/uploads/`;
- `storage/avatars/`;
- `storage/sessions/`;
- `storage/logs/`;
- database hosting.

Push ke GitHub **tidak memindahkan data MySQL lokal**. Impor 42 PC dan 67 perangkat yang dilakukan di komputer lokal belum otomatis ada di hosting. Jangan mengganti database hosting dengan dump lokal karena data hosting sudah penting. Bila data inventaris ini juga harus muncul di hosting, buat rencana impor terpisah: backup database hosting, bandingkan kode inventaris yang sudah ada, pilih hanya baris yang aman, lalu verifikasi jumlah dan detail setelah impor. Jangan menjalankan importer lokal langsung pada hosting; catat konflik kode dan relasi lebih dahulu.

## Menjalankan migration

Jika cPanel menyediakan Terminal:

```bash
cd /home/USERNAME/public_html
php bin/migrate.php
```

Jika tidak ada Terminal, buka migration baru di phpMyAdmin dan jalankan SQL setelah backup. Catat file yang sudah dijalankan: eksekusi manual SQL tidak otomatis mencatatnya di tabel `migrations`. Sebelum kelak menjalankan `php bin/migrate.php`, cocokkan riwayat ini agar perintah `ALTER TABLE` tidak dijalankan dua kali. Jangan mengimpor ulang schema awal pada database produksi.

### Migration pada maintenance ini

Migration baru yang perlu diperiksa dan dijalankan berurutan jika belum tercatat pada tabel `migrations`:

```text
database/migrations/mysql/003_canonical_lookup_options.sql
database/migrations/mysql/004_inventory_sheet_fields.sql
```

Migration 003 memastikan lookup; migration 004 menambah tiga kolom nullable untuk sheet inventaris. Jalankan setelah backup dan pastikan tidak ada error. Jangan menjalankan importer CSV lokal atau seeder di hosting tanpa rencana dan review data hosting.

Pengurutan daftar, ikon mata pada password, dan perubahan tampilan lain tidak membutuhkan migration tambahan. Setelah kode diunggah, uji urutan naik/turun pada PC, perangkat, software, tugas, ACC, akun, audit, notifikasi, dan kontak chat sesuai hak akses. Pastikan pencarian dan urutan dapat digunakan bersama.

## Setelah upload

1. Pastikan permission kode tetap 0644 dan folder 0755/0775 sesuai kebutuhan.
2. Uji login, CRUD PC, dropdown, upload lampiran, download lampiran, chat, laporan, dan logout.
3. Periksa `storage/logs/php-error.log` bila ada error.
4. Nonaktifkan debug produksi (`APP_DEBUG=false`).

## Rollback

- Jika hanya kode bermasalah, kembalikan file kode dari backup/commit sebelumnya dan pertahankan `.env` serta `storage`.
- Jika migration gagal, jangan menjalankan migration berikutnya. Simpan pesan error dan pulihkan schema hanya setelah rencana rollback ditinjau.
- Jika diperlukan pemulihan data, import SQL backup ke database yang sama hanya setelah memastikan backup dan target benar. Jangan mengosongkan database secara membabi buta.
