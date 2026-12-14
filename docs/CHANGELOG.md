# Changelog SIMIT

## 2026-12-14 — Pengurutan daftar per menu

- Menambahkan kontrol `Urutkan berdasarkan` dan arah naik/turun pada daftar PC, perangkat lain, software, tugas, ACC Tugas, akun, audit, notifikasi, serta kontak chat.
- `src/Core/Sort.php` memilih ekspresi SQL hanya dari daftar yang ditetapkan server; input `sort` dan `direction` dari URL tidak ditempel langsung ke query. Pilihan tidak dikenal kembali ke urutan default.
- `src/Views/components/sort.php` dan `public/assets/css/sort.css` menyediakan kontrol yang sama pada desktop dan mobile. Pencarian inventaris tetap terbawa saat mengganti urutan; pilihan chat tetap membawa kontak yang sedang dibuka.
- `public/index.php` memproses dan meneruskan pilihan urutan ke tampilan. File tampilan daftar terkait menampilkan kontrol. Dashboard, profil tunggal, dan laporan cetak menggunakan susunan yang sudah ditentukan oleh fungsi masing-masing.
- Tidak ada perubahan struktur database atau data. Pengujian: lint 50 file PHP lulus; `tests/policy.php`, `tests/smoke.php`, `tests/workflow.php`, `tests/communication.php`, dan `tests/inventory_import.php` lulus. Pengujian visual browser belum dilakukan.
- File diubah: `public/index.php`, `src/Views/crud/index.php`, `src/Views/crud/audit.php`, `src/Views/users/index.php`, `src/Views/tasks/approval.php`, `src/Views/notifications/index.php`, `src/Views/chat/index.php`, `src/Views/layouts/app.php`, `tests/policy.php`. File baru: `src/Core/Sort.php`, `src/Views/components/sort.php`, `public/assets/css/sort.css`.
- Versi sebelum/sesudah: repository tidak memiliki nomor rilis aplikasi yang didefinisikan; perubahan ini dicatat berdasarkan tanggal, tanpa mengarang nomor versi.
- Mekanisme: `sort` dan `direction` dibaca dari URL, diperiksa terhadap daftar pilihan per menu, lalu menghasilkan `ORDER BY` dari ekspresi yang sudah ditetapkan dalam kode. Nilai tidak dikenal menggunakan urutan default. Pencarian `q` dan kontak chat `user` tetap dipertahankan pada form urut.
- Batas pengujian: query route yang membutuhkan login dan interaksi visual dropdown belum diuji secara manual di browser/cPanel.

## 2026-12-14 — Maintenance bug fix dimulai

### Audit

- Memverifikasi struktur repository dan mencatat bahwa aplikasi saat ini PHP native, bukan Laravel 11.
- Memeriksa konfigurasi PDO MySQL, migration, tabel `assets`/`pc_details`, dropdown, password input, dan upload lampiran tugas.

### Perubahan yang diterapkan

- Menambahkan toggle mata show/hide password secara otomatis untuk seluruh `input[type=password]` melalui `public/assets/js/app.js`, dengan style neumorphism pada `public/assets/css/theme.css`.
- Menambahkan validasi nama komputer, format IP, RAM, dan pemeriksaan duplikasi berdasarkan ID saat edit pada `public/index.php`.
- Mengubah pesan penyimpanan PC agar duplikasi MySQL (`1062`) dibedakan dari error umum; detail teknis dicatat ke error log tanpa dibocorkan ke pengguna.
- Menambahkan daftar lookup kanonik dan migration idempoten `003_canonical_lookup_options.sql`.
- Memindahkan penyimpanan lampiran tugas ke helper `src/Core/Upload.php`, memastikan direktori tersedia, memvalidasi MIME/gambar, dan menghapus file baru jika transaksi gagal.
- Menambahkan enam dokumen maintenance di folder `docs/`.
- Mengubah label field tugas dari `PIC` menjadi `Dikerjakan oleh`; struktur kolom `assignee_id` tetap.
- Menyesuaikan form PC dan perangkat lain dengan kolom pada CSV inventaris, menambah migration `004_inventory_sheet_fields.sql`, dan menambahkan importer transaksi `bin/import_inventory_csv.php` (preview sebagai default).
- Mengimpor 42 PC dan 67 perangkat ke database lokal; 22 ID perangkat dibuat berurutan. IP ganda dan IP tidak valid dikosongkan pada record terkait, tiga nama komputer ganda diberi pembeda kode inventaris.
- Form PC/perangkat tidak menampilkan tanda wajib; kode kosong saat membuat data akan dibuat otomatis, sedangkan status kosong menjadi `Belum diperiksa`. User dapat menghapus data PC dan perangkat selain mengeditnya (`src/Policies/ModulePolicy.php`, `src/Views/crud/index.php`).

### Pengujian

- PHP lint seluruh file `src`, `public`, `bin`, dan `tests`: lulus.
- `php bin/migrate.php`: lulus; migration 003 diterapkan sekali dan run berikutnya menyatakan up to date.
- `tests/smoke.php`: lulus.
- `tests/workflow.php`: lulus.
- `tests/communication.php`: lulus.
- `tests/policy.php`: lulus.
- `tests/security.php`: belum lulus karena database lokal masih memiliki akun non-admin; tidak dihapus agar data lokal tidak dimusnahkan.
- HTTP smoke server lokal untuk `/`, `/login`, `/demo`, dan asset JavaScript: HTTP 200.
- `php bin/import_inventory_csv.php` dengan `--apply`: sukses pada database lokal `db_aplikasi` setelah konflik dinormalisasi.
- `php tests/inventory_import.php`: lulus; PC=42, Perangkat=67, ID sementara=22.
- Lint PHP file yang diubah, smoke, workflow, communication, dan policy: lulus sesudah impor.
- Catatan sebelum push: `.env` lokal diabaikan oleh `.gitignore` dan tidak tercatat di `git ls-files`; ekspor MySQL dan isi database lokal tidak termasuk dalam push GitHub.
