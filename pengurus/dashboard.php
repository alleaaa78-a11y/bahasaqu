<?php
// Dasbor ustazah: ringkas, dan absensi bisa langsung diisi dari sini.

define('ROOT', '../');
require __DIR__ . '/../includes/layout.php';

$u = require_login(['pengurus']);
$role = $u['role'];
$uid = (int)$u['id'];

$ids = array_map('intval', $u['class_ids'] ?? []);
[$in, $ip] = in_clause($ids);

$classes = q("SELECT id, kode, nama, bahasa FROM classes WHERE id IN ($in) ORDER BY nama", $ip);

// Tab bahasa + filter kelas ($classes, $ids, $in, $ip, $view, $theme, $LANG, $roleLabel disiapkan di sini)
require __DIR__ . '/../includes/dash_helpers.php';

$L = $LANG[$view] ?? null;

// ---------- Angka ringkas ----------
$members = (int)q1("SELECT COUNT(DISTINCT student_id) FROM class_members WHERE status='aktif' AND class_id IN ($in)", $ip);

$hadir = (int)q1("SELECT COUNT(*) FROM attendances a JOIN class_sessions s ON s.id=a.session_id WHERE a.status='hadir' AND s.class_id IN ($in)", $ip);
$totAbs = (int)q1("SELECT COUNT(*) FROM attendances a JOIN class_sessions s ON s.id=a.session_id WHERE s.class_id IN ($in)", $ip);
$attPct = $totAbs ? (int)round($hadir / $totAbs * 100) : 0;

$izinBaru = (int)q1("SELECT COUNT(*) FROM permissions m JOIN class_sessions s ON s.id=m.session_id WHERE m.status='diajukan' AND s.class_id IN ($in)", $ip);
$bayarBaru = (int)q1("SELECT COUNT(*) FROM payments p JOIN permissions m ON m.id=p.permission_id JOIN class_sessions s ON s.id=m.session_id WHERE p.status='menunggu_konfirmasi' AND s.class_id IN ($in)", $ip);
$belumNilai = (int)q1("SELECT COUNT(*) FROM submissions sb JOIN assignments a ON a.id=sb.assignment_id WHERE sb.nilai IS NULL AND a.class_id IN ($in)", $ip);
$perluTindakan = $izinBaru + $bayarBaru + $belumNilai;

$saldo = (int)q1("SELECT COALESCE(SUM(CASE WHEN tipe='masuk' THEN nominal ELSE -nominal END),0) FROM cash_transactions WHERE dibatalkan=0 AND class_id IN ($in)", $ip);

// Progres pengumpulan 3 tugas terbaru
$taskProg = q(
    "SELECT a.judul, c.kode,
            (SELECT COUNT(*) FROM submissions x WHERE x.assignment_id=a.id) AS terkumpul,
            (SELECT COUNT(*) FROM class_members m WHERE m.class_id=a.class_id AND m.status='aktif') AS total
     FROM assignments a JOIN classes c ON c.id=a.class_id
     WHERE a.class_id IN ($in) ORDER BY a.batas_waktu DESC LIMIT 3",
    $ip
);

$judul = $L ? 'Dasbor Ustazah ' . $L['nama'] : 'Dasbor Ustazah';

page_start($judul);
flash_show();
echo '<div class="theme-' . e($theme) . '">';
lang_tabs($myLangs, $view, $LANG);

// ---------- Sambutan ----------
echo '<div class="hero ' . e($theme) . '"><div class="d-flex justify-content-between align-items-center gap-3"><div>';
if ($view === 'arab') {
    echo '<div class="hero-ar" dir="rtl" lang="ar">' . e($L['sapa']) . '</div>';
}
echo '<h3>' . ($view === 'arab' || !$L ? '' : e($L['sapa']) . ', ') . e($u['nama']) . '</h3>';
echo '<p class="hero-sub">' . e($judul);
if (!$L && $classes) {
    echo ' · ' . e(implode(' & ', array_column($classes, 'nama')));
}
echo '</p>';
if ($L) {
    echo '<small>' . e($L['tag']) . '</small>';
}
echo '</div>';
if ($L) {
    echo '<i class="bi ' . e($L['icon']) . ' hero-ico"></i>';
}
echo '</div></div>';

// ---------- Angka ringkas ----------
echo '<div class="row g-3 mb-3">';
render_stat('bi-people', 'Mahasiswa aktif', $members, true);
render_stat('bi-percent', 'Kehadiran', $attPct . '%');
render_stat('bi-bell', 'Perlu tindakan', $perluTindakan);
render_stat('bi-wallet2', 'Saldo kas', money($saldo));
echo '</div>';

// ---------- Ringkasan tindakan + pintasan (absensi dikelola di halaman tersendiri) ----------
echo '<div class="row g-3 mb-3"><div class="col-lg-6 d-flex flex-column gap-3">';

// Perlu tindakan
$todo = '';
foreach ([
    ['bi-envelope-paper', 'Izin menunggu persetujuan', $izinBaru, 'route.php?m=perizinan'],
    ['bi-qr-code', 'Pembayaran izin menunggu konfirmasi', $bayarBaru, 'route.php?m=perizinan'],
    ['bi-inbox', 'Tugas belum dinilai', $belumNilai, 'route.php?m=pengumpulan'],
] as [$ico, $txt, $n, $href]) {
    $todo .= '<a class="todo-link" href="' . e($href) . '"><span><i class="bi ' . e($ico) . ' me-2 text-primary"></i>' . e($txt)
        . '</span><span class="badge ' . ($n > 0 ? 'bg-danger' : 'bg-secondary') . '">' . $n . '</span></a>';
}
echo '<div class="cardx" style="height:auto"><h6>Perlu tindakan</h6>' . $todo . '</div>';

// Jalan pintas
echo '<div class="cardx" style="height:auto"><h6>Jalan pintas</h6><div class="d-flex flex-wrap gap-2">';
foreach ([
    ['bi-clipboard-check', 'Kelola Absensi', 'route.php?m=absensi'],
    ['bi-megaphone', 'Pengumuman', 'route.php?m=pengumuman'],
    ['bi-book', 'Materi', 'route.php?m=materi'],
    ['bi-pencil-square', 'Tugas', 'route.php?m=tugas'],
    ['bi-award', 'Nilai', 'route.php?m=evaluasi'],
    ['bi-wallet2', 'Kas', 'route.php?m=kas'],
] as [$ico, $txt, $href]) {
    echo '<a class="btn btn-light border btn-sm" href="' . e($href) . '"><i class="bi ' . e($ico) . ' text-primary"></i> ' . e($txt) . '</a>';
}
echo '</div></div>';
echo '</div><div class="col-lg-6"><div class="cardx h-100" style="height:auto"><h6><i class="bi bi-info-circle text-primary me-2"></i>Aktivitas mengajar</h6><p class="text-secondary mb-2">Absensi tidak diisi dari dashboard. Buka menu <b>Kelola Absensi</b> untuk memilih pertemuan, mengisi kehadiran mahasiswa, dan menyimpan rekap.</p><a class="btn btn-primary btn-sm" href="route.php?m=absensi"><i class="bi bi-clipboard-check me-1"></i> Buka halaman absensi</a></div></div></div>';

// ---------- Bawah: jadwal, tugas, pengumuman ----------
echo '<div class="row g-3 mb-3">';

$rowsJadwal = [];
foreach ($next as $d) {
    $rowsJadwal[] = [
        $d['nama'] . (!empty($d['topik']) ? ' - ' . $d['topik'] : ''),
        tgl($d['tanggal']) . ', ' . substr($d['jam_mulai'], 0, 5) . ' WIB',
        null,
    ];
}
panel('Jadwal terdekat', items($rowsJadwal, 'Belum ada jadwal.'), 'col-lg-4');

$tp = '';
foreach ($taskProg as $d) {
    $persen = $d['total'] > 0 ? (int)round($d['terkumpul'] / $d['total'] * 100) : 0;
    $tp .= bar($d['judul'] . ' (' . $d['kode'] . ') ' . $d['terkumpul'] . '/' . $d['total'], $persen, 'success');
}
panel('Pengumpulan tugas terbaru', $tp ?: '<small class="text-secondary">Belum ada tugas.</small>', 'col-lg-4');

$rowsAnn = [];
foreach ($ann as $d) {
    $rowsAnn[] = [$d['judul'], mb_strimwidth($d['isi'], 0, 80, '...'), null];
}
panel('Pengumuman terbaru', items($rowsAnn, 'Belum ada pengumuman.'), 'col-lg-4');

echo '</div>';

dash_end([]);
