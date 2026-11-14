USE db_ekstrakurikuler_v2;

ALTER TABLE pengguna
  MODIFY COLUMN nisn VARCHAR(20) NOT NULL,
  MODIFY COLUMN password_hash VARCHAR(255) NULL DEFAULT NULL,
  ADD COLUMN email VARCHAR(255) NULL AFTER nisn,
  ADD UNIQUE KEY uq_pengguna_email_address (email);
