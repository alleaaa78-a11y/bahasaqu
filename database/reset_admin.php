<?php
/**
 * Reset akun admin BAHASAQU untuk pengembangan lokal.
 * Jalankan dari folder proyek: php database/reset_admin.php
 * Hapus file ini setelah digunakan pada server online.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Jalankan file ini melalui Command Prompt/terminal.\n");
}
require __DIR__ . '/../config/database.php';

$pdo = db();
$username = 'admin';
$password = 'Admin#2026';
$hash = password_hash($password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
$stmt->execute([$username]);
$id = $stmt->fetchColumn();

if ($id) {
    $stmt = $pdo->prepare("UPDATE users SET password_hash=?, role='admin', status='aktif', failed_attempts=0, locked_until=NULL WHERE id=?");
    $stmt->execute([$hash, $id]);
    echo "Password akun admin berhasil diatur ulang.\n";
} else {
    $stmt = $pdo->prepare("INSERT INTO users (username,password_hash,role,status) VALUES (? ,?,'admin','aktif')");
    $stmt->execute([$username, $hash]);
    echo "Akun admin berhasil dibuat.\n";
}
echo "Username: admin\nPassword: Admin#2026\n";
