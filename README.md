# Sistem Absensi Ekstrakurikuler

Aplikasi sekolah berbasis **PHP native**, MySQL/MariaDB, HTML, CSS, dan JavaScript. Tidak memakai Laravel, CodeIgniter, Bootstrap, atau framework lain.

## Struktur folder

- `index.php`: pintu masuk dan pengarah pengguna berdasarkan sesi login.
- `auth/`: masuk, keluar, dan aktivasi kata sandi siswa.
- `config/database.php`: koneksi PDO ke database.
- `config/auth.php`: pemeriksaan ulang status dan role sesi pada halaman terproteksi.
- `config/mail.php`: pengiriman email tautan aktivasi siswa.
- `database.sql`: pembuatan database, tabel, relasi, dan role awal.
- `config/migrations/`: perubahan skema untuk database versi lama.
- `admin/`: halaman pengelolaan admin dan pembina.
- `admin/pages/`: tampilan modul, dashboard, rekap, dan role.
- `index/`: portal siswa/pengguna.
- `asset/`: CSS, JavaScript, dan ikon lokal.

## Cara menjalankan di Laragon

1. Salin folder proyek ke `C:\laragon\www\sistem absensi extra`.
2. Jalankan Apache dan MySQL melalui Laragon.
3. Buka phpMyAdmin, impor file `database.sql`.
4. Isi data jurusan di tabel `jurusan` (contoh: `RPL`, `TKJ`, atau jurusan di sekolah).
5. Buat hash kata sandi admin dari terminal Laragon:

   ```php
   php -r "echo password_hash('GantiIni123!', PASSWORD_DEFAULT), PHP_EOL;"
   ```

   Salin hasil hash, lalu jalankan SQL berikut di phpMyAdmin. Ganti `PASTE_HASH_DI_SINI` dengan hasil tadi dan ganti kata sandi contoh dengan milik sendiri:

   ```sql
   INSERT INTO pengguna (nama_pengguna, nisn, email, password_hash, id_role, aktif)
   VALUES ('Administrator', 'ADMIN001', NULL, 'PASTE_HASH_DI_SINI',
           (SELECT id_role FROM role WHERE nama_role = 'admin'), 1);
   ```
6. Jika kredensial MySQL Laragon berbeda, atur `DB_HOST`, `DB_NAME`, `DB_USER`, dan `DB_PASS`, atau ubah nilai bawaan di `config/database.php`.
7. Untuk database yang sudah terpasang, jalankan `config/migrations/003_student_email_activation.sql` satu kali. Instalasi baru sudah mendapat tabel ini dari `database.sql`.
8. Atur `APP_BASE_URL` ke alamat dasar aplikasi, misalnya `http://localhost/sistem%20absensi%20extra`, dan `MAIL_FROM` ke alamat pengirim yang valid. Aktifkan dan konfigurasi transport email yang dipakai oleh `mail()` PHP; pada Laragon/Windows, atur bagian `[mail function]` di `php.ini` atau gunakan relay SMTP lokal yang tersedia.
9. Buka `http://localhost/sistem%20absensi%20extra/`.
10. Untuk mengisi data latihan, impor `database_demo.sql` setelah `database.sql`. Data di file demo bersifat fiktif dan impor ulang tidak menggandakan sebagian besar data.

   Akun demo:

   - Admin: identitas `ADMIN001`, kata sandi `Demo12345`.
   - Pembina: identitas `GURU001`, `GURU002`, atau `GURU003`, kata sandi `Demo12345`.
   - Siswa: NISN `1000000001` sampai `1000000008`; gunakan email contoh yang ada pada tabel `pengguna` untuk mengatur kata sandi melalui halaman aktivasi.

## Urutan penggunaan

Admin menambahkan akun, data siswa, pembina, ekstrakurikuler, dan jadwal. Admin kemudian mendaftarkan anggota. Pembina membuat sesi pertemuan, mengisi status hadir/izin/sakit/alpa, lalu melihat rekap. Siswa masuk untuk melihat katalog, profil, jadwal, dan riwayat absensi.

## Catatan

- Jalankan `database.sql` hanya saat memasang database baru. Untuk database lama, buat cadangan dahulu dan jalankan migrasi yang sesuai satu kali.
- Akun siswa meminta tautan aktivasi menggunakan NISN dan email yang didaftarkan admin. Tautan dikirim ke alamat tersimpan, berlaku 30 menit, dan hanya dapat dipakai sekali.
- Status aktif dan role sesi diperiksa ulang dari database pada setiap permintaan ke halaman portal/admin. Jika database tidak dapat dihubungi, halaman terproteksi ditolak sementara.
- Pastikan akun siswa dan pembina terhubung dengan profilnya agar akses dan rekap sesuai.
