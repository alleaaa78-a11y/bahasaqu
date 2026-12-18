
<?php
// Dashboard Admin

define('ROOT', '../');
require __DIR__ . '/../includes/layout.php';

// Mengecek apakah yang masuk adalah admin
$u = require_login(['admin']);
$role = $u['role'];

// Mengambil data kelas dari database
$ids = array_map('intval', array_column(q('SELECT id FROM classes'), 'id'));

[$in, $ip] = in_clause($ids);

$classes = q(
    "SELECT id, kode, nama, bahasa FROM classes
    WHERE id IN ($in) ORDER BY nama",
    $ip
);

// Memanggil file bantuan dashboard
require __DIR__ . '/../includes/dash_helpers.php';

$L = $LANG[$view] ?? null;

// ---------- Bahasa ----------

$teks = [];

// Bahasa Indonesia
$teks['semua'] = [
    'title' => 'Panel Admin',
    'greet' => 'Halo',
    'desc' => 'Kelola akun, kelas, pengumuman, dan laporan dari sini.',
    'add' => 'Tambah pengguna',
    'classes' => 'Kelola kelas & jadwal',
    'announce' => 'Buat pengumuman',
    'report' => 'Rekap & Export Excel',
    'students' => 'Mahasiswa aktif',
    'staff' => 'Ustazah',
    'class' => 'Kelas',
    'locked' => 'Akun terkunci',
    'pending' => 'Izin menunggu',
    'pay' => 'Bukti bayar menunggu',
    'approved' => 'Izin dikonfirmasi',
    'attendance' => 'Kehadiran per kelas',
    'attention' => 'Perlu perhatian',
    'activity' => 'Aktivitas terbaru',
    'schedule' => 'Jadwal terdekat',
    'latestAnn' => 'Pengumuman terbaru',
    'latestPerm' => 'Perizinan terbaru',
    'none' => 'Belum ada data.',
    'allgood' => 'Semua beres.',
    'needClass' => 'mahasiswa belum punya kelas',
    'unlock' => 'Buka kunci di menu Pengguna',
    'setClass' => 'Atur kelasnya di menu Pengguna'
];

// Bahasa Inggris
$teks['inggris'] = [
    'title' => 'Admin Dashboard',
    'greet' => 'Hello',
    'desc' => 'Manage accounts, classes, announcements, and reports from here.',
    'add' => 'Add User',
    'classes' => 'Manage Classes & Schedule',
    'announce' => 'Create Announcement',
    'report' => 'Reports & Export Excel',
    'students' => 'Active Students',
    'staff' => 'Teachers',
    'class' => 'Classes',
    'locked' => 'Locked Accounts',
    'pending' => 'Pending Permissions',
    'pay' => 'Payments Awaiting Review',
    'approved' => 'Confirmed Permissions',
    'attendance' => 'Attendance by Class',
    'attention' => 'Needs Attention',
    'activity' => 'Recent Activity',
    'schedule' => 'Upcoming Schedule',
    'latestAnn' => 'Latest Announcements',
    'latestPerm' => 'Latest Permissions',
    'none' => 'No data available.',
    'allgood' => 'Everything is up to date.',
    'needClass' => 'students are not assigned to a class',
    'unlock' => 'Unlock accounts in User Management',
    'setClass' => 'Assign classes in User Management'
];

// Bahasa Arab
$teks['arab'] = [
    'title' => 'لوحة تحكم المسؤول',
    'greet' => 'مرحباً',
    'desc' => 'إدارة الحسابات والفصول والإعلانات والتقارير من هنا.',
    'add' => 'إضافة مستخدم',
    'classes' => 'إدارة الفصول والجدول',
    'announce' => 'إنشاء إعلان',
    'report' => 'التقارير وتصدير Excel',
    'students' => 'الطلاب النشطون',
    'staff' => 'المعلمات',
    'class' => 'الفصول',
    'locked' => 'الحسابات المقفلة',
    'pending' => 'طلبات الإذن المعلقة',
    'pay' => 'مدفوعات قيد المراجعة',
    'approved' => 'الأذونات المؤكدة',
    'attendance' => 'الحضور حسب الفصل',
    'attention' => 'يحتاج إلى متابعة',
    'activity' => 'النشاط الأخير',
    'schedule' => 'الجدول القادم',
    'latestAnn' => 'أحدث الإعلانات',
    'latestPerm' => 'أحدث طلبات الإذن',
    'none' => 'لا توجد بيانات.',
    'allgood' => 'كل شيء على ما يرام.',
    'needClass' => 'طلاب ليس لديهم فصل',
    'unlock' => 'افتح الحسابات من إدارة المستخدمين',
    'setClass' => 'حدد الفصول من إدارة المستخدمين'
];

// Memilih bahasa
$bahasa = $teks['semua'];

if ($view == 'inggris') {
    $bahasa = $teks['inggris'];
}

if ($view == 'arab') {
    $bahasa = $teks['arab'];
}

// Mengatur tulisan bahasa Arab
$rtl = false;

if ($view == 'arab') {
    $rtl = true;
}

// ---------- Data Statistik ----------

// Menghitung mahasiswa aktif
$mhs = q1(
    "SELECT COUNT(DISTINCT student_id)
    FROM class_members
    WHERE status='aktif' AND class_id IN ($in)",
    $ip
);

// Menghitung jumlah ustazah
$ustazah = q1(
    "SELECT COUNT(DISTINCT staff_id)
    FROM staff_classes
    WHERE class_id IN ($in)",
    $ip
);

// Menghitung akun yang terkunci
$terkunci = q1(
    "SELECT COUNT(*)
    FROM users
    WHERE locked_until IS NOT NULL
    AND locked_until > NOW()"
);

// Menghitung mahasiswa yang belum memiliki kelas
$tanpaKelas = q1(
    "SELECT COUNT(*)
    FROM students st
    JOIN users u ON u.id = st.user_id
    WHERE u.status='aktif'
    AND NOT EXISTS (
        SELECT 1 FROM class_members cm
        WHERE cm.student_id = st.id
        AND cm.status='aktif'
    )"
);

// Menghitung izin yang masih menunggu
$izinMenunggu = q1(
    "SELECT COUNT(*)
    FROM permissions m
    JOIN class_sessions s ON s.id = m.session_id
    WHERE m.status='diajukan'
    AND s.class_id IN ($in)",
    $ip
);

// Menghitung pembayaran yang menunggu konfirmasi
$izinBayar = q1(
    "SELECT COUNT(*)
    FROM payments p
    JOIN permissions m ON m.id = p.permission_id
    JOIN class_sessions s ON s.id = m.session_id
    WHERE p.status='menunggu_konfirmasi'
    AND s.class_id IN ($in)",
    $ip
);

// Menghitung izin yang sudah dikonfirmasi
$izinTerbit = q1(
    "SELECT COUNT(*)
    FROM permissions m
    JOIN class_sessions s ON s.id = m.session_id
    WHERE m.status='dikonfirmasi'
    AND s.class_id IN ($in)",
    $ip
);

// Mengambil data perizinan terbaru
$izinTerbaru = q(
    "SELECT st.nama, m.jenis, m.status, m.tanggal_pengajuan
    FROM permissions m
    JOIN students st ON st.id = m.student_id
    JOIN class_sessions s ON s.id = m.session_id
    WHERE s.class_id IN ($in)
    ORDER BY m.tanggal_pengajuan DESC
    LIMIT 5",
    $ip
);

// ---------- Grafik Kehadiran ----------

$labels = [];
$pct = [];

$dataHadir = q(
    "SELECT c.nama,
    ROUND(100 * SUM(a.status='hadir') / NULLIF(COUNT(a.id),0),1) pct
    FROM classes c
    LEFT JOIN class_sessions s ON s.class_id = c.id
    LEFT JOIN attendances a ON a.session_id = s.id
    WHERE c.id IN ($in)
    GROUP BY c.id, c.nama
    ORDER BY c.nama",
    $ip
);

// Mengambil nama kelas dan persentase kehadiran
foreach ($dataHadir as $r) {
    $labels[] = $r['nama'];
    $pct[] = (float)($r['pct'] ?? 0);
}

// Data grafik
$charts = [
    'cHadir' => [
        'type' => 'bar',
        'data' => [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => '% hadir',
                    'data' => $pct,
                    'backgroundColor' => array_slice(
                        $palette,
                        0,
                        max(1, count($labels))
                    ),
                    'borderRadius' => 8
                ]
            ]
        ],
        'options' => [
            'plugins' => [
                'legend' => [
                    'display' => false
                ]
            ],
            'scales' => [
                'y' => [
                    'min' => 0,
                    'max' => 100
                ]
            ]
        ]
    ]
];

// ---------- Pertemuan Belum Diabsen ----------

$belumAbsen = q(
    "SELECT c.nama
    FROM class_sessions s
    JOIN classes c ON c.id = s.class_id
    WHERE s.tanggal = CURDATE()
    AND s.status <> 'dibatalkan'
    AND s.class_id IN ($in)
    AND NOT EXISTS (
        SELECT 1 FROM attendances a
        WHERE a.session_id = s.id
    )",
    $ip
);

// ---------- Aktivitas Terbaru ----------

$logs = q(
    "SELECT l.aksi, l.created_at, u.username
    FROM activity_logs l
    LEFT JOIN users u ON u.id = l.user_id
    ORDER BY l.id DESC
    LIMIT 6"
);

// ---------- Tampilan Dashboard ----------

page_start($bahasa['title']);
flash_show();

echo '<div class="theme-' . e($theme) . '"';

if ($rtl == true) {
    echo ' dir="rtl" lang="ar"';
}

echo '>';

// Tombol pilihan bahasa
lang_tabs($myLangs, $view, $LANG, true);

// ---------- Bagian Judul ----------

echo '<div class="hero ' . e($theme) . '">';
echo '<div>';

echo '<h3>';
echo e($bahasa['title']);

if ($L) {
    echo ' · ' . e($L['nama']);
}

echo '</h3>';

echo '<p class="hero-sub">';
echo e($bahasa['greet']) . ', ';
echo e($u['nama']) . '. ';
echo e($bahasa['desc']);
echo '</p>';

echo '</div>';
echo '</div>';

// ---------- Tombol Menu ----------

echo '<div class="d-flex flex-wrap gap-2 mb-3">';

// Tombol tambah pengguna
echo '<a class="btn btn-light border btn-sm" href="route.php?m=mahasiswa&tambah=1">';
echo '<i class="bi bi-person-plus text-primary"></i> ';
echo e($bahasa['add']);
echo '</a>';

// Tombol kelas dan jadwal
echo '<a class="btn btn-light border btn-sm" href="route.php?m=kelas">';
echo '<i class="bi bi-calendar-plus text-primary"></i> ';
echo e($bahasa['classes']);
echo '</a>';

// Tombol pengumuman
echo '<a class="btn btn-light border btn-sm" href="route.php?m=pengumuman&tambah=1">';
echo '<i class="bi bi-megaphone text-primary"></i> ';
echo e($bahasa['announce']);
echo '</a>';

// Tombol laporan
echo '<a class="btn btn-light border btn-sm" href="route.php?m=laporan">';
echo '<i class="bi bi-file-earmark-spreadsheet text-success"></i> ';
echo e($bahasa['report']);
echo '</a>';

echo '</div>';

// ---------- Statistik Mahasiswa dan Kelas ----------

echo '<div class="row g-3 mb-3">';

render_stat('bi-people', $bahasa['students'], $mhs, true);

render_stat('bi-person-badge', $bahasa['staff'], $ustazah);

render_stat('bi-journal-bookmark', $bahasa['class'], count($classes));

render_stat('bi-lock', $bahasa['locked'], $terkunci);

echo '</div>';

// ---------- Statistik Perizinan ----------

echo '<div class="row g-3 mb-3">';

render_stat('bi-envelope-paper', $bahasa['pending'], $izinMenunggu);

render_stat('bi-wallet2', $bahasa['pay'], $izinBayar);

render_stat('bi-file-earmark-check', $bahasa['approved'], $izinTerbit);

echo '</div>';

// ---------- Grafik dan Perhatian ----------

echo '<div class="row g-3 mb-3">';

// Grafik kehadiran
panel(
    $bahasa['attendance'],
    '<canvas id="cHadir" height="150"></canvas>',
    'col-lg-6'
);

// Mengambil data yang perlu diperhatikan
$perhatian = [];

// Mengecek akun yang terkunci
if ($terkunci > 0) {
    $perhatian[] = [
        $terkunci . ' ' . $bahasa['locked'],
        $bahasa['unlock'],
        'route.php?m=mahasiswa'
    ];
}

// Mengecek mahasiswa yang belum memiliki kelas
if ($tanpaKelas > 0) {
    $perhatian[] = [
        $tanpaKelas . ' ' . $bahasa['needClass'],
        $bahasa['setClass'],
        'route.php?m=mahasiswa'
    ];
}

// Mengecek pertemuan yang belum diabsen
foreach ($belumAbsen as $b) {
    $perhatian[] = [
        $bahasa['attendance'],
        $b['nama'],
        null
    ];
}

// Menampilkan perhatian
panel(
    $bahasa['attention'],
    items($perhatian, $bahasa['allgood']),
    'col-lg-3'
);

// ---------- Aktivitas Terbaru ----------

$rowsLog = [];

foreach ($logs as $d) {

    $namaUser = 'sistem';

    if (!empty($d['username'])) {
        $namaUser = $d['username'];
    }

    $rowsLog[] = [
        $namaUser . ': ' . $d['aksi'],
        $d['created_at'],
        null
    ];
}

panel(
    $bahasa['activity'],
    items($rowsLog, $bahasa['none']),
    'col-lg-3'
);

echo '</div>';

// ---------- Jadwal Terdekat ----------

echo '<div class="row g-3 mb-3">';

$rowsJadwal = [];

foreach ($next as $d) {

    $namaJadwal = $d['nama'];

    if (!empty($d['topik'])) {
        $namaJadwal = $namaJadwal . ' - ' . $d['topik'];
    }

    $tanggal = tgl($d['tanggal']);
    $jam = substr($d['jam_mulai'], 0, 5);

    $rowsJadwal[] = [
        $namaJadwal,
        $tanggal . ', ' . $jam . ' WIB',
        null
    ];
}

panel(
    $bahasa['schedule'],
    items($rowsJadwal, $bahasa['none']),
    'col-lg-6'
);

// ---------- Pengumuman Terbaru ----------

$rowsAnn = [];

foreach ($ann as $d) {

    $judul = $d['judul'];
    $isi = mb_strimwidth($d['isi'], 0, 80, '...');

    $rowsAnn[] = [
        $judul,
        $isi,
        null
    ];
}

panel(
    $bahasa['latestAnn'],
    items($rowsAnn, $bahasa['none']),
    'col-lg-6'
);

echo '</div>';

// ---------- Perizinan Terbaru ----------

$rowsIzin = [];

foreach ($izinTerbaru as $izinRow) {

    $nama = $izinRow['nama'];
    $jenis = ucfirst($izinRow['jenis']);
    $tanggal = tgl($izinRow['tanggal_pengajuan'], false);
    $status = status_badge($izinRow['status']);

    $rowsIzin[] = [
        $nama . ' · ' . $jenis,
        $tanggal,
        $status
    ];
}

// Menampilkan perizinan terbaru
panel(
    $bahasa['latestPerm'],
    items($rowsIzin, $bahasa['none']),
    'col-12'
);

// Menutup dashboard
dash_end($charts);