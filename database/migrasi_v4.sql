-- BAHASAQU: migrasi v3 -> v4 (TIDAK menghapus data). Jalankan SEKALI pada database lama.
-- Jika muncul "Duplicate column name", kolom sudah ada -> abaikan.
USE bahasaqu;
ALTER TABLE submissions ADD COLUMN link VARCHAR(500) NULL AFTER file;
INSERT IGNORE INTO settings (kunci,nilai) VALUES ('nama_asrama','Asrama Putri'),('pengurus_asrama','Pengurus Asrama Putri');
