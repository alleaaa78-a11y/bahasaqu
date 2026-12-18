<?php
/**
 * Reset password seluruh akun mahasiswa tanpa menghapus data apa pun.
 * Jalankan dari CMD: php database/reset_password_mahasiswa.php
 * Password baru semua akun mahasiswa: mhs12345678
 * Wajib ganti password setelah berhasil login.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Jalankan dari CMD: php database/reset_password_mahasiswa.php\n");
}
require __DIR__ . '/../config/database.php';
$pdo = db();
$hash = password_hash('mhs12345678', PASSWORD_DEFAULT);
$stmt = $pdo->prepare("UPDATE users SET password_hash=?, failed_attempts=0, locked_until=NULL WHERE role='mahasiswa'");
$stmt->execute([$hash]);
$count = $stmt->rowCount();
echo "Reset selesai. Akun mahasiswa diperbarui: {$count}\n";
echo "Username mengikuti data akun masing-masing (contoh dari data seed: mhs001).\n";
echo "Password baru: mhs12345678\n";
echo "Data mahasiswa tidak dihapus. Minta mahasiswa mengganti password setelah login.\n";
