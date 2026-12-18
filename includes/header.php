<?php
// Kepala halaman dashboard: head, sidebar, navbar, profil pengguna, judul, dan breadcrumb.
require_once __DIR__ . '/helpers.php';

function page_start(string $title): void {
    $u = user();

    // Menghitung notifikasi yang belum dibaca.
    $unread = (int) q1(
        'SELECT COUNT(*) FROM notifications WHERE user_id=? AND dibaca=0',
        [$u['id']]
    );
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title><?= e($title) ?> - BAHASAQU</title>

    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&family=Noto+Naskh+Arabic:wght@500;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <link href="<?= ROOT ?>assets/css/style.css?v=12" rel="stylesheet">
</head>

<body>

<!-- SIDEBAR -->
<aside class="sidebar" id="sidebar">

    <div class="brand">
        <i class="bi bi-translate"></i> BAHASAQU

        <small class="d-block fs-6 fw-normal opacity-75">
            <?= e([
                'admin' => 'Panel Admin',
                'pengurus' => 'Panel Ustazah',
                'mahasiswa' => 'Panel Mahasiswa'
            ][$u['role']] ?? '') ?>
        </small>
    </div>

    <nav>
        <?php foreach (menu_for($u['role']) as [$l, $i, $h]): ?>

            <?php
            $path = parse_url($h, PHP_URL_PATH);
            $query = parse_url($h, PHP_URL_QUERY);

            $menu = [];
            parse_str($query ?? '', $menu);

            // Halaman gabungan: tab di dalamnya tetap menandai menu induknya
            $grup = [
                'mahasiswa' => ['mahasiswa', 'pengurus', 'pengguna'],
                'kelas' => ['kelas', 'jadwal', 'pertemuan', 'materi', 'tugas', 'pengumpulan', 'evaluasi'],
                'absensi' => ['absensi', 'perizinan'],
                'kas' => ['kas', 'pembayaran'],
                'pengumuman' => ['pengumuman', 'notifikasi'],
                'jadwal' => ['jadwal', 'pertemuan'],
                'laporan' => ['laporan', 'rekap'],
                'tugas' => ['tugas', 'pengumpulan'],
                'perizinan' => ['perizinan', 'pembayaran'],
            ];
            $induk = $menu['m'] ?? '';

            $act = basename($_SERVER['PHP_SELF']) === basename($path)
                && (
                    basename($path) !== 'route.php'
                    || in_array($_GET['m'] ?? '', $grup[$induk] ?? [$induk], true)
                );
            ?>

            <a href="<?= e($h) ?>" class="<?= $act ? 'active' : '' ?>">
                <i class="bi <?= e($i) ?>"></i>
                <span><?= e($l) ?></span>
            </a>

        <?php endforeach; ?>
    </nav>

</aside>

<!-- MAIN CONTENT -->
<div class="main">

    <!-- NAVBAR -->
    <header class="topbar">

        <button class="btn btn-light d-lg-none"
                onclick="document.getElementById('sidebar').classList.toggle('open')">
            <i class="bi bi-list"></i>
        </button>

        <div class="lh-sm">
            <h5 class="m-0 fw-semibold"><?= e($title) ?></h5>

            <nav aria-label="breadcrumb">
                <ol class="breadcrumb small m-0">
                    <li class="breadcrumb-item">
                        <a href="dashboard.php">Beranda</a>
                    </li>

                    <li class="breadcrumb-item active">
                        <?= e($title) ?>
                    </li>
                </ol>
            </nav>
        </div>

        <!-- PROFIL DAN NOTIFIKASI -->
        <div class="ms-auto d-flex align-items-center gap-3">

            <a href="route.php?m=notifikasi"
               class="position-relative text-dark">

                <i class="bi bi-bell fs-5"></i>

                <?php if ($unread > 0): ?>
                    <span class="badge bg-danger rounded-pill notif">
                        <?= $unread ?>
                    </span>
                <?php endif; ?>

            </a>

            <span class="small text-end lh-sm">
                <b><?= e($u['nama']) ?></b>
                <br>

                <span class="text-secondary">
                    <?= e([
                        'pengurus' => 'Ustazah',
                        'admin' => 'Admin',
                        'mahasiswa' => 'Mahasiswa'
                    ][$u['role']] ?? $u['role']) ?>
                </span>
            </span>

            <a href="<?= ROOT ?>logout.php"
               class="btn btn-outline-primary btn-sm">
                <i class="bi bi-box-arrow-right"></i> Keluar
            </a>

        </div>

    </header>

    <main class="content">

<?php
}