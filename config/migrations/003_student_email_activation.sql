-- Token aktivasi sekali pakai untuk pengaturan kata sandi pertama akun siswa.
-- Jalankan satu kali pada db_ekstrakurikuler_v2.
USE db_ekstrakurikuler_v2;

CREATE TABLE IF NOT EXISTS aktivasi_akun (
  id_pengguna INT UNSIGNED PRIMARY KEY,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  expires_at DATETIME NOT NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_aktivasi_pengguna FOREIGN KEY (id_pengguna)
    REFERENCES pengguna(id_pengguna) ON DELETE CASCADE
) ENGINE=InnoDB;
