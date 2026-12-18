<?php
// Registrasi publik DINONAKTIFKAN: akun hanya dapat dibuat oleh administrator (menu Manajemen Pengguna).
require __DIR__ . '/includes/helpers.php';
if (user()) redirect(home_for(user()['role']));
http_response_code(403);
?><!DOCTYPE html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Registrasi Dinonaktifkan - BAHASAQU</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<link href="assets/css/style.css" rel="stylesheet"></head>
<body class="d-flex align-items-center justify-content-center" style="min-height:100vh;background:linear-gradient(135deg,#123F91,#1769C2 55%,#EAF3FF)">
<div class="cardx text-center" style="max-width:440px;height:auto;padding:36px">
  <img src="assets/img/logo.svg" alt="BAHASAQU" width="64" class="mb-3">
  <h4 class="fw-bold">Registrasi Tidak Tersedia</h4>
  <p class="text-secondary mb-4">Pendaftaran akun mandiri dinonaktifkan. Akun mahasiswa dan pengurus <b>hanya dapat dibuat oleh administrator</b>.
     Silakan hubungi admin asrama untuk mendapatkan username dan password awal, lalu masuk melalui halaman login.</p>
  <a class="btn btn-primary w-100" href="login.php"><i class="bi bi-box-arrow-in-right"></i> Ke halaman login</a>
</div></body></html>
