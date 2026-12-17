# Impor Tugas SIMIT dari Logbook Rifki dan Hawari

Tanggal pelaksanaan: 17 Desember 2026. Target: MySQL/MariaDB lokal `db_aplikasi`, host `127.0.0.1`, `APP_ENV=local`. Tidak ada deployment atau perubahan database hosting.

## Hasil pelaksanaan

| Sumber | Aktivitas valid | Akun lokal | Estimasi total | Rentang tenggat asli |
|---|---:|---|---:|---|
| Logbook_M_Rifki_Rivaldi_SIMIT_Lengkap.xlsx | 103 | M. RIFKI RIVALDI, ID 13 | 48.540 menit / 809 jam | 20 Agustus–20 Desember 2026 |
| Salinan Logbook Hawari.xlsx | 58 | Hawari, ID 43 | 15.000 menit / 250 jam | 10 Maret–16 Desember 2026 |
| **Total** | **161** | | **63.540 menit / 1.059 jam** | |

Sebelum impor terdapat 0 tugas; sesudah impor terdapat 161 tugas berstatus `Selesai`, bernomor `TSK-001`–`TSK-161`. Tidak ada akun baru yang dibuat, data lama ditimpa, atau tabel baru ditambahkan. Pencatatan impor menghasilkan 161 audit dan 161 riwayat status. Jumlah notifikasi tetap 10 sebelum dan sesudah impor: aktivitas historis tidak memicu notifikasi tugas tersedia.

## Audit kondisi proyek

Proyek yang diperiksa adalah **PHP native**, bukan Laravel. Koneksi memakai `src/Core/Database.php` dan PDO; routing/penyimpanan tugas ada di `public/index.php`; struktur `tasks` dan foreign key diperiksa pada migration MySQL serta database aktif. Tidak ada Eloquent, artisan, atau seeder Laravel yang digunakan.

File relevan yang ditinjau: `bootstrap.php`, `src/Core/Database.php`, `src/Core/Sort.php`, `src/Policies/TaskPolicy.php`, `src/Views/crud/index.php`, `src/Views/tasks/result_v2.php`, `database/migrations/mysql/001_schema.sql`, `002_notify_new_task.sql`, dan pola impor lokal `bin/import_inventory_csv.php`.

## Pemetaan kolom

| SIMIT | Pengolahan |
|---|---|
| number | Nomor `TSK-` berikutnya dari nomor yang sudah ada; tidak menggunakan No sumber yang berulang. |
| title | Nama Tugas, hanya spasi di tepi dibuang; tidak mengganti judul asli. |
| description | Deskripsi Singkat asli dengan pemangkasan spasi tepi. |
| instructions | Instruksi berbahasa Indonesia disusun berdasarkan aktivitas; langkah tetap berada dalam lingkup sumber. |
| category | Unit Terkait: GTTC, IT Division, atau Nextsolution; bukan kolom Kategori Tugas. |
| priority | Tinggi untuk penanganan gangguan, dukungan langsung kegiatan, serta akses/autentikasi; Sedang untuk pekerjaan rutin dan pengembangan; Rendah untuk pembelajaran dan dukungan administratif ringan. Hasil: Tinggi 35, Sedang 111, Rendah 15. |
| estimate_minutes | Nilai jam dikali 60; parser juga mendukung menit serta desimal koma/titik. Data kedua sumber menggunakan estimasi jam. |
| assignee_id | Akun pemilik workbook: Rifki ID 13, Hawari ID 43. ID dan kecocokan nama diperiksa sebelum impor. |
| status | `Selesai`, sesuai permintaan untuk riwayat pekerjaan. |
| due_at | Tanggal aktivitas asli, konversi serial Excel memakai epoch workbook; tanggal teks menggunakan format bulan/hari/tahun. Tidak memakai tanggal impor sebagai pengganti. |
| result | Narasi pekerjaan telah dilaksanakan, tanpa mengklaim jumlah, kelulusan pengujian, atau perbaikan tertentu yang tidak disebut sumber. |

`created_by`, `verified_by`, `taken_at`, dan `completed_at` tetap NULL karena sumber tidak membuktikan siapa pemberi/penyetuju tugas atau waktu mulai/selesai yang tepat. `created_at` dan `updated_at` adalah waktu pemasukan data, bukan tanggal aktivitas. Status Selesai merupakan impor riwayat atas instruksi pemilik proyek, bukan bukti ACC admin baru. Riwayat status menjelaskan asal tersebut.

Instruksi dan hasil disusun per jenis aktivitas dengan konteks masing-masing, termasuk software, lokasi, jenis sertifikasi, dan pekerjaan pengembangan yang benar. Untuk aktivitas rutin berulang, cakupan yang sama dipertahankan dan tanggal aktivitas dibedakan; tidak menambahkan hasil fiktif sekadar agar narasi berbeda. Seluruh 161 instruksi dan 161 hasil memiliki teks berbeda. Kolom Catatan sumber dibaca; pada data ini seluruhnya kosong.

## Temuan sumber yang dipertahankan

- Kedua workbook memiliki satu sheet `Sheet1`, header pada baris 7. Rifki: baris 8–110. Hawari: baris 8–66, kecuali baris 43 yang hanya berisi nama Hawari tanpa aktivitas. Baris tersebut dicatat sebagai dilewati, bukan diubah menjadi tugas.
- No sumber Hawari berulang, terutama nomor 46. Aktivitas pada tanggal/isi berbeda tetap dimasukkan seluruhnya.
- PIC Default logbook Rifki adalah Pak Andi. Sesuai permintaan, pemilik pelaksanaan tetap Rifki; nama PIC sumber hanya disimpan dalam metadata pratinjau privat.
- Tanggal numerik Hawari baris 10–15 secara nyata tersimpan sebagai 10 Maret, 10 Mei, 10 Juni, 10 Juli, 10 Agustus, dan 10 September 2026. Baris 17 adalah 10 Desember 2026. Nilai ini tidak diganti menjadi tanggal Oktober berdasarkan dugaan urutan.
- Tanggal teks seperti `10/13/2026` menunjukkan format bulan/hari/tahun. Serial Excel diproses sebagai tanggal nyata, bukan ditafsir ulang dari urutan baris.
- Rifki baris 109 dan 110 bertanggal 18 dan 20 Desember 2026, sesudah tanggal impor 17 Desember. Tetap dimasukkan dengan tanggal tersebut dan status Selesai sesuai aturan eksplisit pengguna. Pemilik data dapat meninjau kembali apabila tanggal/status sumber perlu dikoreksi.

## Urutan dan pencegahan duplikasi

Data masing-masing pemilik diacak memakai seed `20261217`, lalu diselang-seling mulai Hawari. Tugas 1–116 bergantian Hawari/Rifki; 45 tugas Rifki sisanya menjadi nomor 117–161. Urutan dapat direproduksi dengan seed dan sumber yang sama. Default daftar Tugas diubah menjadi Nomor naik agar pola ini langsung terlihat; pengguna tetap dapat memilih pengurutan lainnya.

Fingerprint SHA-256 dibuat dari pemilik, tanggal, judul, deskripsi, unit, estimasi menit, dan catatan. No sumber dan posisi baris tidak digunakan sebagai identitas duplikasi. Fingerprint dicatat di `audit_logs` dengan action `import_logbook` dan entity `tasks`; referensi file/sheet/baris disimpan dalam `task_status_history`.

Saat dijalankan ulang, importir melewati fingerprint yang sudah tercatat. Data lama tidak diperbarui, termasuk jika sudah diedit manual. Aktivitas dengan isi dan pemilik yang sudah ada juga dilewati. Jika riwayat impor menunjuk tugas yang hilang atau pemilik yang berubah, proses dihentikan untuk pemeriksaan. Penggantian isi sumber menghasilkan fingerprint berbeda, sehingga selalu tinjau ulang pratinjau sebelum mengimpor sumber yang direvisi.

Importir menggunakan prepared statements, transaksi InnoDB, nomor unik, dan advisory lock untuk mencegah dua proses importir berjalan bersamaan. Bentrok dengan penyimpanan tugas dari aplikasi akan membatalkan transaksi, bukan menimpa nomor lama.

## File yang dibuat atau diubah

- `bin/prepare_task_logbooks.py`: pembaca XLSX memakai ZIP/XML bawaan Python tanpa paket baru, konversi tanggal/estimasi, validasi setiap aktivitas, penggabungan narasi, dan pengacakan urutan.
- `bin/import_task_logbooks.php`: perintah CLI dengan mode pratinjau, pengecekan akun, backup, transaksi, audit, riwayat status, dan perlindungan dari impor ulang. `--apply` dibatasi ke lingkungan lokal dan memerlukan hash manifest yang sudah ditinjau.
- `tests/logbook_import.php`: verifikasi baca saja terhadap semua nilai hasil impor, relasi, nomor, policy, render daftar, dan render detail.
- `public/index.php`: default pengurutan menu Tugas menjadi nomor naik.
- `src/Views/tasks/result_v2.php`: menampilkan kategori, prioritas, estimasi, tenggat, dan instruksi yang sebelumnya belum muncul pada detail; hasil tugas selesai tetap hanya dibaca.
- `src/Views/crud/index.php`: label pelaksana tugas menjadi Dikerjakan oleh.
- `.gitignore`: mengecualikan data impor privat di `storage/imports/` dan surat peminjaman di `storage/loan-letters/` agar tidak ikut push.
- Dokumen terkait diperbarui pada README dokumentasi, CHANGELOG, DATABASE_CHANGES, dan DEPLOYMENT_CPANEL.

## Berkas privat dan backup

Folder `storage/imports/logbook/` berisi:

- `source.json`: isi aktivitas hasil pembacaan dan hash kedua workbook.
- `enrich.py` serta `enrichment.json`: narasi instruksi/hasil yang disusun dan ditinjau untuk baris sumber.
- `manifest.json`: 161 tugas final dalam urutan impor.
- `preview.md`: pratinjau seluruh tugas beserta instruksi dan hasilnya.

Berkas tersebut disimpan lokal dan dikecualikan dari Git karena berisi data operasional. Simpan salinan privat jika diperlukan untuk reproduksi; push kode ke GitHub tidak memindahkan data tugas ke hosting.

Backup sebelum perubahan tersimpan di `storage/backups/logbook-before-20261217-194905-5a430be3.json`. Ini snapshot tabel yang dapat terdampak (`tasks`, `audit_logs`, `notifications`, `task_status_history`), **bukan dump seluruh database**. Receipt di `storage/backups/logbook-receipt-logbook-before-20261217-194905-5a430be3.json` memuat ID/nomor tugas yang benar-benar ditambahkan.

Jika perlu pembatalan, tinjau receipt dan apakah tugas sudah dipakai/diedit. Jangan mengosongkan tabel. Tidak disediakan rollback otomatis yang menghapus tugas; pemulihan harus direncanakan berdasarkan ID impor dan data yang muncul setelahnya.

## Cara menjalankan ulang

1. Pastikan MySQL lokal aktif dan `.env` menunjuk database lokal. Verifikasi akun Rifki/Hawari masih sesuai; jangan menyalin ID lokal secara buta ke database lain.
2. Buat ulang manifest dengan sumber serta enrichment yang telah ditinjau:

```powershell
python bin/prepare_task_logbooks.py --rifki 'D:\tugas kuliah\semester 7\scp 2\Logbook_M_Rifki_Rivaldi_SIMIT_Lengkap.xlsx' --hawari 'C:\Users\Asus\Downloads\Salinan Logbook Hawari.xlsx' --output storage/imports/logbook --enrichment storage/imports/logbook/enrichment.json
```

3. Jalankan pratinjau tanpa mengubah database:

```powershell
php bin/import_task_logbooks.php --file=storage/imports/logbook/manifest.json --rifki-id=13 --hawari-id=43
```

4. Tinjau `preview.md`, jumlah baru/dilewati, dan hash. Untuk penerapan lokal, tambahkan `--apply --reviewed-sha256=HASH_DARI_PRATINJAU`. Jangan menambahkan `--apply` jika sumber berubah dan belum diperiksa.
5. Jalankan verifikasi:

```powershell
php tests/logbook_import.php
php tests/policy.php
```

Hash manifest yang diterapkan pada pekerjaan ini: `5655b2dae4e1bc8f5f285f2795145c6019687e5247a5a6584c4f08eddaf515b2`.

## Pengujian yang benar-benar dilakukan

- Seluruh 161 aktivitas valid dibaca; tanggal dan estimasi semua terisi; fingerprint sumber tidak duplikat.
- Mode pratinjau: 161 baru, 0 dilewati. Apply pertama: 161 commit. Apply ulang atas manifest yang sama: 0 baru, 161 dilewati, total database tetap 161.
- Semua field tugas dibandingkan dengan manifest setelah commit; 103 tugas menuju Rifki dan 58 menuju Hawari; jumlah menit tetap 48.540 dan 15.000.
- Verifikasi nomor berurutan, status seluruhnya Selesai, tidak ada identitas verifikator/waktu selesai rekaan.
- Render template daftar untuk kedua pemilik dan template detail untuk 161 tugas berhasil; instruksi, hasil, kategori, dan tenggat muncul. Policy mengizinkan pemilik/admin dan menolak pengguna lain.
- `php tests/policy.php` lulus. Lint PHP importer, routing, dan view lulus.
- Interaksi browser visual serta hosting cPanel belum diuji. Tidak ada klaim bahwa data telah masuk ke hosting.
