<?php
// Setup akun admin pertama. HANYA bekerja selama belum ada akun admin di database; setelah itu halaman ini menolak akses.
// Setelah admin dibuat, sebaiknya hapus file ini dari server.
require __DIR__ . '/includes/helpers.php';
$err = ''; $done = false; $username = '';
try {
    $adaAdmin = (int)q1("SELECT COUNT(*) FROM users WHERE role='admin'") > 0;
} catch (Throwable $e) {
    http_response_code(500);
    exit('Database belum siap. Impor database/bahasaqu.sql lebih dulu, lalu periksa config/database.php.');
}
if ($adaAdmin) {
    http_response_code(403);
    exit('Setup sudah selesai: akun admin sudah ada. Hapus file setup.php dari server.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $username = trim($_POST['username'] ?? ''); $pw = $_POST['password'] ?? '';
    if (!preg_match('/^[A-Za-z0-9_.]{4,30}$/', $username)) $err = 'Username 4-30 karakter (huruf, angka, titik, garis bawah).';
    elseif (($m = pw_error($pw)) !== null) $err = $m;
    elseif ($pw !== ($_POST['konfirmasi'] ?? '')) $err = 'Konfirmasi password tidak sama.';
    else {
        try {
            q("INSERT INTO users (username,password_hash,role,status) VALUES (?,?,'admin','aktif')", [$username, password_hash($pw, PASSWORD_DEFAULT)]);
            $done = true;
        } catch (Throwable $e) {
            $err = 'Username sudah dipakai atau terjadi kesalahan database.';
        }
    }
}
?><!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Setup Admin - BAHASAQU</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/css/style.css" rel="stylesheet"></head>
<body class="d-flex align-items-center justify-content-center" style="min-height:100vh;background:#F4F7FC">
<div class="cardx" style="max-width:440px;width:100%;height:auto;padding:32px">
<h4 class="fw-bold mb-1">Setup Admin Pertama</h4><p class="text-secondary small">Buat akun administrator BAHASAQU. Halaman ini otomatis terkunci setelah admin dibuat.</p>
<?php if ($done): ?>
  <div class="alert alert-success">Akun admin <b><?= e($username) ?></b> berhasil dibuat. Hapus file <code>setup.php</code>, lalu login.</div>
  <a class="btn btn-primary w-100" href="login.php">Ke halaman login</a>
<?php else: ?>
  <?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>
  <form method="post" autocomplete="off"><?= csrf_field() ?>
    <div class="mb-3"><label class="form-label">Username admin</label><input class="form-control" name="username" value="<?= e($username) ?>" required placeholder="mis. admin"></div>
    <div class="mb-3"><label class="form-label">Password (min. 8, huruf + angka)</label><div class="input-group"><input class="form-control" type="password" id="pw" name="password" required><button class="btn btn-outline-secondary" type="button" data-toggle-password="#pw"><i class="bi bi-eye"></i></button></div></div>
    <div class="mb-3"><label class="form-label">Konfirmasi password</label><input class="form-control" type="password" name="konfirmasi" required></div>
    <button class="btn btn-primary w-100">Buat akun admin</button>
  </form>
<?php endif; ?>
</div><script src="assets/js/script.js"></script></body></html>
