-- BAHASAQU v5: kolom tautan untuk tugas dan pengumpulan.
-- Aman dijalankan ulang pada MariaDB yang mendukung IF NOT EXISTS.
ALTER TABLE submissions ADD COLUMN IF NOT EXISTS link VARCHAR(500) NULL AFTER file;
ALTER TABLE assignments ADD COLUMN IF NOT EXISTS link VARCHAR(500) NULL AFTER lampiran;
