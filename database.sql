-- Skema awal Sistem Absensi Ekstrakurikuler (PHP native + MySQL/MariaDB).
-- Impor file ini melalui phpMyAdmin. Aman dijalankan pada database baru.
CREATE DATABASE IF NOT EXISTS db_ekstrakurikuler_v2
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE db_ekstrakurikuler_v2;

CREATE TABLE IF NOT EXISTS role (
  id_role INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_role VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB;

INSERT IGNORE INTO role (nama_role) VALUES ('admin'), ('pembina'), ('pengguna'), ('siswa');

CREATE TABLE IF NOT EXISTS jurusan (
  nama_jurusan VARCHAR(100) PRIMARY KEY
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pengguna (
  id_pengguna INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_pengguna VARCHAR(150) NOT NULL,
  nisn VARCHAR(20) NOT NULL UNIQUE,
  email VARCHAR(255) NULL UNIQUE,
  password_hash VARCHAR(255) NULL,
  id_role INT UNSIGNED NOT NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  CONSTRAINT fk_pengguna_role FOREIGN KEY (id_role) REFERENCES role(id_role)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS aktivasi_akun (
  id_pengguna INT UNSIGNED PRIMARY KEY,
  token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  expires_at DATETIME NOT NULL,
  requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_aktivasi_pengguna FOREIGN KEY (id_pengguna)
    REFERENCES pengguna(id_pengguna) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS siswa (
  id_siswa INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nis VARCHAR(30) NOT NULL UNIQUE,
  nama_siswa VARCHAR(150) NOT NULL,
  kelas VARCHAR(50) NOT NULL,
  jurusan VARCHAR(100) NOT NULL,
  jenis_kelamin ENUM('L','P') NOT NULL,
  no_tlp VARCHAR(30) NULL,
  status ENUM('Aktif','Kurang Aktif','Tidak Aktif') NOT NULL DEFAULT 'Aktif',
  id_pengguna INT UNSIGNED NULL UNIQUE,
  CONSTRAINT fk_siswa_pengguna FOREIGN KEY (id_pengguna) REFERENCES pengguna(id_pengguna) ON DELETE SET NULL,
  CONSTRAINT fk_siswa_jurusan FOREIGN KEY (jurusan) REFERENCES jurusan(nama_jurusan)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pembina (
  id_pembina INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nip VARCHAR(50) NULL,
  nama_pembina VARCHAR(150) NOT NULL,
  no_tlp VARCHAR(30) NULL,
  email VARCHAR(255) NULL,
  id_pengguna INT UNSIGNED NULL UNIQUE,
  CONSTRAINT fk_pembina_pengguna FOREIGN KEY (id_pengguna) REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ekstrakurikuler (
  id_extra INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_extra VARCHAR(150) NOT NULL,
  deskripsi TEXT NULL,
  id_pembina INT UNSIGNED NULL,
  CONSTRAINT fk_extra_pembina FOREIGN KEY (id_pembina) REFERENCES pembina(id_pembina) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS jadwal (
  id_jadwal INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_extra INT UNSIGNED NOT NULL,
  hari ENUM('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu') NOT NULL,
  jam_mulai TIME NOT NULL,
  jam_selesai TIME NOT NULL,
  tempat VARCHAR(150) NULL,
  CONSTRAINT fk_jadwal_extra FOREIGN KEY (id_extra) REFERENCES ekstrakurikuler(id_extra) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS anggota_ekskul (
  id_siswa INT UNSIGNED NOT NULL,
  id_extra INT UNSIGNED NOT NULL,
  tanggal_daftar DATE NOT NULL,
  status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  PRIMARY KEY (id_siswa, id_extra),
  CONSTRAINT fk_anggota_siswa FOREIGN KEY (id_siswa) REFERENCES siswa(id_siswa) ON DELETE CASCADE,
  CONSTRAINT fk_anggota_extra FOREIGN KEY (id_extra) REFERENCES ekstrakurikuler(id_extra) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sesi_absensi (
  id_sesi_absensi INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_jadwal INT UNSIGNED NOT NULL,
  tanggal_sesi DATE NOT NULL,
  topik VARCHAR(255) NULL,
  dicatat_oleh INT UNSIGNED NULL,
  CONSTRAINT fk_sesi_jadwal FOREIGN KEY (id_jadwal) REFERENCES jadwal(id_jadwal) ON DELETE CASCADE,
  CONSTRAINT fk_sesi_pengguna FOREIGN KEY (dicatat_oleh) REFERENCES pengguna(id_pengguna) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS absensi (
  id_absensi INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  id_sesi_absensi INT UNSIGNED NOT NULL,
  id_siswa INT UNSIGNED NOT NULL,
  keterangan ENUM('hadir','izin','sakit','alpa') NOT NULL,
  UNIQUE KEY uq_absensi_sesi_siswa (id_sesi_absensi, id_siswa),
  CONSTRAINT fk_absensi_sesi FOREIGN KEY (id_sesi_absensi) REFERENCES sesi_absensi(id_sesi_absensi) ON DELETE CASCADE,
  CONSTRAINT fk_absensi_siswa FOREIGN KEY (id_siswa) REFERENCES siswa(id_siswa) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Tabel kompatibilitas untuk akun admin lama; akun baru memakai tabel pengguna.
CREATE TABLE IF NOT EXISTS admin (
  id_admin INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama_admin VARCHAR(150) NOT NULL,
  username VARCHAR(255) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  id_role INT UNSIGNED NOT NULL,
  CONSTRAINT fk_admin_role FOREIGN KEY (id_role) REFERENCES role(id_role)
) ENGINE=InnoDB;
