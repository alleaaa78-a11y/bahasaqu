-- BAHASAQU v10: memperbaiki penyimpanan absensi.
-- Aman dijalankan berulang; tidak menghapus data yang sudah ada.
USE bahasaqu;

CREATE TABLE IF NOT EXISTS attendance_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  status_lama ENUM('hadir','izin','sakit','alfa') NULL,
  status_baru ENUM('hadir','izin','sakit','alfa') NOT NULL,
  alasan VARCHAR(255) NULL,
  diubah_oleh INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_attlog_session (session_id),
  KEY idx_attlog_student (student_id),
  FOREIGN KEY (session_id) REFERENCES class_sessions(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  FOREIGN KEY (diubah_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
