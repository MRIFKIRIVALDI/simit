# Changelog SIMIT

## 2026-12-17 — Landing page dan demo mengikuti fitur terbaru

- Landing page menambahkan peminjaman alat pada kartu fitur, alur kerja, dan daftar kemampuan peran. Tombol demo langsung tersedia, angka ilustrasi diberi konteks data contoh, dan tautan kartu fitur membuka preview yang relevan.
- Demo user menambah menu `/demo/peminjaman` dengan contoh permohonan, periode, penanggung jawab, alat, status, dan surat ilustrasi. Dashboard demo menampilkan pinjaman aktif; angka inventaris/tugas dihitung dari fixture.
- Demo Tugas kini benar menampilkan `Demo::preview()['tasks']` serta penjelasan tugas bersama, ACC Admin, dan riwayat selesai. Fixture tetap fiktif dan terpisah dari 161 tugas logbook di MySQL lokal.
- File yang diubah: `src/Core/Demo.php`, `public/index.php`, `src/Views/demo/app.php`, `src/Views/layouts/demo.php`, `src/Views/landing/index.php`, `public/assets/css/landing.css`. File baru: `public/assets/css/demo-current.css`.
- Tidak ada migration atau perubahan data database. Uji HTTP lokal untuk `/`, `/demo`, dan seluruh menu demo lulus (200 tanpa warning); POST ke demo Peminjaman ditolak (405). Detail ada di [DEMO_AND_DATA_ISOLATION.md](DEMO_AND_DATA_ISOLATION.md).

## 2026-12-17 — Impor riwayat tugas dari dua logbook

- Membaca seluruh aktivitas logbook Rifki/Hawari dan memasukkan 161 tugas asli ke MySQL lokal: Rifki 103, Hawari 58; nomor TSK-001–TSK-161; status Selesai; total estimasi 63.540 menit. Tanggal asli dipertahankan, termasuk tanggal tidak berurutan dan dua aktivitas Rifki setelah tanggal impor.
- Menambah `bin/prepare_task_logbooks.py`, `bin/import_task_logbooks.php`, dan `tests/logbook_import.php`. Importir memakai pratinjau, identitas akun eksplisit, backup tabel terkait, transaksi, fingerprint audit, serta pemeriksaan impor ulang. Tidak menambah tabel/migration atau menimpa data lama. Pengulangan apply terbukti 0 baru/161 dilewati.
- `public/index.php`: default urutan tugas berdasarkan nomor naik. `src/Views/tasks/result_v2.php`: tampilkan instruksi, kategori, prioritas, estimasi, dan tenggat. `src/Views/crud/index.php`: label Dikerjakan oleh. `.gitignore`: lindungi data impor dan surat peminjaman dari commit.
- Tes seluruh nilai hasil impor, relasi, policy, serta render daftar/detail PHP lulus; browser visual dan hosting belum diuji. Rincian pemetaan, berkas privat, backup, dan hasil pengujian: [import-tugas-logbook.md](import-tugas-logbook.md).

## 2026-12-17 — Menu peminjaman inventaris

- Semua akun aktif dapat mengajukan alat yang tersedia dengan nama peminjam, periode, akun penanggung jawab, jumlah per alat, dan surat permohonan. Nomor `PJM-TAHUN-ID` dibuat otomatis. Admin menyetujui, menolak, atau menandai pengembalian.
- Pengguna biasa melihat pengajuan miliknya atau yang menjadi tanggung jawabnya; admin melihat semua. Surat privat hanya dapat diunduh oleh pihak tersebut. Notifikasi dikirim saat pengajuan dan perubahan status.
- Stok dicek berdasarkan pengajuan/peminjaman pada tanggal bertabrakan; pinjaman yang melewati batas dan belum kembali tetap menahan stok. Dashboard menampilkan alat yang sedang dipinjam beserta tanggalnya.
- Form menampilkan sisa stok untuk periode terpilih melalui `GET /peminjaman/ketersediaan`; pemeriksaan ulang di server tetap dilakukan saat simpan.
- File kode baru/berubah: `database/migrations/mysql/005_loans.sql`, `src/Routes/loans.php`, `src/Views/loans/{index,form,detail}.php`, `public/assets/css/loans.css`, `public/assets/js/loan-availability.js`, `tests/loans.php`, `src/Core/Upload.php`, `public/index.php`, `src/Views/layouts/app.php`, `src/Views/dashboard/index.php`, `bootstrap.php`.
- Versi sebelum/sesudah: proyek belum memiliki nomor versi formal; ini rilis fitur 17 Desember 2026. Migration menambah dua tabel tanpa mengubah data lama.
- Pengujian: migration berhasil pada MySQL lokal; `tests/smoke.php` lulus; `tests/loans.php` memverifikasi tabel, relasi, reservasi stok untuk tanggal bertabrakan, dan rollback; lint PHP serta pemeriksaan sintaks JavaScript berhasil. Alur browser dua akun, upload surat nyata, dan cPanel belum diuji.

## 2026-12-15 — Perbaikan tombol impor dan sinkronisasi notifikasi chat

- Form inventaris pada `src/Views/crud/index.php` kini menampilkan satu tombol `Impor data`. Tombol membuka pemilih file; sesudah XLSX/CSV dipilih, `public/assets/js/inventory-import.js` mengirim form secara otomatis. `public/assets/css/inventory-transfer.css` menyembunyikan input file bawaan dan menjaga susunan pada mobile. `src/Views/layouts/app.php` memuat skrip baru.
- Pada `public/index.php`, membuka halaman `/chat` menandai notifikasi chat milik akun login sebagai terbaca tanpa mengubah notifikasi tugas. Membuka percakapan menandai pesan dari lawan itu terbaca sebelum badge kontak dihitung; polling chat menandai notifikasi percakapan tersebut terbaca.
- Tidak ada perubahan struktur database. Pengujian lint PHP/JS dan tes aplikasi dicatat setelah perbaikan; perilaku klik dan notifikasi pada dua browser belum diuji manual.

## 2026-12-15 — Chat, Excel inventaris, dashboard, dan entry point hosting

- Chat: `public/index.php` menambah `GET /chat/poll` yang hanya membaca percakapan milik pengguna login dan peer aktif, serta balasan JSON pada `POST /chat/send`. `src/Views/chat/index.php` mengubah pembandingan ID pengirim menjadi numerik, sehingga pesan sendiri kanan dan lawan kiri. `public/assets/js/chat.js` mengirim tanpa reload dan mengambil pesan baru tiap 3 detik ketika tab aktif; teks pesan dimasukkan sebagai teks biasa, bukan HTML. CSS chat yang ada sudah memiliki gaya kanan/kiri.
- Inventaris: `src/Core/InventorySheet.php` membuat ekspor XLSX, template XLSX kosong, pembaca XLSX/CSV, dan impor berdasarkan kode aset. `public/index.php` menambah route `/pc|perangkat/export`, `/template`, dan POST `/import`; `src/Views/crud/index.php`, `public/assets/css/inventory-transfer.css`, dan `src/Views/layouts/app.php` menambah kontrol impor/ekspor. ID yang sama dengan jenis aset yang sama diperbarui; ID baru ditambahkan; ID kosong, ID berulang di file, IP bentrok, atau baris bermasalah dilewati. Setiap baris memakai savepoint dalam transaksi; data yang sudah ada tidak dihapus. Batas unggah 5 MB dan maksimum 5.000 baris.
- Dashboard: `public/index.php` kini menghitung jumlah baris perangkat dan jumlah unit secara terpisah; `src/Views/dashboard/index.php` menampilkan keduanya. Pada database lokal saat diuji: 67 baris perangkat dan jumlah kuantitas 579 unit. Angka 579 sebelumnya memang berasal dari `SUM(assets.quantity)`, bukan 579 jenis perangkat.
- Hosting: `index.php` root memuat `public/index.php`; `.htaccess` root meneruskan route dan aset ke `public/` serta menolak akses HTTP ke folder kode/data dan dokumen sensitif. Tetap pertahankan `.env` dan folder upload hosting saat deployment.
- Database: tidak ada migration baru; impor Excel hanya mengubah inventaris saat pengguna mengunggah file dan memilih impor. Data lokal tidak ikut dalam push GitHub.
- Pengujian yang dilakukan: lint PHP pada file aplikasi, tes smoke/workflow/communication/policy, dan `tests/inventory_spreadsheet.php` untuk ekspor serta baca ulang template dan data nyata. Simulasi impor ID lama dan ID baru dijalankan dengan rollback (`dryRun=true`) pada database lokal; tidak menyimpan perubahan uji. Excel menghasilkan 42 PC dan 67 perangkat; pembaca CSV sumber mengenali 42 PC dan 67 perangkat; dashboard 67 baris/579 unit. Tes impor via antarmuka web, chat dua browser, dan aturan `.htaccess` pada cPanel belum dilakukan.
- File baru: `index.php`, `src/Core/InventorySheet.php`, `public/assets/js/chat.js`, `public/assets/css/inventory-transfer.css`, `tests/inventory_spreadsheet.php`. File lain yang berubah: `.htaccess`, `public/index.php`, `src/Views/chat/index.php`, `src/Views/dashboard/index.php`, `src/Views/crud/index.php`, `src/Views/layouts/app.php` dan dokumen terkait.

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
