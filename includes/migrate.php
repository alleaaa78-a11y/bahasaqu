<?php
// Memeriksa kolom database yang dibutuhkan aplikasi.
// File ini dipanggil dari helpers.php. Tidak menghapus data.

function kolom_ada(string $tabel, string $kolom): bool
{
    $sql = "SELECT COUNT(*) FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = ? AND COLUMN_NAME = ?";

    return (int) q1($sql, [$tabel, $kolom]) > 0;
}

function tambah_kolom_jika_belum_ada(
    string $tabel,
    string $kolom,
    string $tipe
): void {
    if (!kolom_ada($tabel, $kolom)) {
        db()->exec("ALTER TABLE `$tabel` ADD COLUMN `$kolom` $tipe");
    }
}

function ensure_schema(): void
{
    try {
        // Riwayat absensi diperlukan oleh set_attendance() sebelum menyimpan status.
        // Dibuat otomatis agar database lama tetap kompatibel tanpa menghapus data.
        db()->exec(<<<'SQL'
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
) ENGINE=InnoDB
SQL
        );
        tambah_kolom_jika_belum_ada('assignments', 'link', 'VARCHAR(500) NULL');
        tambah_kolom_jika_belum_ada('submissions', 'link', 'VARCHAR(500) NULL');
        tambah_kolom_jika_belum_ada('materials', 'berkas', 'VARCHAR(255) NULL');
        tambah_kolom_jika_belum_ada('permissions', 'nomor_surat', 'VARCHAR(40) NULL');
        tambah_kolom_jika_belum_ada('permissions', 'alasan_tolak', 'VARCHAR(255) NULL');
        tambah_kolom_jika_belum_ada('permissions', 'diputuskan_oleh', 'INT UNSIGNED NULL');
        tambah_kolom_jika_belum_ada('permissions', 'diputuskan_pada', 'DATETIME NULL');

        $pengaturan = [
            'asrama_putri_nama' => 'Asrama Putri',
            'asrama_putri_pengasuh' => 'Pengasuh Asrama Putri',
            'surat_kota' => 'Purwokerto',
            'timezone' => 'Asia/Jakarta',
            'qris_mode' => 'simulasi'
        ];

        foreach ($pengaturan as $kunci => $nilai) {
            q('INSERT IGNORE INTO settings (kunci, nilai) VALUES (?, ?)', [$kunci, $nilai]);
        }
    } catch (Throwable $e) {
        // Simpan pesan di log PHP supaya masalah database bisa diperiksa.
        error_log('BAHASAQU database: ' . $e->getMessage());
    }
}
