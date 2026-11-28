-- DATA DEMONSTRASI FIKTIF. Impor setelah database.sql.
-- Akun admin dan pembina memakai kata sandi: Demo12345
-- Akun siswa belum memiliki kata sandi; aktifkan lewat auth/register.php.
USE db_ekstrakurikuler_v2;
START TRANSACTION;

INSERT IGNORE INTO jurusan (nama_jurusan) VALUES
('Rekayasa Perangkat Lunak'), ('Teknik Komputer dan Jaringan'), ('Akuntansi'), ('Desain Komunikasi Visual');

-- Password hash untuk akun demo (password: Demo12345).
INSERT INTO pengguna (nama_pengguna, nisn, email, password_hash, id_role, aktif)
VALUES
('Administrator Demo', 'ADMIN001', 'admin.demo@sekolah.test', '$2y$10$dTRKLnj3gy0qtCJzuFbjI.qGXKO2ltxPPQpRdGntW.utHx4AWu7Mi', (SELECT id_role FROM role WHERE nama_role='admin'), 1),
('Budi Santoso', 'GURU001', 'budi.demo@sekolah.test', '$2y$10$dTRKLnj3gy0qtCJzuFbjI.qGXKO2ltxPPQpRdGntW.utHx4AWu7Mi', (SELECT id_role FROM role WHERE nama_role='pembina'), 1),
('Siti Rahmawati', 'GURU002', 'siti.demo@sekolah.test', '$2y$10$dTRKLnj3gy0qtCJzuFbjI.qGXKO2ltxPPQpRdGntW.utHx4AWu7Mi', (SELECT id_role FROM role WHERE nama_role='pembina'), 1),
('Agus Pratama', 'GURU003', 'agus.demo@sekolah.test', '$2y$10$dTRKLnj3gy0qtCJzuFbjI.qGXKO2ltxPPQpRdGntW.utHx4AWu7Mi', (SELECT id_role FROM role WHERE nama_role='pembina'), 1),
('Alya Putri', '1000000001', 'alya.demo@sekolah.test', NULL, (SELECT id_role FROM role WHERE nama_role='siswa'), 1),
('Rizky Ramadhan', '1000000002', 'rizky.demo@sekolah.test', NULL, (SELECT id_role FROM role WHERE nama_role='siswa'), 1),
('Nadia Safitri', '1000000003', 'nadia.demo@sekolah.test', NULL, (SELECT id_role FROM role WHERE nama_role='siswa'), 1),
('Fajar Hidayat', '1000000004', 'fajar.demo@sekolah.test', NULL, (SELECT id_role FROM role WHERE nama_role='siswa'), 1),
('Dewi Anggraini', '1000000005', 'dewi.demo@sekolah.test', NULL, (SELECT id_role FROM role WHERE nama_role='siswa'), 1),
('Andi Setiawan', '1000000006', 'andi.demo@sekolah.test', NULL, (SELECT id_role FROM role WHERE nama_role='siswa'), 1),
('Putri Maharani', '1000000007', 'putri.demo@sekolah.test', NULL, (SELECT id_role FROM role WHERE nama_role='siswa'), 1),
('Dimas Saputra', '1000000008', 'dimas.demo@sekolah.test', NULL, (SELECT id_role FROM role WHERE nama_role='siswa'), 1)
ON DUPLICATE KEY UPDATE nama_pengguna=VALUES(nama_pengguna), aktif=1;

INSERT INTO pembina (nip, nama_pembina, no_tlp, email, id_pengguna)
SELECT 'DEMO-001', 'Budi Santoso', '081200000101', 'budi.demo@sekolah.test', p.id_pengguna FROM pengguna p WHERE p.nisn='GURU001'
AND NOT EXISTS (SELECT 1 FROM pembina b WHERE b.id_pengguna=p.id_pengguna);
INSERT INTO pembina (nip, nama_pembina, no_tlp, email, id_pengguna)
SELECT 'DEMO-002', 'Siti Rahmawati', '081200000102', 'siti.demo@sekolah.test', p.id_pengguna FROM pengguna p WHERE p.nisn='GURU002'
AND NOT EXISTS (SELECT 1 FROM pembina b WHERE b.id_pengguna=p.id_pengguna);
INSERT INTO pembina (nip, nama_pembina, no_tlp, email, id_pengguna)
SELECT 'DEMO-003', 'Agus Pratama', '081200000103', 'agus.demo@sekolah.test', p.id_pengguna FROM pengguna p WHERE p.nisn='GURU003'
AND NOT EXISTS (SELECT 1 FROM pembina b WHERE b.id_pengguna=p.id_pengguna);

INSERT INTO siswa (nis, nama_siswa, kelas, jurusan, jenis_kelamin, no_tlp, status, id_pengguna)
SELECT d.nis, d.nama, d.kelas, d.jurusan, d.jk, d.telepon, 'Aktif', p.id_pengguna
FROM (
  SELECT 'S-001' nis,'Alya Putri' nama,'XI' kelas,'Rekayasa Perangkat Lunak' jurusan,'P' jk,'081300000001' telepon,'1000000001' nisn UNION ALL
  SELECT 'S-002','Rizky Ramadhan','XI','Teknik Komputer dan Jaringan','L','081300000002','1000000002' UNION ALL
  SELECT 'S-003','Nadia Safitri','X','Rekayasa Perangkat Lunak','P','081300000003','1000000003' UNION ALL
  SELECT 'S-004','Fajar Hidayat','X','Teknik Komputer dan Jaringan','L','081300000004','1000000004' UNION ALL
  SELECT 'S-005','Dewi Anggraini','XII','Akuntansi','P','081300000005','1000000005' UNION ALL
  SELECT 'S-006','Andi Setiawan','XI','Akuntansi','L','081300000006','1000000006' UNION ALL
  SELECT 'S-007','Putri Maharani','X','Desain Komunikasi Visual','P','081300000007','1000000007' UNION ALL
  SELECT 'S-008','Dimas Saputra','XII','Rekayasa Perangkat Lunak','L','081300000008','1000000008'
) d INNER JOIN pengguna p ON p.nisn=d.nisn
WHERE NOT EXISTS (SELECT 1 FROM siswa s WHERE s.nis=d.nis);

INSERT INTO ekstrakurikuler (nama_extra, deskripsi, id_pembina)
SELECT 'Pramuka','Latihan kepramukaan, kedisiplinan, dan kegiatan alam.',b.id_pembina FROM pembina b WHERE b.nip='DEMO-001'
AND NOT EXISTS (SELECT 1 FROM ekstrakurikuler x WHERE x.nama_extra='Pramuka');
INSERT INTO ekstrakurikuler (nama_extra, deskripsi, id_pembina)
SELECT 'Klub Pemrograman','Belajar algoritma, pemrograman web, dan pengembangan aplikasi.',b.id_pembina FROM pembina b WHERE b.nip='DEMO-002'
AND NOT EXISTS (SELECT 1 FROM ekstrakurikuler x WHERE x.nama_extra='Klub Pemrograman');
INSERT INTO ekstrakurikuler (nama_extra, deskripsi, id_pembina)
SELECT 'Bola Voli','Latihan teknik dasar, kerja sama tim, dan kebugaran.',b.id_pembina FROM pembina b WHERE b.nip='DEMO-003'
AND NOT EXISTS (SELECT 1 FROM ekstrakurikuler x WHERE x.nama_extra='Bola Voli');

INSERT INTO jadwal (id_extra,hari,jam_mulai,jam_selesai,tempat)
SELECT x.id_extra,'Sabtu','08:00:00','10:00:00','Lapangan sekolah' FROM ekstrakurikuler x WHERE x.nama_extra='Pramuka'
AND NOT EXISTS (SELECT 1 FROM jadwal j WHERE j.id_extra=x.id_extra AND j.hari='Sabtu' AND j.jam_mulai='08:00:00');
INSERT INTO jadwal (id_extra,hari,jam_mulai,jam_selesai,tempat)
SELECT x.id_extra,'Rabu','15:00:00','17:00:00','Lab komputer' FROM ekstrakurikuler x WHERE x.nama_extra='Klub Pemrograman'
AND NOT EXISTS (SELECT 1 FROM jadwal j WHERE j.id_extra=x.id_extra AND j.hari='Rabu' AND j.jam_mulai='15:00:00');
INSERT INTO jadwal (id_extra,hari,jam_mulai,jam_selesai,tempat)
SELECT x.id_extra,'Jumat','15:30:00','17:00:00','Lapangan olahraga' FROM ekstrakurikuler x WHERE x.nama_extra='Bola Voli'
AND NOT EXISTS (SELECT 1 FROM jadwal j WHERE j.id_extra=x.id_extra AND j.hari='Jumat' AND j.jam_mulai='15:30:00');

INSERT INTO anggota_ekskul (id_siswa,id_extra,tanggal_daftar,status)
SELECT s.id_siswa,x.id_extra,'2026-07-20','aktif' FROM siswa s JOIN ekstrakurikuler x
WHERE (x.nama_extra='Pramuka' AND s.nis IN ('S-001','S-002','S-004','S-006','S-008'))
   OR (x.nama_extra='Klub Pemrograman' AND s.nis IN ('S-001','S-003','S-004','S-007','S-008'))
   OR (x.nama_extra='Bola Voli' AND s.nis IN ('S-002','S-003','S-005','S-006','S-007'))
ON DUPLICATE KEY UPDATE status='aktif';

INSERT INTO sesi_absensi (id_jadwal,tanggal_sesi,topik,dicatat_oleh)
SELECT j.id_jadwal,'2026-11-07','Latihan rutin dan pengenalan kegiatan',p.id_pengguna
FROM jadwal j JOIN ekstrakurikuler x ON x.id_extra=j.id_extra
JOIN pembina b ON b.id_pembina=x.id_pembina JOIN pengguna p ON p.id_pengguna=b.id_pengguna
WHERE NOT EXISTS (SELECT 1 FROM sesi_absensi s WHERE s.id_jadwal=j.id_jadwal AND s.tanggal_sesi='2026-11-07');
INSERT INTO sesi_absensi (id_jadwal,tanggal_sesi,topik,dicatat_oleh)
SELECT j.id_jadwal,'2026-11-14','Latihan lanjutan dan evaluasi kehadiran',p.id_pengguna
FROM jadwal j JOIN ekstrakurikuler x ON x.id_extra=j.id_extra
JOIN pembina b ON b.id_pembina=x.id_pembina JOIN pengguna p ON p.id_pengguna=b.id_pengguna
WHERE NOT EXISTS (SELECT 1 FROM sesi_absensi s WHERE s.id_jadwal=j.id_jadwal AND s.tanggal_sesi='2026-11-14');

INSERT INTO absensi (id_sesi_absensi,id_siswa,keterangan)
SELECT sesi.id_sesi_absensi,anggota.id_siswa,
  CASE MOD(anggota.id_siswa+sesi.id_sesi_absensi,4)
    WHEN 0 THEN 'hadir' WHEN 1 THEN 'hadir' WHEN 2 THEN 'izin' ELSE 'sakit' END
FROM sesi_absensi sesi
JOIN jadwal j ON j.id_jadwal=sesi.id_jadwal
JOIN anggota_ekskul anggota ON anggota.id_extra=j.id_extra AND anggota.status='aktif'
WHERE sesi.tanggal_sesi IN ('2026-11-07','2026-11-14')
AND NOT EXISTS (SELECT 1 FROM absensi a WHERE a.id_sesi_absensi=sesi.id_sesi_absensi AND a.id_siswa=anggota.id_siswa);

COMMIT;
