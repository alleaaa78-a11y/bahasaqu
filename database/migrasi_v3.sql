-- BAHASAQU: migrasi database v2 -> v3 (TIDAK menghapus data).
-- Jalankan SEKALI pada database lama setelah mengimpor bahasaqu.sql
-- (bahasaqu.sql akan membuat tabel baru attendance_logs & cash_audits dan data dasar).
-- Jika muncul "Duplicate column name", kolom itu sudah ada -> abaikan dan lanjutkan baris berikutnya.
USE bahasaqu;
ALTER TABLE schedules ADD COLUMN jam_selesai TIME NULL AFTER jam_mulai;
ALTER TABLE schedules ADD COLUMN tempat VARCHAR(100) NULL AFTER jam_selesai;
ALTER TABLE schedules ADD COLUMN pengajar VARCHAR(100) NULL AFTER tempat;
ALTER TABLE class_sessions ADD COLUMN jam_selesai TIME NULL AFTER jam_mulai;
ALTER TABLE class_sessions ADD COLUMN tempat VARCHAR(100) NULL AFTER jam_selesai;
ALTER TABLE class_sessions ADD COLUMN pengajar VARCHAR(100) NULL AFTER tempat;
ALTER TABLE permissions ADD COLUMN alasan_tolak VARCHAR(255) NULL AFTER bukti;
ALTER TABLE permissions ADD COLUMN diputuskan_oleh INT UNSIGNED NULL AFTER alasan_tolak;
ALTER TABLE permissions ADD COLUMN diputuskan_pada DATETIME NULL AFTER diputuskan_oleh;
ALTER TABLE materials ADD COLUMN berkas VARCHAR(255) NULL AFTER file;
ALTER TABLE announcements ADD COLUMN target ENUM('semua','mahasiswa','pengurus') NOT NULL DEFAULT 'semua' AFTER isi;
ALTER TABLE announcements ADD COLUMN publish_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER target;
UPDATE announcements SET publish_at = created_at;
