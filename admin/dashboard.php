<?php
// Dasbor admin: ringkas. Kelola akun, kelas & jadwal, pengumuman, laporan, pengaturan.

define('ROOT', '../');
require __DIR__ . '/../includes/layout.php';

$u = require_login(['admin']);
$role = $u['role'];

$ids = array_map('intval', array_column(q('SELECT id FROM classes'), 'id'));
[$in, $ip] = in_clause($ids);
$classes = q("SELECT id, kode, nama, bahasa FROM classes WHERE id IN ($in) ORDER BY nama", $ip);

require __DIR__ . '/../includes/dash_helpers.php';

$L = $LANG[$view] ?? null;
$teks = [
    'semua' => ['title'=>'Panel Admin','greet'=>'Halo','desc'=>'Kelola akun, kelas, pengumuman, dan laporan dari sini.','add'=>'Tambah pengguna','classes'=>'Kelola kelas & jadwal','announce'=>'Buat pengumuman','report'=>'Rekap & Export Excel','students'=>'Mahasiswa aktif','staff'=>'Ustazah','class'=>'Kelas','locked'=>'Akun terkunci','pending'=>'Izin menunggu','pay'=>'Bukti bayar menunggu','approved'=>'Izin dikonfirmasi','attendance'=>'Kehadiran per kelas','attention'=>'Perlu perhatian','activity'=>'Aktivitas terbaru','schedule'=>'Jadwal terdekat','latestAnn'=>'Pengumuman terbaru','latestPerm'=>'Perizinan terbaru','none'=>'Belum ada data.','allgood'=>'Semua beres.','needClass'=>'mahasiswa belum punya kelas','unlock'=>'Buka kunci di menu Pengguna','setClass'=>'Atur kelasnya di menu Pengguna'],
    'inggris' => ['title'=>'Admin Dashboard','greet'=>'Hello','desc'=>'Manage accounts, classes, announcements, and reports from here.','add'=>'Add User','classes'=>'Manage Classes & Schedule','announce'=>'Create Announcement','report'=>'Reports & Export Excel','students'=>'Active Students','staff'=>'Teachers','class'=>'Classes','locked'=>'Locked Accounts','pending'=>'Pending Permissions','pay'=>'Payments Awaiting Review','approved'=>'Confirmed Permissions','attendance'=>'Attendance by Class','attention'=>'Needs Attention','activity'=>'Recent Activity','schedule'=>'Upcoming Schedule','latestAnn'=>'Latest Announcements','latestPerm'=>'Latest Permissions','none'=>'No data available.','allgood'=>'Everything is up to date.','needClass'=>'students are not assigned to a class','unlock'=>'Unlock accounts in User Management','setClass'=>'Assign classes in User Management'],
    'arab' => ['title'=>'لوحة تحكم المسؤول','greet'=>'مرحباً','desc'=>'إدارة الحسابات والفصول والإعلانات والتقارير من هنا.','add'=>'إضافة مستخدم','classes'=>'إدارة الفصول والجدول','announce'=>'إنشاء إعلان','report'=>'التقارير وتصدير Excel','students'=>'الطلاب النشطون','staff'=>'المعلمات','class'=>'الفصول','locked'=>'الحسابات المقفلة','pending'=>'طلبات الإذن المعلقة','pay'=>'مدفوعات قيد المراجعة','approved'=>'الأذونات المؤكدة','attendance'=>'الحضور حسب الفصل','attention'=>'يحتاج إلى متابعة','activity'=>'النشاط الأخير','schedule'=>'الجدول القادم','latestAnn'=>'أحدث الإعلانات','latestPerm'=>'أحدث طلبات الإذن','none'=>'لا توجد بيانات.','allgood'=>'كل شيء على ما يرام.','needClass'=>'طلاب ليس لديهم فصل','unlock'=>'افتح الحسابات من إدارة المستخدمين','setClass'=>'حدد الفصول من إدارة المستخدمين']
][$view] ?? [];
$tx = fn(string $key): string => $teks[$key] ?? $key;
$rtl = $view === 'arab';

// ---------- Angka ----------
$mhs = (int)q1("SELECT COUNT(DISTINCT student_id) FROM class_members WHERE status='aktif' AND class_id IN ($in)", $ip);
$ustazah = (int)q1("SELECT COUNT(DISTINCT sc.staff_id) FROM staff_classes sc WHERE sc.class_id IN ($in)", $ip);
$terkunci = (int)q1("SELECT COUNT(*) FROM users WHERE locked_until IS NOT NULL AND locked_until > NOW()");
$tanpaKelas = (int)q1("SELECT COUNT(*) FROM students st JOIN users u ON u.id=st.user_id
                       WHERE u.status='aktif' AND NOT EXISTS (SELECT 1 FROM class_members cm WHERE cm.student_id=st.id AND cm.status='aktif')");
$izinMenunggu = (int)q1("SELECT COUNT(*) FROM permissions m JOIN class_sessions s ON s.id=m.session_id
                         WHERE m.status='diajukan' AND s.class_id IN ($in)", $ip);
$izinBayar = (int)q1("SELECT COUNT(*) FROM payments p JOIN permissions m ON m.id=p.permission_id
                      JOIN class_sessions s ON s.id=m.session_id
                      WHERE p.status='menunggu_konfirmasi' AND s.class_id IN ($in)", $ip);
$izinTerbit = (int)q1("SELECT COUNT(*) FROM permissions m JOIN class_sessions s ON s.id=m.session_id
                       WHERE m.status='dikonfirmasi' AND s.class_id IN ($in)", $ip);
$izinTerbaru = q("SELECT st.nama, m.jenis, m.status, m.tanggal_pengajuan
                  FROM permissions m JOIN students st ON st.id=m.student_id
                  JOIN class_sessions s ON s.id=m.session_id
                  WHERE s.class_id IN ($in)
                  ORDER BY m.tanggal_pengajuan DESC LIMIT 5", $ip);

// Kehadiran per kelas (grafik)
$labels = [];
$pct = [];
foreach (q("SELECT c.nama, ROUND(100*SUM(a.status='hadir')/NULLIF(COUNT(a.id),0),1) pct
            FROM classes c
            LEFT JOIN class_sessions s ON s.class_id=c.id
            LEFT JOIN attendances a ON a.session_id=s.id
            WHERE c.id IN ($in) GROUP BY c.id, c.nama ORDER BY c.nama", $ip) as $r) {
    $labels[] = $r['nama'];
    $pct[] = (float)($r['pct'] ?? 0);
}
$charts = ['cHadir' => [
    'type' => 'bar',
    'data' => ['labels' => $labels, 'datasets' => [['label' => '% hadir', 'data' => $pct, 'backgroundColor' => array_slice($palette, 0, max(1, count($labels))), 'borderRadius' => 8]]],
    'options' => ['plugins' => ['legend' => ['display' => false]], 'scales' => ['y' => ['min' => 0, 'max' => 100]]],
]];

// Pertemuan hari ini yang belum diabsen
$belumAbsen = q("SELECT c.nama FROM class_sessions s JOIN classes c ON c.id=s.class_id
                 WHERE s.tanggal=CURDATE() AND s.status<>'dibatalkan' AND s.class_id IN ($in)
                   AND NOT EXISTS (SELECT 1 FROM attendances a WHERE a.session_id=s.id)", $ip);

// Aktivitas terbaru
$logs = q("SELECT l.aksi, l.created_at, u.username FROM activity_logs l LEFT JOIN users u ON u.id=l.user_id ORDER BY l.id DESC LIMIT 6");

page_start($tx('title'));
flash_show();
echo '<div class="theme-' . e($theme) . '"' . ($rtl ? ' dir="rtl" lang="ar"' : '') . '>';
lang_tabs($myLangs, $view, $LANG, true);

echo '<div class="hero ' . e($theme) . '"><div><h3>' . e($tx('title')) . ($L ? ' · ' . e($L['nama']) : '') . '</h3>'
    . '<p class="hero-sub">' . e($tx('greet')) . ', ' . e($u['nama']) . '. ' . e($tx('desc')) . '</p></div></div>';

echo '<div class="d-flex flex-wrap gap-2 mb-3">';
foreach ([
    ['bi-person-plus', $tx('add'), 'route.php?m=mahasiswa&tambah=1'],
    ['bi-calendar-plus', $tx('classes'), 'route.php?m=kelas'],
    ['bi-megaphone', $tx('announce'), 'route.php?m=pengumuman&tambah=1'],
] as [$ico, $txt, $href]) {
    echo '<a class="btn btn-light border btn-sm" href="' . e($href) . '"><i class="bi ' . e($ico) . ' text-primary"></i> ' . e($txt) . '</a>';
}
echo '<a class="btn btn-light border btn-sm" href="route.php?m=laporan"><i class="bi bi-file-earmark-spreadsheet text-success"></i> ' . e($tx('report')) . '</a>';
echo '</div>';

echo '<div class="row g-3 mb-3">';
render_stat('bi-people', $tx('students'), $mhs, true);
render_stat('bi-person-badge', $tx('staff'), $ustazah);
render_stat('bi-journal-bookmark', $tx('class'), count($classes));
render_stat('bi-lock', $tx('locked'), $terkunci);
echo '</div>';

echo '<div class="row g-3 mb-3">';
render_stat('bi-envelope-paper', $tx('pending'), $izinMenunggu);
render_stat('bi-wallet2', $tx('pay'), $izinBayar);
render_stat('bi-file-earmark-check', $tx('approved'), $izinTerbit);
echo '</div>';

echo '<div class="row g-3 mb-3">';
panel($tx('attendance'), '<canvas id="cHadir" height="150"></canvas>', 'col-lg-6');

$perhatian = [];
if ($terkunci) $perhatian[] = [$terkunci . ' ' . $tx('locked'), $tx('unlock'), 'route.php?m=mahasiswa'];
if ($tanpaKelas) $perhatian[] = [$tanpaKelas . ' ' . $tx('needClass'), $tx('setClass'), 'route.php?m=mahasiswa'];
foreach ($belumAbsen as $b) {
    $perhatian[] = [$tx('attendance'), $b['nama'], null];
}
panel($tx('attention'), items($perhatian, $tx('allgood')), 'col-lg-3');

$rowsLog = [];
foreach ($logs as $d) {
    $rowsLog[] = [($d['username'] ?? 'sistem') . ': ' . $d['aksi'], $d['created_at'], null];
}
panel($tx('activity'), items($rowsLog, $tx('none')), 'col-lg-3');
echo '</div>';

echo '<div class="row g-3 mb-3">';
$rowsJadwal = [];
foreach ($next as $d) {
    $rowsJadwal[] = [$d['nama'] . (!empty($d['topik']) ? ' - ' . $d['topik'] : ''), tgl($d['tanggal']) . ', ' . substr($d['jam_mulai'], 0, 5) . ' WIB', null];
}
panel($tx('schedule'), items($rowsJadwal, $tx('none')), 'col-lg-6');
$rowsAnn = [];
foreach ($ann as $d) {
    $rowsAnn[] = [$d['judul'], mb_strimwidth($d['isi'], 0, 80, '...'), null];
}
panel($tx('latestAnn'), items($rowsAnn, $tx('none')), 'col-lg-6');
echo '</div>';

$rowsIzin = [];
foreach ($izinTerbaru as $izinRow) {
    $rowsIzin[] = [
        $izinRow['nama'] . ' · ' . ucfirst($izinRow['jenis']),
        tgl($izinRow['tanggal_pengajuan'], false),
        status_badge($izinRow['status'])
    ];
}
panel($tx('latestPerm'), items($rowsIzin, $tx('none')), 'col-12');

dash_end($charts);
