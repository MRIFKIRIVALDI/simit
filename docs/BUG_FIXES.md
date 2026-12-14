# Bug Fixes SIMIT

## Audit 14 Desember 2026

### Bug penambahan PC

- **Gejala:** semua kegagalan penyimpanan ditampilkan sebagai “kode, nama komputer, atau IP tidak duplikat”.
- **Temuan:** handler `public/index.php` menangkap seluruh `Throwable` dengan satu pesan umum. Field `pc_name` belum termasuk validasi wajib, sedangkan kolom database `pc_details.pc_name` adalah `NOT NULL`. Schema memiliki unique index untuk `assets.code` dan `pc_details.pc_name`, tetapi belum memiliki unique index untuk `pc_details.ip_address`.
- **Dampak:** error `NOT NULL`, foreign key, format angka, dan duplikasi tidak dapat dibedakan oleh pengguna.
- **Solusi:** validasi nama komputer, IP, dan RAM ditambahkan; nilai kosong dinormalisasi menjadi `NULL`; pemeriksaan duplikasi mengecualikan `asset_id` saat edit; error MySQL 1062 dipetakan ke pesan duplikasi dan error lain dicatat secara privat.
- **Status:** diterapkan dan lint/CRUD workflow lulus. Unique index IP belum ditambahkan karena data hosting harus diaudit terlebih dahulu.

### Password

- **Gejala:** input password belum memiliki kontrol tampil/sembunyi.
- **Temuan:** input password berada pada login, profil, dan pengelolaan akun.
- **Solusi:** `public/assets/js/app.js` membungkus seluruh `input[type=password]` dengan kontrol mata, mengubah type hanya pada klik, dan menyediakan label aksesibilitas.
- **Status:** diterapkan; verifikasi browser manual di hosting belum dilakukan.

### Dropdown

- **Temuan:** pilihan lokasi dan kategori saat ini berasal dari tabel lookup. Jika lookup belum tersedia, dropdown kosong.
- **Solusi:** `LookupOptions` menetapkan lokasi dan kategori kanonik; migration `003_canonical_lookup_options.sql` menambah nilai yang belum ada dan menormalkan ejaan `Ruang Staff` tanpa menghapus relasi.
- **Status:** migration lokal lulus dan idempoten; verifikasi tampilan browser belum dilakukan.

### Upload lampiran tugas

- **Temuan:** file disimpan di `storage/uploads`, tetapi kegagalan setelah `move_uploaded_file()` dapat meninggalkan file yatim. Direktori upload juga belum dipastikan dibuat pada dua jalur submit tugas.
- **Solusi:** `src/Core/Upload.php` membuat/mengecek `storage/uploads`, memvalidasi MIME dan gambar, menyimpan nama acak, dan membersihkan file yang baru dipindah ketika transaksi gagal.
- **Status:** lint dan route smoke lulus; upload manual belum dilakukan pada browser lokal/hosting.

### Label pelaksana tugas

- **Perubahan:** label form `PIC` diganti menjadi `Dikerjakan oleh` agar sesuai alur tugas.
- **Dampak data:** tidak ada; kolom database tetap menggunakan `assignee_id`.

### Import data inventaris dari CSV

- **Temuan:** sumber CSV memuat dua PC dengan IP `192.168.56.1`, satu IP berformat tidak valid (`INV-LAB2-PC-011` = `192.1668.1.34`), dan 22 baris perangkat tanpa ID inventaris.
- **Keputusan pengguna:** kosongkan IP kedua yang ganda dan buat ID sementara untuk 22 perangkat tanpa ID.
- **Solusi:** importer memberi ID `INV-IMP-PL-001`–`022`, mengosongkan dua IP bermasalah, dan menambahkan kode inventaris pada tiga nama PC ganda agar sesuai unique index.
- **Status:** impor lokal sukses; `tests/inventory_import.php` lulus. IP dan informasi yang belum lengkap dapat dilengkapi melalui form.

### Pengurutan daftar dan keamanan parameter URL

- **Kondisi awal:** beberapa daftar memakai urutan tetap; inventaris dan tugas menerima parameter sort terbatas tetapi belum menyediakan kontrol yang terlihat.
- **Perubahan:** kontrol urut yang sama ditampilkan pada semua daftar operasional yang relevan. Pilihan kolom dan arah diproses melalui `src/Core/Sort.php` dan daftar ekspresi tetap pada `public/index.php`.
- **Keamanan:** nilai `sort` yang tidak dikenal dan arah selain `ASC`/`DESC` dikembalikan ke nilai default. `tests/policy.php` menguji parameter kolom yang berisi percobaan injeksi dan pilihan urut yang sah.
- **Pengujian:** tes policy dan PHP lint lulus; tampilan dan seluruh kombinasi urutan belum diuji manual di browser.
