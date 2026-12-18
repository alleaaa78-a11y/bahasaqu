-- BAHASAQU v9
-- Jalankan setelah database bahasaqu.sql sudah diimpor.
-- Aman dijalankan berulang pada MariaDB 10.4+ dan tidak menghapus data.

USE bahasaqu;

ALTER TABLE assignments
    ADD COLUMN IF NOT EXISTS link VARCHAR(500) NULL AFTER lampiran;

ALTER TABLE submissions
    ADD COLUMN IF NOT EXISTS link VARCHAR(500) NULL AFTER file;

ALTER TABLE materials
    ADD COLUMN IF NOT EXISTS berkas VARCHAR(255) NULL AFTER file;

ALTER TABLE permissions
    ADD COLUMN IF NOT EXISTS nomor_surat VARCHAR(40) NULL,
    ADD COLUMN IF NOT EXISTS alasan_tolak VARCHAR(255) NULL,
    ADD COLUMN IF NOT EXISTS diputuskan_oleh INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS diputuskan_pada DATETIME NULL;

INSERT IGNORE INTO settings (kunci, nilai) VALUES
('asrama_putri_nama', 'Asrama Putri'),
('asrama_putri_pengasuh', 'Pengasuh Asrama Putri'),
('surat_kota', 'Purwokerto'),
('timezone', 'Asia/Jakarta'),
('qris_mode', 'simulasi');

INSERT IGNORE INTO permission_fees (kode, label, nominal) VALUES
('izin_h2', 'Izin H-2 atau lebih awal', 3000),
('izin_h1', 'Izin H-1', 5000),
('sakit', 'Izin sakit', 0);
