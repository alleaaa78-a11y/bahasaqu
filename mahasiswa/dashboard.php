<?php
// Dasbor mahasiswa: ringkas, dengan pengumpulan tugas (unggah file atau tautan) langsung di sini.

define('ROOT', '../');
require __DIR__ . '/../includes/layout.php';
require_once __DIR__ . '/../includes/tugas_form.php';

$u = require_login(['mahasiswa']);
$role = $u['role'];
$uid = (int)$u['id'];
$sid = (int)($u['student_id'] ?? 0);

if ($sid < 1) {
    http_response_code(403);
    exit('Akun mahasiswa belum terhubung dengan data mahasiswa. Hubungi administrator.');
}

$ids = array_map('intval', $u['class_ids'] ?? []);
[$in, $ip] = in_clause($ids);

$classes = q("SELECT id, kode, nama, bahasa FROM classes WHERE id IN ($in) ORDER BY nama", $ip);
$student = q('SELECT nim, nama, kamar FROM students WHERE id=? LIMIT 1', [$sid])[0] ?? null;

require __DIR__ . '/../includes/dash_helpers.php';

$L = $LANG[$view] ?? null;
$kelasTxt = implode(' • ', array_column($classes, 'nama'));

// ---------- Angka ringkas ----------
$att = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alfa' => 0];
foreach (q("SELECT a.status, COUNT(*) n FROM attendances a JOIN class_sessions s ON s.id=a.session_id WHERE a.student_id=? AND s.class_id IN ($in) GROUP BY a.status", array_merge([$sid], $ip)) as $r) {
    $att[$r['status']] = (int)$r['n'];
}
$attTot = array_sum($att);
$attPct = $attTot ? (int)round($att['hadir'] / $attTot * 100) : 0;

$avgNilai = q1("SELECT ROUND(AVG(nilai),1) FROM evaluations WHERE student_id=? AND class_id IN ($in)", array_merge([$sid], $ip));

$belumSelesai = (int)q1(
    "SELECT COUNT(*) FROM assignments a
     WHERE a.class_id IN ($in) AND a.batas_waktu >= NOW()
       AND NOT EXISTS (SELECT 1 FROM submissions x WHERE x.assignment_id=a.id AND x.student_id=?)",
    array_merge($ip, [$sid])
);

$tagihan = (int)q1(
    "SELECT COALESCE(SUM(p.nominal),0) FROM payments p
     JOIN permissions m ON m.id=p.permission_id JOIN class_sessions s ON s.id=m.session_id
     WHERE m.student_id=? AND p.status='menunggu_bayar' AND s.class_id IN ($in)",
    array_merge([$sid], $ip)
);

// ---------- Daftar tugas ----------
$tugas = q(
    "SELECT a.*, c.nama kelas, sb.id sbid, sb.file sbfile, sb.link sblink, sb.teks, sb.nilai, sb.komentar, sb.terlambat
     FROM assignments a
     JOIN classes c ON c.id=a.class_id
     LEFT JOIN submissions sb ON sb.assignment_id=a.id AND sb.student_id=?
     WHERE a.class_id IN ($in)
     ORDER BY (sb.id IS NOT NULL), (a.batas_waktu < NOW()), a.batas_waktu
     LIMIT 6",
    array_merge([$sid], $ip)
);

// ---------- Izin terakhir ----------
$izin = q(
    "SELECT m.id, m.status, m.jenis, s.tanggal FROM permissions m JOIN class_sessions s ON s.id=m.session_id
     WHERE m.student_id=? ORDER BY m.tanggal_pengajuan DESC LIMIT 3",
    [$sid]
);

// ---------- Nilai terbaru ----------
$nilai = q(
    "SELECT e.jenis, e.nilai, e.tanggal, c.bahasa FROM evaluations e JOIN classes c ON c.id=e.class_id
     WHERE e.student_id=? AND e.class_id IN ($in) ORDER BY e.tanggal DESC LIMIT 3",
    array_merge([$sid], $ip)
);

page_start('Dashboard Mahasiswa');
flash_show();
?>
<div class="theme-<?= e($theme) ?> student-dashboard">

    <?php lang_tabs($myLangs, $view, $LANG); ?>

    <section class="student-welcome">
        <div class="student-welcome-copy">
            <span class="student-eyebrow"><i class="bi bi-stars"></i> RUANG BELAJAR BAHASAQU</span>
            <h2>
                <?php if ($L): ?>
                    <span<?= $view === 'arab' ? ' class="ar" dir="rtl" lang="ar"' : '' ?>><?= e($L['sapa']) ?></span>,
                <?php else: ?>
                    Halo,
                <?php endif; ?>
                <?= e($u['nama']) ?>!
            </h2>
            <p>Pantau jadwal, kumpulkan tugas, dan lihat kehadiranmu di sini.</p>
            <div class="student-welcome-meta">
                <span><i class="bi bi-person-vcard"></i> <?= e($student['nim'] ?? '-') ?></span>
                <span><i class="bi bi-translate"></i> <?= e($kelasTxt ?: 'Belum terdaftar di kelas') ?></span>
            </div>
        </div>
        <div class="student-welcome-art"><i class="bi <?= e($L['icon'] ?? 'bi-mortarboard-fill') ?>"></i></div>
    </section>

    <div class="row g-3 student-stat-grid mb-4">
        <?php
        render_stat('bi-percent', 'Kehadiran', $attPct . '%', true);
        render_stat('bi-award', 'Rata-rata nilai', $avgNilai !== null ? $avgNilai : '-');
        render_stat('bi-list-task', 'Tugas belum dikumpulkan', $belumSelesai);
        render_stat('bi-cash-coin', 'Tagihan izin', money($tagihan));
        ?>
    </div>

    <div class="row g-3">

        <!-- TUGAS: unggah file atau tautan -->
        <div class="col-lg-8">
            <div class="cardx" style="height:auto">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="m-0"><i class="bi bi-pencil-square text-primary"></i> Tugas</h6>
                    <a class="student-view-link" href="route.php?m=tugas">Lihat semua</a>
                </div>

                <?php if (!$tugas): ?>
                    <div class="student-empty"><i class="bi bi-emoji-smile"></i><div><b>Belum ada tugas</b><p>Tugas dari ustazah akan muncul di sini.</p></div></div>
                <?php endif; ?>

                <?php $bukaPertama = true; foreach ($tugas as $t):
                    $lewat = strtotime($t['batas_waktu']) < time();
                    $sub = $t['sbid'] ? ['id' => $t['sbid'], 'file' => $t['sbfile'], 'link' => $t['sblink'], 'teks' => $t['teks']] : null;
                    $dinilai = $t['sbid'] && $t['nilai'] !== null;
                    $buka = !$sub && !$lewat && $bukaPertama;
                    if ($buka) $bukaPertama = false;
                ?>
                    <div class="tugas-item">
                        <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
                            <div>
                                <h6><?= e($t['judul']) ?></h6>
                                <div class="meta"><?= e($t['kelas']) ?> · batas <?= e(date('d/m/Y H:i', strtotime($t['batas_waktu']))) ?></div>
                            </div>
                            <div>
                                <?php if ($dinilai): ?>
                                    <?= badge('Nilai ' . $t['nilai'], 'success') ?>
                                <?php elseif ($sub): ?>
                                    <?= badge('Terkirim', 'primary') ?><?= $t['terlambat'] ? ' ' . badge('Terlambat', 'warning') : '' ?>
                                <?php elseif ($lewat): ?>
                                    <?= badge('Lewat batas', 'danger') ?>
                                <?php else: ?>
                                    <?= badge('Belum dikumpulkan', 'secondary') ?>
                                <?php endif; ?>
                            </div>
                        </div>

                        <?php if (!empty($t['deskripsi'])): ?>
                            <div class="small text-secondary mt-1"><?= e(mb_strimwidth($t['deskripsi'], 0, 140, '...')) ?></div>
                        <?php endif; ?>
                        <?php if ($t['komentar']): ?>
                            <div class="small text-success mt-1">Komentar ustazah: <?= e($t['komentar']) ?></div>
                        <?php endif; ?>

                        <div class="mt-2">
                            <?= $t['lampiran'] ? '<a class="btn btn-sm btn-outline-secondary me-1" href="' . ROOT . 'download.php?t=tugas&id=' . (int)$t['id'] . '"><i class="bi bi-download"></i> Lampiran</a>' : '' ?>
                            <?= $sub ? kumpul_ringkas($sub) : '' ?>
                        </div>

                        <?php if (!$dinilai): ?>
                            <details class="mt-2"<?= $buka ? ' open' : '' ?>>
                                <summary class="btn btn-sm btn-primary"><i class="bi bi-upload"></i> <?= $sub ? 'Kirim ulang' : 'Kumpulkan' ?></summary>
                                <?= form_kumpul($t, $sub, 'dashboard', $view) ?>
                            </details>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>

        <!-- SAMPING -->
        <div class="col-lg-4 d-flex flex-column gap-3">

            <?php
            $rowsJadwal = [];
            foreach ($next as $d) {
                $rowsJadwal[] = [
                    $d['nama'] . (!empty($d['topik']) ? ' - ' . $d['topik'] : ''),
                    tgl($d['tanggal']) . ', ' . substr($d['jam_mulai'], 0, 5) . ' WIB',
                    null,
                ];
            }
            ?>
            <div class="cardx" style="height:auto"><h6>Jadwal terdekat</h6><?= items($rowsJadwal, 'Belum ada jadwal.') ?></div>

            <div class="cardx" style="height:auto">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="m-0"><i class="bi bi-calendar2-x text-primary me-1"></i> Tidak bisa berangkat?</h6>
                    <a class="btn btn-sm btn-primary" href="route.php?m=perizinan"><i class="bi bi-envelope-paper"></i> Ajukan izin / sakit</a>
                </div>
                <?php if (!$izin): ?>
                    <small class="text-secondary">Jika tidak dapat mengikuti kelas, ajukan izin atau izin sakit terlebih dahulu. Status pengajuan akan tampil di sini.</small>
                <?php endif; ?>
                <?php foreach ($izin as $z): ?>
                    <div class="item d-flex justify-content-between align-items-center gap-2">
                        <span><?= e(ucfirst($z['jenis'])) ?> · <small><?= e(tgl($z['tanggal'], false)) ?></small></span>
                        <span><?= status_badge($z['status']) ?> <a class="btn btn-sm btn-outline-dark py-0" target="_blank" href="<?= ROOT ?>surat.php?id=<?= (int)$z['id'] ?>" title="Surat izin"><i class="bi bi-printer"></i></a></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php
            $rowsNilai = [];
            foreach ($nilai as $d) {
                $rowsNilai[] = [eval_name($d['jenis'], $d['bahasa']) . ': ' . (int)$d['nilai'], tgl($d['tanggal'], false), null];
            }
            $rowsAnn = [];
            foreach ($ann as $d) {
                $rowsAnn[] = [$d['judul'], mb_strimwidth($d['isi'], 0, 80, '...'), null];
            }
            ?>
            <div class="cardx" style="height:auto"><h6>Nilai terbaru</h6><?= items($rowsNilai, 'Belum ada nilai.') ?></div>
            <div class="cardx" style="height:auto"><h6>Pengumuman</h6><?= items($rowsAnn, 'Belum ada pengumuman.') ?></div>
        </div>
    </div>
<?php
dash_end([]);
