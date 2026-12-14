# Storage dan Upload SIMIT

## Foto profil

- Folder fisik: `storage/avatars/`.
- Metadata: kolom `users.avatar_stored_name` dan `users.avatar_mime_type`.
- Akses: route `/foto-profil/{id}` setelah policy profil memverifikasi pengguna yang berhak.
- Format: JPEG, PNG, WebP.
- Batas ukuran: 2 MB.
- Nama file: acak, bukan nama asli pengguna.
- Foto lama dihapus hanya setelah foto baru dan metadata berhasil disimpan.

## Lampiran tugas

- Folder fisik: `storage/uploads/`.
- Metadata: tabel `attachments`.
- Relasi: `attachments.task_id -> tasks.id`, `attachments.uploader_id -> users.id`.
- Format: JPG/JPEG, PNG, PDF.
- Batas ukuran: 10 MB.
- Nama file tersimpan: nama acak; nama asli hanya disimpan sebagai `original_name`.
- Akses: route `/lampiran/{id}` melalui `AttachmentPolicy`, bukan URL folder publik langsung.

## Konfigurasi lokal dan cPanel

Folder `storage/uploads`, `storage/avatars`, `storage/sessions`, dan `storage/logs` harus ada dan dapat ditulis proses PHP, tetapi tidak boleh menjadi document root publik. Pada cPanel, pertahankan folder upload lama dan jangan menimpa atau menghapusnya saat upload kode.

## Kegagalan upload

Upload harus dilakukan dalam alur transaksi. Jika file sudah dipindahkan tetapi insert metadata atau perubahan tugas gagal, file baru harus dihapus agar tidak meninggalkan file yatim. File lama tidak boleh dihapus saat proses baru belum berhasil.

## Implementasi maintenance 14 Desember 2026

`src/Core/Upload.php` sekarang menjadi helper upload lampiran tugas. Dua jalur pengumpulan tugas memakainya, sehingga validasi MIME, pembuatan folder, nama acak, dan cleanup error tidak lagi digandakan. Pengujian upload file nyata di browser belum dilakukan pada maintenance lokal ini.
