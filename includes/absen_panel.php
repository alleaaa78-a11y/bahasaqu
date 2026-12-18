<?php
// Panel absensi langsung untuk dasbor ustazah: pilih pertemuan, tandai hadir/izin/sakit/alfa, simpan.
require_once __DIR__ . '/helpers.php';

function absen_panel(array $classes, string $bahasa = ''): void
{
    $ids = array_map(fn($c) => (int)$c['id'], $classes);
    echo '<div class="cardx absen-card">';

    if (!$ids) {
        echo '<h6>Absensi</h6><small class="text-secondary">Kamu belum ditugaskan ke kelas mana pun. Hubungi admin.</small></div>';
        return;
    }

    [$in, $ip] = in_clause($ids);
    $today = date('Y-m-d');

    // Pertemuan hari ini dan 14 hari terakhir
    $sessions = q(
        "SELECT s.id, s.class_id, s.tanggal, s.jam_mulai, c.nama
         FROM class_sessions s
         JOIN classes c ON c.id = s.class_id
         WHERE s.class_id IN ($in)
           AND s.status <> 'dibatalkan'
           AND s.tanggal <= CURDATE()
           AND s.tanggal >= DATE_SUB(CURDATE(), INTERVAL 90 DAY)
         ORDER BY s.tanggal DESC, c.nama",
        $ip
    );

    $punyaHariIni = [];
    foreach ($sessions as $s) {
        if ($s['tanggal'] === $today) {
            $punyaHariIni[(int)$s['class_id']] = true;
        }
    }

    // Pertemuan yang dipilih: pilihan pengguna, kalau tidak ada maka hari ini, kalau tidak ada maka yang terbaru
    $pick = (int)($_GET['sesi'] ?? 0);
    $cur = null;
    foreach ($sessions as $s) {
        if ((int)$s['id'] === $pick) {
            $cur = $s;
        }
    }
    if (!$cur) {
        foreach ($sessions as $s) {
            if ($s['tanggal'] === $today) {
                $cur = $s;
                break;
            }
        }
    }
    $cur = $cur ?? ($sessions[0] ?? null);

    // Judul + pemilih pertemuan
    echo '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">';
    echo '<h6 class="m-0"><i class="bi bi-clipboard-check text-primary"></i> Absensi langsung</h6>';
    if ($sessions) {
        echo '<form method="get" class="d-flex">';
        if ($bahasa !== '' && $bahasa !== 'semua') {
            echo '<input type="hidden" name="bahasa" value="' . e($bahasa) . '">';
        }
        echo '<select name="sesi" class="form-select form-select-sm" onchange="this.form.submit()">';
        foreach ($sessions as $s) {
            $label = ($s['tanggal'] === $today ? 'Hari ini' : tgl($s['tanggal'])) . ' · ' . $s['nama'];
            echo '<option value="' . (int)$s['id'] . '"' . ($cur && (int)$cur['id'] === (int)$s['id'] ? ' selected' : '') . '>' . e($label) . '</option>';
        }
        echo '</select></form>';
    }
    echo '</div>';

    // Tombol mulai pertemuan hari ini untuk kelas yang belum punya
    $belum = array_filter($classes, fn($c) => empty($punyaHariIni[(int)$c['id']]));
    if ($belum) {
        echo '<div class="absen-mulai mb-3"><small class="text-secondary me-2">Belum ada pertemuan hari ini:</small>';
        foreach ($belum as $c) {
            echo '<form method="post" action="route.php?m=absensi" class="d-inline">' . csrf_field()
                . '<input type="hidden" name="aksi" value="mulai_hari_ini"><input type="hidden" name="kelas" value="' . (int)$c['id'] . '">'
                . '<input type="hidden" name="kembali" value="dashboard"><input type="hidden" name="kembali_q" value="' . e($bahasa) . '">'
                . '<button class="btn btn-sm btn-outline-primary me-1"><i class="bi bi-play-circle"></i> Mulai ' . e(str_replace('Kelas ', '', $c['nama'])) . '</button></form>';
        }
        echo '</div>';
    }

    if (!$cur) {
        echo '<div class="student-empty"><i class="bi bi-calendar-x"></i><div><b>Belum ada pertemuan</b><p>Tekan tombol "Mulai" di atas untuk membuka pertemuan hari ini, lalu langsung absen.</p></div></div></div>';
        return;
    }

    $rows = q(
        "SELECT st.id, st.nim, st.nama, st.kamar, a.status, a.sumber
         FROM class_members cm
         JOIN students st ON st.id = cm.student_id
         LEFT JOIN attendances a ON a.session_id = ? AND a.student_id = st.id
         WHERE cm.class_id = ? AND cm.status = 'aktif'
         ORDER BY st.nama",
        [(int)$cur['id'], (int)$cur['class_id']]
    );

    if (!$rows) {
        echo '<small class="text-secondary">Kelas ini belum punya anggota aktif.</small></div>';
        return;
    }

    $opsi = ['hadir' => ['H', 'Hadir', 'success'], 'izin' => ['I', 'Izin', 'info'], 'sakit' => ['S', 'Sakit', 'warning'], 'alfa' => ['A', 'Alfa', 'danger']];

    echo '<form method="post" action="route.php?m=absensi" id="absenForm">' . csrf_field()
        . '<input type="hidden" name="aksi" value="simpan_absen"><input type="hidden" name="sesi" value="' . (int)$cur['id'] . '">'
        . '<input type="hidden" name="kembali" value="dashboard"><input type="hidden" name="kembali_q" value="' . e($bahasa) . '">';

    echo '<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">'
        . '<div class="small text-secondary"><b>' . e($cur['nama']) . '</b> · ' . e(tgl($cur['tanggal'])) . ' · ' . e(substr($cur['jam_mulai'], 0, 5)) . ' WIB</div>'
        . '<div class="d-flex flex-wrap gap-2 align-items-center">'
        . '<span class="absen-count small text-secondary" id="absenCount" aria-live="polite"></span>'
        . '<button type="button" class="btn btn-success absen-all" id="semuaHadir"><i class="bi bi-check2-all"></i> Semua hadir</button>'
        . '</div></div>';

    echo '<div class="absen-list">';
    foreach ($rows as $r) {
        $cek = $r['status'] ?? '';
        echo '<div class="absen-row"><div class="absen-nama"><b>' . e($r['nama']) . '</b><small>' . e($r['nim']) . ($r['kamar'] ? ' · Kamar ' . e($r['kamar']) : '')
            . (($r['sumber'] ?? '') === 'izin_otomatis' ? ' · <span class="text-success">izin disetujui</span>' : '') . '</small></div><div class="absen-pilih" role="group" aria-label="Status kehadiran">';
        foreach ($opsi as $v => [$huruf, $label, $warna]) {
            $idEl = 'a' . (int)$r['id'] . '_' . $v;
            echo '<input type="radio" class="btn-check" name="status[' . (int)$r['id'] . ']" id="' . $idEl . '" value="' . $v . '"' . ($cek === $v ? ' checked' : '') . '>'
                . '<label class="btn btn-outline-' . $warna . ' absen-option" for="' . $idEl . '" title="' . $label . '">' . $label . '</label>';
        }
        echo '</div></div>';
    }
    echo '</div>';

    echo '<div class="d-flex justify-content-between align-items-center mt-3"><small class="text-secondary">H = Hadir · I = Izin · S = Sakit · A = Alfa</small>'
        . '<button class="btn btn-primary absen-save" id="simpanAbsen"><i class="bi bi-save"></i> Simpan absensi</button></div></form>';

    echo '<script>(function(){var f=document.getElementById("absenForm");if(!f)return;var c=document.getElementById("absenCount"),save=document.getElementById("simpanAbsen");'
        . 'function hitung(){var n={hadir:0,izin:0,sakit:0,alfa:0},total=f.querySelectorAll(".absen-row").length,terpilih=0;'
        . 'f.querySelectorAll("input[type=radio]:checked").forEach(function(r){n[r.value]++;terpilih++;});'
        . 'c.textContent="Terpilih "+terpilih+"/"+total+" · Hadir "+n.hadir+" · Izin "+n.izin+" · Sakit "+n.sakit+" · Alfa "+n.alfa;'
        . 'if(save){save.disabled=terpilih!==total;save.classList.toggle("opacity-50",terpilih!==total);}}'
        . 'var all=document.getElementById("semuaHadir");if(all)all.addEventListener("click",function(){f.querySelectorAll("input[value=hadir]").forEach(function(r){r.checked=true;});hitung();});'
        . 'f.addEventListener("change",hitung);hitung();})();</script>';
    echo '</div>';
}
