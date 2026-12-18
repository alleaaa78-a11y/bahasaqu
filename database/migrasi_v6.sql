-- BAHASAQU v6: penyempurnaan kolom tautan dan nomor surat izin.
-- Aman dijalankan ulang pada MariaDB 10.4+.
ALTER TABLE submissions ADD COLUMN IF NOT EXISTS link VARCHAR(500) NULL AFTER file;
ALTER TABLE assignments ADD COLUMN IF NOT EXISTS link VARCHAR(500) NULL AFTER lampiran;
ALTER TABLE permissions ADD COLUMN IF NOT EXISTS nomor_surat VARCHAR(40) NULL;
INSERT IGNORE INTO settings (kunci, nilai) VALUES
('asrama_putri_nama', 'Asrama Putri'),
('asrama_putri_pengasuh', 'Pengasuh Asrama Putri'),
('surat_kota', 'Purwokerto');
