# Demo dan Isolasi Data SIMIT

Terakhir diperbarui: 17 Desember 2026.

## Tujuan

Mode demo memungkinkan pengunjung portfolio melihat bentuk aplikasi tanpa akun dan tanpa akses ke data kerja. Demo bukan role database dan tidak membuat baris pada tabel `users`.

## Cara masuk

Pengunjung dapat membuka demo dari tombol **Lihat Demo** di bawah tombol Masuk pada `/login`, dari landing page, atau langsung melalui `/demo`. Pengunjung dapat keluar dari demo menuju halaman login.

## Halaman yang tersedia

| URL | Isi |
| --- | --- |
| `/demo` | Dashboard User contoh |
| `/demo/pc` | Inventaris PC contoh |
| `/demo/perangkat` | Perangkat lain contoh |
| `/demo/software` | Software contoh |
| `/demo/tugas` | Tugas dan status contoh |
| `/demo/peminjaman` | Contoh pengajuan dan alur peminjaman alat |
| `/demo/chat` | Simulasi percakapan read-only |
| `/demo/laporan` | Ringkasan laporan contoh tanpa cetak/ekspor |
| `/demo/profil` | Profil fiktif read-only |

## Batas keamanan

- Routing `/demo*` diselesaikan sebelum `Database::connection()` dipanggil.
- Data berasal dari fixture statis `Simit\Core\Demo::preview()`.
- Demo tidak membuat session login dan tidak memakai role Admin/User produksi.
- Hanya request GET yang diterima. POST, PUT, PATCH, dan DELETE ditolak dengan HTTP 405.
- Tidak ada form simpan, tambah, edit, hapus, upload, pengiriman chat, notifikasi aktif, cetak, atau ekspor.
- Demo tidak membaca tabel akun, inventaris, software, tugas, pesan, notifikasi, audit, maupun lampiran.
- Contoh tugas selesai di demo adalah data fiktif; 161 tugas hasil impor logbook hanya berada di database lokal yang terautentikasi. Nomor, nama peminjam, dan surat pada demo juga ilustrasi, tanpa file surat yang bisa diunduh.
- Layout demo tidak memanggil penghitung chat/notifikasi produksi.

## File implementasi

- `src/Core/Demo.php`: fixture statis.
- `src/Views/layouts/demo.php`: shell aplikasi menyerupai role User.
- `src/Views/demo/app.php`: isi modul read-only.
- `public/assets/css/demo.css`: gaya login demo dan UI demo.
- `public/index.php`: whitelist rute dan pembatasan GET-only.
- `public/assets/css/demo-current.css`: tata letak tambahan untuk pinjaman dan alur tugas contoh.

## Pembaruan 17 Desember 2026

- Landing page memperkenalkan peminjaman alat, alur peninjauan admin, dan riwayat tugas. Tombol demo mengarah ke preview publik; kartu fitur terkait mengarah ke menu contoh.
- Navigasi demo kini mencakup Peminjaman. Dashboard demo menghitung statistik dari fixture, menampilkan pinjaman aktif, dan hanya menampilkan tugas terbuka di panel prioritas.
- `/demo/peminjaman` memperlihatkan contoh nomor, peminjam, penanggung jawab, alat dan jumlah, tanggal, status, serta nama surat ilustrasi. Alur pengajuan hingga pengembalian dijelaskan tanpa form simpan atau unduh.
- Memperbaiki bug tabel `/demo/tugas` yang sebelumnya membaca kunci data `tugas`, padahal fixture menyimpannya sebagai `tasks`.
- Uji HTTP lokal: landing page dan sembilan menu demo mengembalikan 200 tanpa warning/fatal PHP; POST ke `/demo/peminjaman` menghasilkan 405. Uji visual manual pada beberapa ukuran layar belum dilakukan.

## Aturan perubahan berikutnya

Jangan menghubungkan demo ke PDO, `Auth::user()`, tabel produksi, upload, atau API internal. Jika menambah modul demo, tambahkan fixture statis, whitelist GET, tampilan tanpa form mutasi, lalu perbarui `tests/security.php` dan dokumen ini.

## Verifikasi

```powershell
php tests/security.php
```

Selain test otomatis, pastikan `/login` menampilkan tombol demo setelah tombol Masuk, landing page tidak memiliki link `/demo`, semua menu demo memberikan HTTP 200, halaman demo tidak memiliki elemen `<form>`, dan POST ke `/demo/tugas` memberikan HTTP 405.
