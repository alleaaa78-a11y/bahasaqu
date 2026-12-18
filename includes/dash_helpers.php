<?php

require_once __DIR__ . '/bahasa.php';

// ========================================
// 1. PENGATURAN BAHASA DASHBOARD
// ========================================

// Mengambil bahasa dari kelas
$myLangs = [];

foreach ($classes as $class) {
    if (!in_array($class['bahasa'], $myLangs, true)) {
        $myLangs[] = $class['bahasa'];
    }
}

// Mengambil bahasa dari URL
$view = $_GET['bahasa'] ?? 'semua';

// Admin selalu boleh memilih Semua, Inggris, atau Arab.
// Pengurus dan mahasiswa mengikuti bahasa kelas yang dimiliki.
$bahasaTersedia = $role === 'admin' ? ['inggris', 'arab'] : $myLangs;
if ($role !== 'admin' && count($myLangs) === 1) {
    $view = $myLangs[0];
} elseif ($view !== 'semua' && !in_array($view, $bahasaTersedia, true)) {
    $view = 'semua';
}

// Memfilter kelas berdasarkan bahasa
if ($view !== 'semua') {
    $kelasBaru = [];

    foreach ($classes as $class) {
        if ($class['bahasa'] === $view) {
            $kelasBaru[] = $class;
        }
    }

    $classes = $kelasBaru;
}

// Mengambil ID kelas
$ids = [];

foreach ($classes as $class) {
    $ids[] = (int) $class['id'];
}

// Membuat kondisi pencarian database
list($in, $ip) = in_clause($ids);

// Menentukan tema dashboard
if (isset($LANG[$view]['cls'])) {
    $theme = $LANG[$view]['cls'];
} else {
    $theme = 'all';
}

// Menentukan warna grafik
if (isset($LANG[$view]['pal'])) {
    $palette = $LANG[$view]['pal'];
} else {
    $palette = [
        '#2563EB',
        '#10B981',
        '#F59E0B',
        '#EF4444',
        '#8B5CF6'
    ];
}

// Menentukan nama peran pengguna
if ($role === 'admin') {
    $roleLabel = 'Admin';
} elseif ($role === 'pengurus') {
    $roleLabel = 'Ustazah';
} elseif ($role === 'mahasiswa') {
    $roleLabel = 'Mahasiswa';
} else {
    $roleLabel = ucfirst($role);
}

// ========================================
// 2. TAB PILIHAN BAHASA
// ========================================

function lang_tabs($myLangs, $view, $LANG, bool $showAll = false)
{
    // Admin dapat membuka tampilan Semua, Inggris, atau Arab kapan saja.
    if (!$showAll && count($myLangs) < 2) {
        return;
    }

    // Menyiapkan pilihan tab
    $tabs = [];

    $tabs['semua'] = [
        'Semua',
        'bi-grid'
    ];

    $available = $showAll ? ['inggris', 'arab'] : $myLangs;

    foreach ($available as $language) {
        if (isset($LANG[$language])) {
            $tabs[$language] = [
                $LANG[$language]['nama'],
                $LANG[$language]['icon']
            ];
        }
    }

    echo '<ul class="nav nav-pills lang-tabs mb-3">';

    foreach ($tabs as $key => $data) {
        $label = $data[0];
        $icon = $data[1];

        // Menentukan tab yang sedang dipilih
        $active = ($view === $key) ? 'active' : '';

        echo '<li class="nav-item">';

        echo '<a class="nav-link ' . $active . '"
        href="dashboard.php?bahasa=' . e($key) . '">';

        echo '<i class="bi ' . e($icon) . '"></i> ';
        echo e($label);

        echo '</a>';
        echo '</li>';
    }

    echo '</ul>';
}

// ========================================
// 3. FUNGSI PANEL DASHBOARD
// ========================================

function panel($title, $body, $cls = 'col-lg-4', $right = '')
{
    echo '
    <div class="' . e($cls) . '">
        <div class="cardx">

            <div class="d-flex justify-content-between align-items-center mb-2">

                <h6 class="m-0">' . e($title) . '</h6>

                ' . $right . '

            </div>

            ' . $body . '

        </div>
    </div>';
}

// ========================================
// 4. MENAMPILKAN DAFTAR DATA
// ========================================

function items($rows, $empty = 'Belum ada data.')
{
    // Jika data kosong
    if (empty($rows)) {
        return '<small class="text-secondary">' .
            e($empty) .
            '</small>';
    }

    $html = '';

    foreach ($rows as $row) {
        $title = $row[0];
        $description = $row[1];
        $link = $row[2] ?? '';

        $html .= '<div class="item">';

        // Jika terdapat link
        if (!empty($link)) {
            $html .= '<a class="text-decoration-none fw-semibold" href="' .
                e($link) . '">';

            $html .= e($title);
            $html .= '</a>';
        } else {
            $html .= e($title);
        }

        $html .= '<br>';
        $html .= '<small>' . e($description) . '</small>';
        $html .= '</div>';
    }

    return $html;
}

// ========================================
// 5. MENU CEPAT
// ========================================

function quick($links)
{
    echo '<div class="d-flex flex-wrap gap-2 mb-3">';

    foreach ($links as $link) {
        $icon = $link[0];
        $label = $link[1];
        $url = $link[2];

        echo '
        <a href="' . e($url) . '" class="btn btn-light border btn-sm">

            <i class="bi ' . e($icon) . ' text-primary"></i>

            ' . e($label) . '

        </a>';
    }

    echo '</div>';
}

// ========================================
// 6. MEMBUAT BAR PROGRES
// ========================================

function bar($label, $pct, $color = 'primary')
{
    // Membatasi nilai persentase 0 sampai 100
    $pct = max(0, min(100, $pct));

    return '
    <div class="mb-2">

        <div class="d-flex justify-content-between small">

            <span>' . e($label) . '</span>

            <b>' . $pct . '%</b>

        </div>

        <div class="progress" style="height:8px">

            <div class="progress-bar bg-' . e($color) . '"
            style="width:' . $pct . '%">

            </div>

        </div>

    </div>';
}

// ========================================
// 7. MENGAMBIL JADWAL DAN PENGUMUMAN
// ========================================

// Menyiapkan tempat data
$next = [];
$ann = [];

if (!empty($ids)) {

    // Mengambil jadwal kelas
    $next = q(
        "SELECT s.tanggal, s.jam_mulai, s.topik, c.nama
        FROM class_sessions s
        JOIN classes c ON c.id = s.class_id
        WHERE s.class_id IN ($in)
        AND s.tanggal >= CURDATE()
        AND s.status <> 'dibatalkan'
        ORDER BY s.tanggal, s.jam_mulai
        LIMIT 5",
        $ip
    );

    // Menentukan target pengumuman
    if ($role === 'admin') {
        $targets = [
            'semua',
            'mahasiswa',
            'pengurus'
        ];
    } else {
        $targets = [
            'semua',
            $role
        ];
    }

    // Membuat placeholder untuk target pengumuman
    $targetPlaceholders = implode(
        ',',
        array_fill(0, count($targets), '?')
    );

    // Menggabungkan parameter kelas dan target
    $announcementParams = array_merge($ip, $targets);

    // Mengambil pengumuman
    $ann = q(
        "SELECT judul, isi, created_at
        FROM announcements
        WHERE (class_id IS NULL OR class_id IN ($in))
        AND publish_at <= NOW()
        AND target IN ($targetPlaceholders)
        ORDER BY publish_at DESC
        LIMIT 4",
        $announcementParams
    );

} // PENUTUP IF IDS

// ========================================
// 8. MENUTUP DASHBOARD DAN MENAMPILKAN GRAFIK
// ========================================

function dash_end($charts)
{
    echo '</div>';

    // Memeriksa apakah ada grafik
    if (!empty($charts)) {

        // Memanggil library Chart.js
        echo '<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>';

        echo '<script>';

        // Mengubah data PHP menjadi JSON
        echo 'const charts = ' . json_encode(
            $charts,
            JSON_UNESCAPED_UNICODE |
            JSON_HEX_TAG |
            JSON_HEX_AMP |
            JSON_HEX_APOS |
            JSON_HEX_QUOT
        ) . ';';

        ?>

        // Menampilkan grafik
        for (const id in charts) {

            const canvas = document.getElementById(id);

            if (!canvas) {
                continue;
            }

            const config = charts[id];

            // Mengatur tampilan grafik
            config.options = Object.assign({

                responsive: true,

                plugins: {
                    legend: {
                        position: 'bottom'
                    }
                }

            }, config.options || {});

            // Membuat grafik
            new Chart(canvas, config);
        }

        </script>

        <?php
    }

    // Menutup halaman
    page_end();
}

?>