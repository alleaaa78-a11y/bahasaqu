<?php

require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/header.php';
require_once __DIR__ . '/footer.php';


// ==================================================
// 1. MENU BERDASARKAN ROLE
// ==================================================

function menu_for(string $role): array
{
    // [label, ikon, tautan, peran]. Halaman gabungan memakai tab di dalam halamannya.
    $all = [
        ['Dashboard', 'bi-speedometer2', 'dashboard.php', ['admin', 'pengurus', 'mahasiswa']],

        // Admin: fitur dikelompokkan berdasarkan fungsi agar sidebar ringkas,
        // sementara setiap modul lama tetap tersedia melalui halaman/subhalaman.
        ['Data Pengguna', 'bi-people', 'route.php?m=mahasiswa', ['admin']],
        ['Akademik', 'bi-journal-bookmark', 'route.php?m=kelas', ['admin']],
        ['Kehadiran', 'bi-clipboard-check', 'route.php?m=absensi', ['admin']],
        ['Perizinan', 'bi-envelope-paper', 'route.php?m=perizinan', ['admin']],
        ['Keuangan', 'bi-wallet2', 'route.php?m=kas', ['admin']],
        ['Informasi', 'bi-megaphone', 'route.php?m=pengumuman', ['admin']],
        ['Laporan', 'bi-bar-chart', 'route.php?m=laporan', ['admin', 'pengurus']],
        ['Pengaturan', 'bi-gear', 'route.php?m=pengaturan', ['admin']],
        ['Profil', 'bi-person-circle', 'route.php?m=profil', ['admin']],

        // Ustazah dan mahasiswa
        ['Jadwal', 'bi-calendar-week', 'route.php?m=jadwal', ['pengurus', 'mahasiswa']],
        ['Absensi', 'bi-clipboard-check', 'route.php?m=absensi', ['pengurus', 'mahasiswa']],
        ['Perizinan', 'bi-envelope-paper', 'route.php?m=perizinan', ['pengurus', 'mahasiswa']],
        ['Materi', 'bi-book', 'route.php?m=materi', ['pengurus', 'mahasiswa']],
        ['Tugas', 'bi-pencil-square', 'route.php?m=tugas', ['pengurus', 'mahasiswa']],
        ['Nilai', 'bi-award', 'route.php?m=evaluasi', ['pengurus', 'mahasiswa']],
        ['Kas', 'bi-wallet2', 'route.php?m=kas', ['pengurus']],

        ['Pengumuman', 'bi-megaphone', 'route.php?m=pengumuman', ['admin', 'pengurus', 'mahasiswa']],
        ['Profil', 'bi-person-circle', 'route.php?m=profil', ['pengurus', 'mahasiswa']],
    ];

    return array_values(array_filter($all, fn($m) => in_array($role, $m[3], true)));
}

/**
 * Halaman yang tidak tampil di sidebar tetapi tetap boleh dibuka
 * (tab di dalam halaman gabungan, tujuan form, dan notifikasi lewat ikon lonceng).
 */
function hidden_keys(string $role): array
{
    $h = ['notifikasi'];
    if ($role === 'admin') {
        $h = array_merge($h, [
            'pengurus', 'pengguna', 'jadwal', 'pertemuan', 'rekap', 'profil',
            'absensi', 'perizinan', 'pembayaran', 'kas', 'materi', 'tugas',
            'pengumpulan', 'evaluasi'
        ]);
    }
    if ($role === 'pengurus') {
        $h = array_merge($h, ['pertemuan', 'absensi', 'pengumpulan', 'rekap', 'pembayaran']);
    }
    if ($role === 'mahasiswa') {
        $h = array_merge($h, ['pembayaran']);
    }
    return $h;
}

/** Tab navigasi di dalam halaman gabungan. $tabs = [kunci => [label, ikon]] */
function tabs_nav(array $tabs, string $active): void
{
    echo '<ul class="nav nav-pills mb-3 gap-1">';
    foreach ($tabs as $k => [$label, $icon]) {
        echo '<li class="nav-item"><a class="nav-link' . ($k === $active ? ' active' : '') . '" href="route.php?m=' . e($k) . '">'
            . '<i class="bi ' . e($icon) . '"></i> ' . e($label) . '</a></li>';
    }
    echo '</ul>';
}


// ==================================================
// 2. KARTU STATISTIK DASHBOARD
// ==================================================

function render_stat(
    string $icon,
    string $label,
    $value,
    bool $grad = false
): void {

    echo '
    <div class="col-6 col-xl-3">
        <div class="stat ' . ($grad ? 'grad' : '') . '">

            <i class="bi ' . e($icon) . '"></i>

            <div>
                <small>' . e($label) . '</small>
                <h4>' . e($value) . '</h4>
            </div>

        </div>
    </div>';
}

