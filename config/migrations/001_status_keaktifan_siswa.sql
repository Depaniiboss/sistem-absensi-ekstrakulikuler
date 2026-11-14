-- Status siswa mencerminkan tingkat keaktifan mengikuti ekstrakurikuler.
-- Jalankan sekali di phpMyAdmin setelah memilih database db_ekstrakurikuler_v2.
-- Nilai lama aktif dipetakan ke Aktif, nonaktif ke Tidak Aktif.

USE db_ekstrakurikuler_v2;

ALTER TABLE siswa
  MODIFY COLUMN status VARCHAR(30)
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
  NOT NULL DEFAULT 'Aktif';

UPDATE siswa
SET status = CASE LOWER(TRIM(status))
  WHEN 'aktif' THEN 'Aktif'
  WHEN 'kurang aktif' THEN 'Kurang Aktif'
  WHEN 'nonaktif' THEN 'Tidak Aktif'
  WHEN 'tidak aktif' THEN 'Tidak Aktif'
  ELSE 'Tidak Aktif'
END;

ALTER TABLE siswa
  MODIFY COLUMN status ENUM('Aktif', 'Kurang Aktif', 'Tidak Aktif')
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci
  NOT NULL DEFAULT 'Aktif';
