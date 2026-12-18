-- BAHASAQU - Skema database v3 (MySQL/MariaDB, InnoDB, utf8mb4)
-- File ini AMAN dijalankan berulang: memakai CREATE TABLE IF NOT EXISTS IF NOT EXISTS dan tidak menghapus data.
-- Untuk database lama (v2) yang sudah berisi data, jalankan database/migrasi_v3.sql SETELAH file ini.
CREATE DATABASE IF NOT EXISTS bahasaqu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE bahasaqu;
CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','pengurus','mahasiswa') NOT NULL,
  status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  locked_until DATETIME NULL,
  last_login DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS classes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(10) NOT NULL UNIQUE,
  nama VARCHAR(100) NOT NULL,
  bahasa ENUM('inggris','arab') NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS students (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  nim VARCHAR(30) NOT NULL UNIQUE,
  nama VARCHAR(100) NOT NULL,
  jenis_kelamin ENUM('L','P') NOT NULL,
  angkatan YEAR NULL,
  kamar VARCHAR(20) NULL,
  kontak VARCHAR(30) NULL,
  status ENUM('aktif','nonaktif') NOT NULL DEFAULT 'aktif',
  KEY idx_students_nama (nama),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  nama VARCHAR(100) NOT NULL,
  kontak VARCHAR(30) NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_classes (
  staff_id INT UNSIGNED NOT NULL,
  class_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (staff_id, class_id),
  FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE CASCADE,
  FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS class_members (
  student_id INT UNSIGNED NOT NULL,
  class_id INT UNSIGNED NOT NULL,
  status ENUM('aktif','keluar') NOT NULL DEFAULT 'aktif',
  joined_at DATE NULL,
  PRIMARY KEY (student_id, class_id),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS schedules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_id INT UNSIGNED NOT NULL,
  hari TINYINT UNSIGNED NOT NULL COMMENT '1=Senin ... 7=Minggu',
  jam_mulai TIME NOT NULL,
  jam_selesai TIME NULL COMMENT 'NULL = sampai selesai',
  tempat VARCHAR(100) NULL,
  pengajar VARCHAR(100) NULL,
  keterangan VARCHAR(150) NULL,
  aktif TINYINT(1) NOT NULL DEFAULT 1,
  CHECK (hari BETWEEN 1 AND 7),
  FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Pertemuan per tanggal; absensi menempel di sini
CREATE TABLE IF NOT EXISTS class_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_id INT UNSIGNED NOT NULL,
  schedule_id INT UNSIGNED NULL,
  tanggal DATE NOT NULL,
  jam_mulai TIME NOT NULL,
  jam_selesai TIME NULL,
  tempat VARCHAR(100) NULL,
  pengajar VARCHAR(100) NULL,
  topik VARCHAR(150) NULL,
  status ENUM('terjadwal','berlangsung','selesai','dibatalkan') NOT NULL DEFAULT 'terjadwal',
  UNIQUE KEY uq_session (class_id, tanggal),
  FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  FOREIGN KEY (schedule_id) REFERENCES schedules(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendances (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  status ENUM('hadir','izin','sakit','alfa') NOT NULL,
  sumber ENUM('pengurus','izin_otomatis','sistem') NOT NULL DEFAULT 'pengurus',
  dicatat_oleh INT UNSIGNED NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_att (session_id, student_id),
  KEY idx_att_student (student_id),
  FOREIGN KEY (session_id) REFERENCES class_sessions(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (dicatat_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS permission_fees (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode VARCHAR(20) NOT NULL UNIQUE COMMENT 'izin_h2, izin_h1, sakit',
  label VARCHAR(100) NOT NULL,
  nominal INT UNSIGNED NOT NULL DEFAULT 0,
  aktif TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS permissions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  jenis ENUM('izin','sakit') NOT NULL DEFAULT 'izin',
  alasan TEXT NOT NULL,
  bukti VARCHAR(255) NULL COMMENT 'surat keterangan sakit (opsional)',
  alasan_tolak VARCHAR(255) NULL,
  diputuskan_oleh INT UNSIGNED NULL,
  diputuskan_pada DATETIME NULL,
  biaya_terkunci INT UNSIGNED NOT NULL DEFAULT 0,
  tanggal_pengajuan DATETIME NOT NULL,
  status ENUM('diajukan','menunggu_bayar','menunggu_konfirmasi','dikonfirmasi','ditolak','kedaluwarsa') NOT NULL DEFAULT 'diajukan',
  UNIQUE KEY uq_perm (session_id, student_id),
  KEY idx_perm_status (status),
  FOREIGN KEY (session_id) REFERENCES class_sessions(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  permission_id INT UNSIGNED NOT NULL UNIQUE,
  referensi VARCHAR(40) NOT NULL UNIQUE,
  nominal INT UNSIGNED NOT NULL,
  metode VARCHAR(20) NOT NULL DEFAULT 'QRIS',
  mode ENUM('simulasi','gateway') NOT NULL DEFAULT 'simulasi',
  status ENUM('menunggu_bayar','menunggu_konfirmasi','dikonfirmasi','ditolak','kedaluwarsa') NOT NULL DEFAULT 'menunggu_bayar',
  bukti VARCHAR(255) NULL,
  dikonfirmasi_oleh INT UNSIGNED NULL,
  dikonfirmasi_pada DATETIME NULL,
  alasan_tolak VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE CASCADE,
  FOREIGN KEY (dikonfirmasi_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cash_transactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_id INT UNSIGNED NOT NULL,
  tipe ENUM('masuk','keluar') NOT NULL,
  kategori ENUM('Biaya Izin','Iuran','Donasi','Konsumsi','Perlengkapan','Lainnya') NOT NULL,
  nominal INT UNSIGNED NOT NULL,
  keterangan VARCHAR(255) NULL,
  tanggal DATE NOT NULL,
  payment_id INT UNSIGNED NULL UNIQUE COMMENT 'unik: cegah pencatatan ganda',
  bukti VARCHAR(255) NULL,
  dibuat_oleh INT UNSIGNED NULL,
  dibatalkan TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cash_class (class_id, tanggal),
  FOREIGN KEY (class_id) REFERENCES classes(id),
  FOREIGN KEY (payment_id) REFERENCES payments(id) ON DELETE SET NULL,
  FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS announcements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_id INT UNSIGNED NULL COMMENT 'NULL = semua kelas',
  judul VARCHAR(150) NOT NULL,
  isi TEXT NOT NULL,
  target ENUM('semua','mahasiswa','pengurus') NOT NULL DEFAULT 'semua',
  publish_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  penulis_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_ann_class (class_id, created_at),
  FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  FOREIGN KEY (penulis_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS materials (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_id INT UNSIGNED NOT NULL,
  judul VARCHAR(150) NOT NULL,
  deskripsi TEXT NULL,
  file VARCHAR(255) NULL COMMENT 'tautan luar (opsional)',
  berkas VARCHAR(255) NULL COMMENT 'nama berkas unggahan di uploads/materi',
  penulis_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  FOREIGN KEY (penulis_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assignments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_id INT UNSIGNED NOT NULL,
  judul VARCHAR(150) NOT NULL,
  deskripsi TEXT NULL,
  batas_waktu DATETIME NOT NULL,
  lampiran VARCHAR(255) NULL,
  link VARCHAR(500) NULL COMMENT 'tautan referensi tugas',
  dibuat_oleh INT UNSIGNED NULL,
  FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  FOREIGN KEY (dibuat_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS submissions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  assignment_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  file VARCHAR(255) NULL,
  link VARCHAR(500) NULL COMMENT 'tautan pengumpulan (Drive, YouTube, dsb.)',
  teks TEXT NULL,
  dikumpulkan_pada DATETIME NOT NULL,
  terlambat TINYINT(1) NOT NULL DEFAULT 0,
  nilai TINYINT UNSIGNED NULL,
  komentar TEXT NULL,
  UNIQUE KEY uq_sub (assignment_id, student_id),
  FOREIGN KEY (assignment_id) REFERENCES assignments(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  CHECK (nilai IS NULL OR nilai <= 100)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS evaluations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  jenis ENUM('Kuis','Ujian Lisan','Ujian Tulis','Penilaian Pengurus') NOT NULL,
  nilai TINYINT UNSIGNED NOT NULL,
  catatan VARCHAR(255) NULL,
  tanggal DATE NOT NULL,
  dinilai_oleh INT UNSIGNED NULL,
  KEY idx_eval (class_id, student_id),
  FOREIGN KEY (class_id) REFERENCES classes(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (dinilai_oleh) REFERENCES users(id) ON DELETE SET NULL,
  CHECK (nilai <= 100)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  judul VARCHAR(150) NOT NULL,
  isi VARCHAR(255) NULL,
  tautan VARCHAR(255) NULL,
  dibaca TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_notif (user_id, dibaca),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  aksi VARCHAR(100) NOT NULL,
  detail TEXT NULL,
  ip VARCHAR(45) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS settings (
  kunci VARCHAR(50) PRIMARY KEY,
  nilai VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- Jejak perubahan status absensi (siapa mengubah, dari apa ke apa, kenapa)
CREATE TABLE IF NOT EXISTS attendance_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  status_lama ENUM('hadir','izin','sakit','alfa') NULL,
  status_baru ENUM('hadir','izin','sakit','alfa') NOT NULL,
  alasan VARCHAR(255) NULL,
  diubah_oleh INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_attlog (session_id, student_id),
  FOREIGN KEY (session_id) REFERENCES class_sessions(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (diubah_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Audit trail koreksi / pembatalan transaksi kas
CREATE TABLE IF NOT EXISTS cash_audits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cash_id INT UNSIGNED NOT NULL,
  aksi ENUM('koreksi','batal') NOT NULL,
  data_lama VARCHAR(500) NOT NULL,
  data_baru VARCHAR(500) NULL,
  alasan VARCHAR(255) NOT NULL,
  oleh INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_cashaudit (cash_id),
  FOREIGN KEY (cash_id) REFERENCES cash_transactions(id) ON DELETE CASCADE,
  FOREIGN KEY (oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Data dasar (tarif, kelas, jadwal awal, pengaturan). Aman dijalankan berulang.
INSERT IGNORE INTO permission_fees (kode,label,nominal) VALUES ('izin_h2','Izin H-2 atau lebih awal',3000),('izin_h1','Izin H-1',5000),('sakit','Izin sakit',0);
INSERT IGNORE INTO classes (kode,nama,bahasa) VALUES ('ENG','Kelas Bahasa Inggris','inggris'),('ARB','Kelas Bahasa Arab','arab');
INSERT INTO schedules (class_id,hari,jam_mulai,tempat,keterangan)
  SELECT c.id,2,'19:30:00','Aula Asrama','Setiap malam Selasa, sampai selesai' FROM classes c
  WHERE c.kode='ENG' AND NOT EXISTS (SELECT 1 FROM schedules x WHERE x.class_id=c.id);
INSERT INTO schedules (class_id,hari,jam_mulai,tempat,keterangan)
  SELECT c.id,3,'19:30:00','Aula Asrama','Setiap malam Rabu, sampai selesai' FROM classes c
  WHERE c.kode='ARB' AND NOT EXISTS (SELECT 1 FROM schedules x WHERE x.class_id=c.id);
INSERT IGNORE INTO settings (kunci,nilai) VALUES ('timezone','Asia/Jakarta'),('payment_deadline','pertemuan_mulai'),('qris_mode','simulasi'),('nama_lembaga','BAHASAQU Asrama'),('qris_nama_penerima','BAHASAQU KAS KELAS'),('nama_asrama','Asrama Putri'),('pengurus_asrama','Pengurus Asrama Putri');
