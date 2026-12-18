<?php
// Aksi dan tampilan tiap modul menu. Dipanggil dari includes/pages.php.

require_once __DIR__ . '/tugas_form.php';

// ==================================================
// 1. FUNGSI BANTU BISNIS
// ==================================================

function izin_fee(string $jenis, string $tanggal): ?array
{
    if ($jenis === 'sakit') {
        $kode = 'sakit';
    } else {
        $d = (int)(new DateTime('today'))->diff(new DateTime($tanggal))->format('%r%a');
        if ($d >= 2) $kode = 'izin_h2';
        elseif ($d === 1) $kode = 'izin_h1';
        else return null; // Hari H atau sudah lewat: ditolak
    }
    return [$kode, (int)q1('SELECT nominal FROM permission_fees WHERE kode=?', [$kode])];
}

function perm_row(int $id): array
{
    $r = q('SELECT m.*, s.class_id, s.tanggal, st.user_id suid, st.nama snama
            FROM permissions m
            JOIN class_sessions s ON s.id=m.session_id
            JOIN students st ON st.id=m.student_id WHERE m.id=?', [$id])[0] ?? null;
    if (!$r || !can_class((int)$r['class_id'])) throw new RuntimeException('Data izin tidak ditemukan.');
    return $r;
}

function random_pw(): string
{
    return 'Bq' . random_int(100000, 999999);
}

function role_label(string $r): string
{
    $labels = [
        'admin' => 'Admin',
        'pengurus' => 'Ustazah',
        'mahasiswa' => 'Mahasiswa'
    ];

    return $labels[$r] ?? $r;
}

function friendly_error(Throwable $ex): string
{
    if (!($ex instanceof PDOException) && $ex instanceof RuntimeException) return $ex->getMessage();
    if ($ex instanceof PDOException) {
        $code = (int)($ex->errorInfo[1] ?? 0);
        if ($code === 1062) return 'Data sudah ada (duplikat). Periksa NIM, username, atau tanggal.';
        if ($code === 1451) return 'Data tidak dapat dihapus karena masih dipakai data lain.';
        if ($code === 3819 || $code === 4025) return 'Nilai yang dimasukkan di luar batas yang diizinkan.';
        error_log('BAHASAQU DB: ' . $ex->getMessage());
        return 'Terjadi kesalahan database. Periksa isian lalu coba lagi.';
    }
    error_log('BAHASAQU: ' . $ex->getMessage());
    return 'Terjadi kesalahan. Coba lagi.';
}

function classes_checkboxes(array $selected = []): string
{
    global $classOpts;
    $h = '';
    foreach ($classOpts as $id => $n) {
        $h .= '<div class="form-check form-check-inline"><input class="form-check-input" type="checkbox" name="kelas[]" value="' . (int)$id . '" id="k' . (int)$id . '"'
            . (in_array((int)$id, $selected, true) ? ' checked' : '') . '><label class="form-check-label" for="k' . (int)$id . '">' . e($n) . '</label></div>';
    }
    return $h;
}

function posted_classes(): array
{
    global $classOpts;
    return array_values(array_filter(array_map('intval', (array)($_POST['kelas'] ?? [])), fn($c) => isset($classOpts[$c])));
}

// ==================================================
// 2. PEMROSES AKSI (POST)
// ==================================================

function handle_post(string $key): void
{
    global $editable, $u, $role, $uid, $sid, $ids, $in, $ip, $inAll, $ipAll;
    $aksi = post_val('aksi');
    $isStaff = in_array($role, ['admin', 'pengurus'], true);
    $pdo = db();

    switch ($key . '.' . $aksi) {

        // ---------- Akun mahasiswa ----------
        case 'mahasiswa.simpan':
            if ($role !== 'admin') throw new RuntimeException('Tidak berwenang.');
            $id = (int)($_POST['id'] ?? 0);
            $f = collect_fields($editable['mahasiswa']);
            $kelas = posted_classes();
            $pdo->beginTransaction();
            try {
                if ($id) {
                    editable_row('mahasiswa', $id);
                    $set = implode(',', array_map(fn($c) => "$c=?", array_keys($f)));
                    q("UPDATE students SET $set WHERE id=?", array_merge(array_values($f), [$id]));
                    q('UPDATE users SET username=? WHERE id=(SELECT user_id FROM students WHERE id=?)', [$f['nim'], $id]);
                } else {
                    $pw = $_POST['password'] ?? '';
                    if (($m = pw_error($pw)) !== null) throw new RuntimeException($m);
                    q("INSERT INTO users (username,password_hash,role,status) VALUES (?,?,'mahasiswa','aktif')", [$f['nim'], password_hash($pw, PASSWORD_DEFAULT)]);
                    $newUser = (int)$pdo->lastInsertId();
                    $cols = implode(',', array_keys($f));
                    q("INSERT INTO students (user_id,$cols) VALUES (?," . implode(',', array_fill(0, count($f), '?')) . ')', array_merge([$newUser], array_values($f)));
                    $id = (int)$pdo->lastInsertId();
                }
                q("UPDATE class_members SET status='keluar' WHERE student_id=?", [$id]);
                foreach ($kelas as $c) {
                    q("INSERT INTO class_members (student_id,class_id,status,joined_at) VALUES (?,?,'aktif',CURDATE())
                       ON DUPLICATE KEY UPDATE status='aktif'", [$id, $c]);
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            log_activity('simpan_mahasiswa', "id=$id");
            flash('success', 'Data mahasiswa disimpan.');
            return;

        case 'pengurus.simpan':
            if ($role !== 'admin') throw new RuntimeException('Tidak berwenang.');
            $id = (int)($_POST['id'] ?? 0);
            $f = collect_fields($editable['pengurus']);
            $kelas = posted_classes();
            $pdo->beginTransaction();
            try {
                if ($id) {
                    editable_row('pengurus', $id);
                    q('UPDATE staff SET nama=?, kontak=? WHERE id=?', [$f['nama'], $f['kontak'], $id]);
                } else {
                    $un = post_val('username');
                    $pw = $_POST['password'] ?? '';
                    if (!preg_match('/^[A-Za-z0-9_.]{4,30}$/', $un)) throw new RuntimeException('Username 4-30 karakter (huruf, angka, titik, garis bawah).');
                    if (($m = pw_error($pw)) !== null) throw new RuntimeException($m);
                    q("INSERT INTO users (username,password_hash,role,status) VALUES (?,?,'pengurus','aktif')", [$un, password_hash($pw, PASSWORD_DEFAULT)]);
                    $newUser = (int)$pdo->lastInsertId();
                    q('INSERT INTO staff (user_id,nama,kontak) VALUES (?,?,?)', [$newUser, $f['nama'], $f['kontak']]);
                    $id = (int)$pdo->lastInsertId();
                }
                q('DELETE FROM staff_classes WHERE staff_id=?', [$id]);
                foreach ($kelas as $c) q('INSERT INTO staff_classes (staff_id,class_id) VALUES (?,?)', [$id, $c]);
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            log_activity('simpan_pengurus', "id=$id");
            flash('success', 'Data ustazah disimpan.');
            return;

        case 'mahasiswa.hapus':
        case 'pengurus.hapus':
        case 'pengguna.hapus':
            if ($role !== 'admin') throw new RuntimeException('Tidak berwenang.');
            $id = (int)($_POST['id'] ?? 0);
            $usr = $key === 'pengguna'
                ? (q('SELECT id,role FROM users WHERE id=?', [$id])[0] ?? null)
                : (q('SELECT u.id,u.role FROM users u JOIN ' . ($key === 'mahasiswa' ? 'students' : 'staff') . ' t ON t.user_id=u.id WHERE t.id=?', [$id])[0] ?? null);
            if (!$usr) throw new RuntimeException('Akun tidak ditemukan.');
            if ((int)$usr['id'] === (int)$uid) throw new RuntimeException('Akun yang sedang dipakai tidak dapat dihapus.');
            if ($usr['role'] === 'admin' && (int)q1("SELECT COUNT(*) FROM users WHERE role='admin'") < 2) throw new RuntimeException('Admin terakhir tidak boleh dihapus.');
            if (user_history($usr) > 0) throw new RuntimeException('Akun ini sudah punya riwayat data. Nonaktifkan saja agar riwayat tetap utuh.');
            q('DELETE FROM users WHERE id=?', [$usr['id']]);
            log_activity('hapus_akun', 'user=' . $usr['id']);
            flash('success', 'Akun dihapus.');
            return;

        case 'mahasiswa.reset_pw':
        case 'pengurus.reset_pw':
        case 'pengguna.reset_pw':
        case 'mahasiswa.status':
        case 'pengurus.status':
        case 'pengguna.status':
        case 'mahasiswa.buka_kunci':
        case 'pengurus.buka_kunci':
        case 'pengguna.buka_kunci':
            if ($role !== 'admin') throw new RuntimeException('Tidak berwenang.');
            $id = (int)($_POST['id'] ?? 0);
            $userId = $key === 'pengguna'
                ? $id
                : (int)q1('SELECT user_id FROM ' . ($key === 'mahasiswa' ? 'students' : 'staff') . ' WHERE id=?', [$id]);
            $usr = q('SELECT id,username,status FROM users WHERE id=?', [$userId])[0] ?? null;
            if (!$usr) throw new RuntimeException('Akun tidak ditemukan.');
            if ($aksi === 'reset_pw') {
                $pw = (string)($_POST['new_password'] ?? '');
                $confirm = (string)($_POST['confirm_password'] ?? '');
                if (($m = pw_error($pw)) !== null) throw new RuntimeException($m);
                if (!hash_equals($pw, $confirm)) throw new RuntimeException('Konfirmasi password tidak sama.');
                q('UPDATE users SET password_hash=?, failed_attempts=0, locked_until=NULL WHERE id=?', [password_hash($pw, PASSWORD_DEFAULT), $userId]);
                flash('success', 'Password akun berhasil diperbarui sesuai password yang kamu buat.');
            } elseif ($aksi === 'buka_kunci') {
                q('UPDATE users SET failed_attempts=0, locked_until=NULL WHERE id=?', [$userId]);
                flash('success', 'Akun dibuka kuncinya.');
            } else {
                if ($userId === (int)$uid) throw new RuntimeException('Akun yang sedang dipakai tidak dapat dinonaktifkan.');
                $new = $usr['status'] === 'aktif' ? 'nonaktif' : 'aktif';
                q('UPDATE users SET status=? WHERE id=?', [$new, $userId]);
                if ($key === 'mahasiswa') q('UPDATE students SET status=? WHERE user_id=?', [$new, $userId]);
                flash('success', "Akun {$usr['username']} sekarang $new.");
            }
            log_activity($aksi, 'user=' . $userId);
            return;

        // ---------- Jadwal dan pertemuan ----------
        case 'jadwal.buat_pertemuan':
            if ($role !== 'admin') throw new RuntimeException('Tidak berwenang.');
            $n = 0;
            foreach (q('SELECT * FROM schedules WHERE aktif=1') as $s) {
                for ($d = 0; $d < 28; $d++) {
                    $t = new DateTime("today +$d day");
                    if ((int)$t->format('N') !== (int)$s['hari']) continue;
                    $st = $pdo->prepare('INSERT IGNORE INTO class_sessions (class_id,schedule_id,tanggal,jam_mulai,jam_selesai,tempat,pengajar) VALUES (?,?,?,?,?,?,?)');
                    $st->execute([$s['class_id'], $s['id'], $t->format('Y-m-d'), $s['jam_mulai'], $s['jam_selesai'], $s['tempat'], $s['pengajar']]);
                    $n += $st->rowCount();
                }
            }
            flash('success', "$n pertemuan baru dibuat untuk 4 minggu ke depan.");
            return;

        // ---------- Absensi ----------
        case 'absensi.simpan_absen':
            if (!$isStaff) throw new RuntimeException('Tidak berwenang.');
            $sesi = (int)($_POST['sesi'] ?? 0);
            $session = q("SELECT id,class_id,tanggal,status FROM class_sessions WHERE id=? LIMIT 1", [$sesi])[0] ?? null;
            if (!$session || !can_class((int)$session['class_id'])) throw new RuntimeException('Pertemuan tidak valid atau bukan kelas yang menjadi tanggung jawabmu.');
            if ($session['status'] === 'dibatalkan' || $session['tanggal'] > date('Y-m-d')) {
                throw new RuntimeException('Absensi hanya dapat diisi untuk pertemuan yang tidak dibatalkan dan tanggalnya sudah tiba.');
            }
            $cid = (int)$session['class_id'];
            $roster = q("SELECT st.id FROM class_members cm JOIN students st ON st.id=cm.student_id
                         WHERE cm.class_id=? AND cm.status='aktif'", [$cid]);
            if (!$roster) throw new RuntimeException('Belum ada mahasiswa aktif di kelas ini.');
            $posted = (array)($_POST['status'] ?? []);
            foreach ($roster as $member) {
                $studentId = (int)$member['id'];
                $status = $posted[$studentId] ?? '';
                if (!in_array($status, ['hadir', 'izin', 'sakit', 'alfa'], true)) {
                    throw new RuntimeException('Absensi belum lengkap. Pilih status untuk setiap mahasiswa sebelum menyimpan.');
                }
            }
            $pdo->beginTransaction();
            try {
                foreach ($roster as $member) {
                    $studentId = (int)$member['id'];
                    set_attendance($sesi, $studentId, $posted[$studentId], $role, (int)$uid);
                }
                q("UPDATE class_sessions SET status='selesai' WHERE id=? AND status IN ('terjadwal','berlangsung') AND tanggal<=CURDATE()", [$sesi]);
                $pdo->commit();
            } catch (Throwable $ex) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                throw $ex;
            }
            $n = count($roster);
            log_activity('absensi', "sesi=$sesi n=$n");
            flash('success', "Absensi $n mahasiswa berhasil disimpan.");
            return;

        case 'absensi.mulai_hari_ini':
            if (!$isStaff) throw new RuntimeException('Tidak berwenang.');
            $cid = (int)($_POST['kelas'] ?? 0);
            if (!$cid || !can_class($cid)) throw new RuntimeException('Kelas tidak valid.');
            $ada = q('SELECT id,status FROM class_sessions WHERE class_id=? AND tanggal=CURDATE()', [$cid])[0] ?? null;
            if ($ada) {
                if ($ada['status'] === 'dibatalkan') {
                    q("UPDATE class_sessions SET status='berlangsung' WHERE id=?", [$ada['id']]);
                    flash('success', 'Pertemuan hari ini dibuka kembali. Silakan absen.');
                } else {
                    flash('info', 'Pertemuan hari ini sudah ada.');
                }
                return;
            }
            $jd = q('SELECT * FROM schedules WHERE class_id=? AND hari=? AND aktif=1 LIMIT 1', [$cid, (int)date('N')])[0] ?? null;
            q("INSERT INTO class_sessions (class_id,schedule_id,tanggal,jam_mulai,jam_selesai,tempat,pengajar,status) VALUES (?,?,CURDATE(),?,?,?,?,'berlangsung')",
                [$cid, $jd['id'] ?? null, $jd['jam_mulai'] ?? date('H:i:00'), $jd['jam_selesai'] ?? null, $jd['tempat'] ?? null, $jd['pengajar'] ?? null]);
            log_activity('mulai_pertemuan', "kelas=$cid");
            flash('success', 'Pertemuan hari ini dimulai. Silakan absen.');
            return;

        // ---------- Perizinan ----------
        case 'perizinan.ajukan':
            if ($role !== 'mahasiswa') throw new RuntimeException('Hanya mahasiswa yang dapat mengajukan izin.');
            $sesi = (int)($_POST['sesi'] ?? 0);
            $jenis = post_val('jenis');
            $alasan = post_val('alasan');
            if (!in_array($jenis, ['izin', 'sakit'], true)) throw new RuntimeException('Jenis izin tidak valid.');
            if ($alasan === '') throw new RuntimeException('Alasan wajib diisi.');
            $s = q("SELECT * FROM class_sessions WHERE id=? AND status='terjadwal' AND TIMESTAMP(tanggal,jam_mulai) > NOW()", [$sesi])[0] ?? null;
            if (!$s || !can_class((int)$s['class_id'])) throw new RuntimeException('Pertemuan tidak tersedia untuk izin.');
            $fee = izin_fee($jenis, $s['tanggal']);
            if ($fee === null) throw new RuntimeException('Izin pada Hari H tidak dapat diajukan. Izin berbayar minimal H-1; izin sakit tetap dapat diajukan.');
            $bukti = simpan_upload('bukti', 'bukti', ['jpg', 'jpeg', 'png', 'pdf']);
            if (!$bukti) throw new RuntimeException('Bukti surat wajib diunggah.');
            q('INSERT INTO permissions (session_id,student_id,jenis,alasan,bukti,biaya_terkunci,tanggal_pengajuan,status) VALUES (?,?,?,?,?,?,NOW(),?)',
                [$sesi, $sid, $jenis, $alasan, $bukti, $fee[1], 'diajukan']);
            foreach (class_staff_users((int)$s['class_id']) as $su) notify($su, 'Pengajuan izin baru', $u['nama'] . ' mengajukan ' . $jenis . ' untuk ' . tgl($s['tanggal']), 'route.php?m=perizinan');
            log_activity('ajukan_izin', "sesi=$sesi");
            flash('success', 'Pengajuan izin terkirim. Biaya: ' . money($fee[1]) . '.');
            return;

        case 'perizinan.ubah':
            if ($role !== 'mahasiswa') throw new RuntimeException('Hanya mahasiswa yang dapat mengubah pengajuan sendiri.');
            $id = (int)($_POST['id'] ?? 0);
            $izin = q("SELECT m.*, s.tanggal, s.jam_mulai, s.class_id
                       FROM permissions m JOIN class_sessions s ON s.id=m.session_id
                       WHERE m.id=? AND m.student_id=?", [$id, $sid])[0] ?? null;
            if (!$izin) throw new RuntimeException('Pengajuan izin tidak ditemukan.');
            if (!in_array($izin['status'], ['diajukan', 'ditolak'], true)) {
                throw new RuntimeException('Pengajuan hanya bisa diubah sebelum disetujui atau dibayar.');
            }
            if (strtotime($izin['tanggal'] . ' ' . $izin['jam_mulai']) <= time()) {
                throw new RuntimeException('Pengajuan tidak bisa diubah karena pertemuan sudah dimulai.');
            }
            $jenis = post_val('jenis');
            $alasan = post_val('alasan');
            if (!in_array($jenis, ['izin', 'sakit'], true)) throw new RuntimeException('Jenis izin tidak valid.');
            if ($alasan === '') throw new RuntimeException('Alasan wajib diisi.');
            $fee = izin_fee($jenis, $izin['tanggal']);
            if ($fee === null) throw new RuntimeException('Izin pada Hari H tidak dapat diajukan.');
            $bukti = simpan_upload('bukti', 'bukti', ['jpg', 'jpeg', 'png', 'pdf']);
            if (!$bukti && empty($izin['bukti'])) throw new RuntimeException('Bukti surat wajib diunggah.');
            q("UPDATE permissions
               SET jenis=?, alasan=?, bukti=COALESCE(?,bukti), biaya_terkunci=?,
                   status='diajukan', alasan_tolak=NULL, tanggal_pengajuan=NOW()
               WHERE id=? AND student_id=?", [$jenis, $alasan, $bukti, $fee[1], $id, $sid]);
            foreach (class_staff_users((int)$izin['class_id']) as $su) {
                notify($su, 'Pengajuan izin diperbarui', $u['nama'] . ' memperbarui pengajuan izin.', 'route.php?m=perizinan');
            }
            log_activity('ubah_izin', 'id=' . $id);
            flash('success', 'Pengajuan izin berhasil diperbarui dan dikirim kembali.');
            return;

        case 'perizinan.setujui':
            if (!$isStaff) throw new RuntimeException('Tidak berwenang.');
            $p = perm_row((int)($_POST['id'] ?? 0));
            if ($p['status'] !== 'diajukan') throw new RuntimeException('Pengajuan ini sudah diproses.');
            $pdo->beginTransaction();
            try {
                if ((int)$p['biaya_terkunci'] > 0) {
                    q("UPDATE permissions SET status='menunggu_bayar', diputuskan_oleh=?, diputuskan_pada=NOW() WHERE id=?", [$uid, $p['id']]);
                    q("INSERT INTO payments (permission_id,referensi,nominal,metode,mode,status) VALUES (?,?,?,'QRIS','simulasi','menunggu_bayar')",
                        [$p['id'], 'BQ' . date('ymd') . '-' . str_pad((string)$p['id'], 5, '0', STR_PAD_LEFT), $p['biaya_terkunci']]);
                    notify((int)$p['suid'], 'Izin disetujui, silakan bayar', 'Bayar ' . money($p['biaya_terkunci']) . ' sebelum pertemuan dimulai.', 'route.php?m=pembayaran');
                } else {
                    q("UPDATE permissions SET status='dikonfirmasi', diputuskan_oleh=?, diputuskan_pada=NOW() WHERE id=?", [$uid, $p['id']]);
                    set_attendance((int)$p['session_id'], (int)$p['student_id'], $p['jenis'], 'izin_otomatis', (int)$uid);
                    notify((int)$p['suid'], 'Izin disetujui', 'Izin ' . tgl($p['tanggal']) . ' disetujui.', 'route.php?m=perizinan');
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            log_activity('setujui_izin', 'id=' . $p['id']);
            flash('success', 'Izin disetujui.');
            return;

        case 'perizinan.tolak':
            if (!$isStaff) throw new RuntimeException('Tidak berwenang.');
            $p = perm_row((int)($_POST['id'] ?? 0));
            $alasan = post_val('alasan_tolak');
            if ($alasan === '') throw new RuntimeException('Alasan penolakan wajib diisi.');
            if ($p['status'] !== 'diajukan') throw new RuntimeException('Pengajuan ini sudah diproses.');
            q("UPDATE permissions SET status='ditolak', alasan_tolak=?, diputuskan_oleh=?, diputuskan_pada=NOW() WHERE id=?", [$alasan, $uid, $p['id']]);
            notify((int)$p['suid'], 'Izin ditolak', $alasan, 'route.php?m=perizinan');
            log_activity('tolak_izin', 'id=' . $p['id']);
            flash('success', 'Izin ditolak.');
            return;

        // ---------- Pembayaran ----------
        case 'pembayaran.bayar':
            if ($role !== 'mahasiswa') throw new RuntimeException('Tidak berwenang.');
            $pay = q("SELECT p.*, m.student_id, m.session_id, s.class_id FROM payments p
                      JOIN permissions m ON m.id=p.permission_id JOIN class_sessions s ON s.id=m.session_id
                      WHERE p.id=? AND TIMESTAMP(s.tanggal,s.jam_mulai) > NOW()", [(int)($_POST['id'] ?? 0)])[0] ?? null;
            if (!$pay || (int)$pay['student_id'] !== (int)$sid) throw new RuntimeException('Tagihan tidak ditemukan atau sudah kedaluwarsa.');
            if (!in_array($pay['status'], ['menunggu_bayar', 'ditolak'], true)) throw new RuntimeException('Tagihan ini tidak dapat dibayar.');
            $bukti = simpan_upload('bukti', 'bukti', ['jpg', 'jpeg', 'png', 'pdf']);
            q("UPDATE payments SET status='menunggu_konfirmasi', bukti=COALESCE(?,bukti), alasan_tolak=NULL WHERE id=?", [$bukti, $pay['id']]);
            q("UPDATE permissions SET status='menunggu_konfirmasi' WHERE id=?", [$pay['permission_id']]);
            foreach (class_staff_users((int)$pay['class_id']) as $su) notify($su, 'Pembayaran izin menunggu konfirmasi', $u['nama'] . ' - ' . money($pay['nominal']), 'route.php?m=pembayaran');
            log_activity('bayar_izin', 'payment=' . $pay['id']);
            flash('success', 'Pembayaran (simulasi QRIS) dikirim dan menunggu konfirmasi ustazah.');
            return;

        case 'pembayaran.konfirmasi':
        case 'pembayaran.tolak':
            if (!$isStaff) throw new RuntimeException('Tidak berwenang.');
            $pay = q("SELECT p.*, m.student_id, m.session_id, m.jenis, st.user_id suid, st.nama snama, s.class_id, s.tanggal
                      FROM payments p JOIN permissions m ON m.id=p.permission_id
                      JOIN class_sessions s ON s.id=m.session_id JOIN students st ON st.id=m.student_id WHERE p.id=?", [(int)($_POST['id'] ?? 0)])[0] ?? null;
            if (!$pay || !can_class((int)$pay['class_id'])) throw new RuntimeException('Pembayaran tidak ditemukan.');
            if ($pay['status'] !== 'menunggu_konfirmasi') throw new RuntimeException('Pembayaran ini tidak sedang menunggu konfirmasi.');
            $pdo->beginTransaction();
            try {
                if ($aksi === 'konfirmasi') {
                    q("UPDATE payments SET status='dikonfirmasi', dikonfirmasi_oleh=?, dikonfirmasi_pada=NOW() WHERE id=?", [$uid, $pay['id']]);
                    q("UPDATE permissions SET status='dikonfirmasi' WHERE id=?", [$pay['permission_id']]);
                    set_attendance((int)$pay['session_id'], (int)$pay['student_id'], $pay['jenis'], 'izin_otomatis', (int)$uid);
                    q("INSERT IGNORE INTO cash_transactions (class_id,tipe,kategori,nominal,keterangan,tanggal,payment_id,dibuat_oleh)
                       VALUES (?,'masuk','Biaya Izin',?,?,CURDATE(),?,?)",
                        [$pay['class_id'], $pay['nominal'], 'Biaya izin ' . $pay['snama'] . ' - ' . tgl($pay['tanggal'], false), $pay['id'], $uid]);
                    notify((int)$pay['suid'], 'Pembayaran dikonfirmasi', 'Izin ' . tgl($pay['tanggal']) . ' resmi disetujui.', 'route.php?m=pembayaran');
                    $msg = 'Pembayaran dikonfirmasi dan dicatat ke kas.';
                } else {
                    $alasan = post_val('alasan_tolak');
                    if ($alasan === '') throw new RuntimeException('Alasan penolakan wajib diisi.');
                    q("UPDATE payments SET status='ditolak', alasan_tolak=? WHERE id=?", [$alasan, $pay['id']]);
                    q("UPDATE permissions SET status='menunggu_bayar' WHERE id=?", [$pay['permission_id']]);
                    notify((int)$pay['suid'], 'Pembayaran ditolak', $alasan, 'route.php?m=pembayaran');
                    $msg = 'Pembayaran ditolak.';
                }
                $pdo->commit();
            } catch (Throwable $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            log_activity($aksi . '_bayar', 'payment=' . $pay['id']);
            flash('success', $msg);
            return;

        // ---------- Kas ----------
        case 'kas.tambah':
            if (!$isStaff) throw new RuntimeException('Tidak berwenang.');
            $cid = (int)($_POST['class_id'] ?? 0);
            if (!can_class($cid)) throw new RuntimeException('Kelas tidak valid.');
            $tipe = post_val('tipe');
            $kat = post_val('kategori');
            $nom = (int)post_val('nominal');
            if (!in_array($tipe, ['masuk', 'keluar'], true)) throw new RuntimeException('Tipe tidak valid.');
            if (!in_array($kat, ['Biaya Izin', 'Iuran', 'Donasi', 'Konsumsi', 'Perlengkapan', 'Lainnya'], true)) throw new RuntimeException('Kategori tidak valid.');
            if ($nom <= 0) throw new RuntimeException('Nominal harus lebih dari 0.');
            q('INSERT INTO cash_transactions (class_id,tipe,kategori,nominal,keterangan,tanggal,dibuat_oleh) VALUES (?,?,?,?,?,?,?)',
                [$cid, $tipe, $kat, $nom, post_val('keterangan') ?: null, post_val('tanggal') ?: date('Y-m-d'), $uid]);
            log_activity('kas_tambah', "kelas=$cid nominal=$nom");
            flash('success', 'Transaksi kas dicatat.');
            return;

        case 'kas.batal':
        case 'kas.koreksi':
            if (!$isStaff) throw new RuntimeException('Tidak berwenang.');
            $k = q('SELECT * FROM cash_transactions WHERE id=?', [(int)($_POST['id'] ?? 0)])[0] ?? null;
            if (!$k || !can_class((int)$k['class_id'])) throw new RuntimeException('Transaksi tidak ditemukan.');
            if ($k['dibatalkan']) throw new RuntimeException('Transaksi sudah dibatalkan.');
            $alasan = post_val('alasan');
            if ($alasan === '') throw new RuntimeException('Alasan wajib diisi (tercatat sebagai jejak audit).');
            $lama = json_encode(['nominal' => (int)$k['nominal'], 'keterangan' => $k['keterangan']], JSON_UNESCAPED_UNICODE);
            if ($aksi === 'kas.batal' || $aksi === 'batal') {
                q('UPDATE cash_transactions SET dibatalkan=1 WHERE id=?', [$k['id']]);
                q("INSERT INTO cash_audits (cash_id,aksi,data_lama,alasan,oleh) VALUES (?,'batal',?,?,?)", [$k['id'], $lama, $alasan, $uid]);
                flash('success', 'Transaksi dibatalkan.');
            } else {
                if ($k['payment_id']) throw new RuntimeException('Transaksi dari pembayaran izin tidak dapat dikoreksi nominalnya. Batalkan lewat konfirmasi pembayaran.');
                $nom = (int)post_val('nominal');
                if ($nom <= 0) throw new RuntimeException('Nominal harus lebih dari 0.');
                $baru = json_encode(['nominal' => $nom, 'keterangan' => post_val('keterangan')], JSON_UNESCAPED_UNICODE);
                q('UPDATE cash_transactions SET nominal=?, keterangan=? WHERE id=?', [$nom, post_val('keterangan') ?: null, $k['id']]);
                q("INSERT INTO cash_audits (cash_id,aksi,data_lama,data_baru,alasan,oleh) VALUES (?,'koreksi',?,?,?,?)", [$k['id'], $lama, $baru, $alasan, $uid]);
                flash('success', 'Transaksi dikoreksi.');
            }
            return;

        // ---------- Tugas ----------
        case 'tugas.kumpul':
            if ($role !== 'mahasiswa') throw new RuntimeException('Tidak berwenang.');
            $a = q('SELECT * FROM assignments WHERE id=?', [(int)($_POST['id'] ?? 0)])[0] ?? null;
            if (!$a || !can_class((int)$a['class_id'])) throw new RuntimeException('Tugas tidak ditemukan.');
            $teks = post_val('teks');
            $link = url_aman(post_val('link'));
            $file = simpan_upload('berkas', 'pengumpulan', TUGAS_EKSTENSI, 10);
            $old = q('SELECT * FROM submissions WHERE assignment_id=? AND student_id=?', [$a['id'], $sid])[0] ?? null;
            if ($old && $old['nilai'] !== null) throw new RuntimeException('Tugas sudah dinilai dan tidak dapat diubah.');
            if ($teks === '' && $link === null && $file === null && empty($old['file'])) throw new RuntimeException('Unggah file, tempel tautan, atau tulis catatan dulu.');
            $late = strtotime($a['batas_waktu']) < time() ? 1 : 0;
            if ($old) {
                q('UPDATE submissions SET teks=?, link=?, file=COALESCE(?,file), dikumpulkan_pada=NOW(), terlambat=? WHERE id=?', [$teks ?: null, $link, $file, $late, $old['id']]);
            } else {
                q('INSERT INTO submissions (assignment_id,student_id,file,link,teks,dikumpulkan_pada,terlambat) VALUES (?,?,?,?,?,NOW(),?)', [$a['id'], $sid, $file, $link, $teks ?: null, $late]);
            }
            foreach (class_staff_users((int)$a['class_id']) as $su) notify($su, 'Tugas dikumpulkan', $u['nama'] . ' - ' . $a['judul'], 'route.php?m=pengumpulan');
            log_activity('kumpul_tugas', 'tugas=' . $a['id']);
            flash('success', 'Tugas terkirim' . ($late ? ' (terlambat).' : '.'));
            return;

        case 'pengumpulan.nilai':
            if (!$isStaff) throw new RuntimeException('Tidak berwenang.');
            $sb = q('SELECT sb.*, a.class_id, a.judul, st.user_id suid FROM submissions sb JOIN assignments a ON a.id=sb.assignment_id JOIN students st ON st.id=sb.student_id WHERE sb.id=?', [(int)($_POST['id'] ?? 0)])[0] ?? null;
            if (!$sb || !can_class((int)$sb['class_id'])) throw new RuntimeException('Pengumpulan tidak ditemukan.');
            $n = post_val('nilai');
            if (!is_numeric($n) || $n < 0 || $n > 100) throw new RuntimeException('Nilai harus 0-100.');
            q('UPDATE submissions SET nilai=?, komentar=? WHERE id=?', [(int)$n, post_val('komentar') ?: null, $sb['id']]);
            notify((int)$sb['suid'], 'Tugas dinilai', $sb['judul'] . ': ' . (int)$n, 'route.php?m=tugas');
            flash('success', 'Nilai disimpan.');
            return;

        // ---------- Notifikasi ----------
        case 'notifikasi.baca':
            q('UPDATE notifications SET dibaca=1 WHERE id=? AND user_id=?', [(int)($_POST['id'] ?? 0), $uid]);
            return;
        case 'notifikasi.baca_semua':
            q('UPDATE notifications SET dibaca=1 WHERE user_id=?', [$uid]);
            flash('success', 'Semua notifikasi ditandai sudah dibaca.');
            return;

        // ---------- Pengaturan ----------
        case 'pengaturan.simpan_pengaturan':
            if ($role !== 'admin') throw new RuntimeException('Tidak berwenang.');
            foreach (['nama_lembaga', 'qris_nama_penerima', 'nama_asrama', 'pengurus_asrama'] as $k) {
                $v = post_val($k);
                if ($v === '') throw new RuntimeException('Pengaturan tidak boleh kosong.');
                q('INSERT INTO settings (kunci,nilai) VALUES (?,?) ON DUPLICATE KEY UPDATE nilai=VALUES(nilai)', [$k, $v]);
            }
            foreach ((array)($_POST['tarif'] ?? []) as $kode => $nom) {
                if (!is_numeric($nom) || $nom < 0) throw new RuntimeException('Tarif harus berupa angka 0 atau lebih.');
                q('UPDATE permission_fees SET nominal=? WHERE kode=?', [(int)$nom, $kode]);
            }
            flash('success', 'Pengaturan disimpan. Tarif baru berlaku untuk pengajuan izin berikutnya.');
            return;

        // ---------- Profil ----------
        case 'pengaturan.ganti_pw':
        case 'profil.ganti_pw':
            $lama = $_POST['lama'] ?? '';
            $baru = $_POST['baru'] ?? '';
            if (!password_verify($lama, (string)q1('SELECT password_hash FROM users WHERE id=?', [$uid]))) throw new RuntimeException('Password lama salah.');
            if (($m = pw_error($baru)) !== null) throw new RuntimeException($m);
            if ($baru !== ($_POST['konfirmasi'] ?? '')) throw new RuntimeException('Konfirmasi password tidak sama.');
            q('UPDATE users SET password_hash=? WHERE id=?', [password_hash($baru, PASSWORD_DEFAULT), $uid]);
            log_activity('ganti_password');
            flash('success', 'Password berhasil diganti.');
            return;
    }

    // Aksi umum untuk modul $editable
    if ($aksi === 'simpan' && isset($editable[$key])) { save_editable($key); return; }
    if ($aksi === 'hapus' && isset($editable[$key])) { delete_editable($key); return; }

    throw new RuntimeException('Aksi tidak dikenal.');
}

// ==================================================
// 3. TAMPILAN MODUL
// ==================================================

function reset_password_modal(string $module): string
{
    $csrf = csrf_field();
    return '<div class="modal fade" id="resetPasswordModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">'
        . '<form method="post" action="route.php?m=' . e($module) . '">' . $csrf . '<input type="hidden" name="aksi" value="reset_pw"><input type="hidden" name="id" id="resetUserId">'
        . '<div class="modal-header"><h5 class="modal-title">Buat Password Baru</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>'
        . '<div class="modal-body"><p class="small text-secondary">Masukkan password yang kamu tentukan sendiri. Minimal 8 karakter, mengandung huruf dan angka.</p>'
        . '<label class="form-label">Password baru</label><input class="form-control mb-3" type="password" name="new_password" minlength="8" required autocomplete="new-password">'
        . '<label class="form-label">Ulangi password baru</label><input class="form-control" type="password" name="confirm_password" minlength="8" required autocomplete="new-password"></div>'
        . '<div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary">Simpan password</button></div></form></div></div></div>'
        . '<script>document.addEventListener("DOMContentLoaded",function(){var m=document.getElementById("resetPasswordModal");if(!m)return;m.addEventListener("show.bs.modal",function(ev){var b=ev.relatedTarget;m.querySelector("#resetUserId").value=b?b.getAttribute("data-user-id"):"";});});</script>';
}

function view_mahasiswa(): void
{
    global $classOpts;
    tabs_nav(['mahasiswa' => ['Mahasiswa', 'bi-people'], 'pengurus' => ['Ustazah', 'bi-person-badge']], 'mahasiswa');
        if (isset($_GET['tambah']) || isset($_GET['edit'])) {
        global $editable;
        $row = isset($_GET['edit']) ? (q('SELECT * FROM students WHERE id=?', [(int)$_GET['edit']])[0] ?? null) : null;
        $mine = $row ? array_map('intval', array_column(q("SELECT class_id FROM class_members WHERE student_id=? AND status='aktif'", [$row['id']]), 'class_id')) : [];
        $h = '<form method="post" class="row g-3">' . csrf_in() . '<input type="hidden" name="aksi" value="simpan">' . ($row ? '<input type="hidden" name="id" value="' . (int)$row['id'] . '">' : '');
        foreach ($editable['mahasiswa']['fields'] as $f) $h .= field_wrap($f[1], input_html($f[2], $f[0], $row[$f[0]] ?? '', $f[4] ?? [], $f[3] ?? true));
        if (!$row) $h .= field_wrap('Password awal (min. 8, huruf + angka)', '<input class="form-control" type="text" name="password" required autocomplete="off">') ;
        $h .= '<div class="col-12"><label class="form-label d-block">Kelas yang diikuti</label>' . classes_checkboxes($mine) . '</div>';
        $h .= '<div class="col-12"><small class="text-secondary">Username login = NIM.</small></div><div class="col-12"><button class="btn btn-primary">Simpan</button> <a class="btn btn-light" href="route.php?m=mahasiswa">Batal</a></div></form>';
        echo '<div class="modal fade" id="userEditModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">' . ($row ? 'Edit Data Mahasiswa' : 'Tambah Mahasiswa') . '</h5><a class="btn-close" href="route.php?m=mahasiswa"></a></div><div class="modal-body">' . $h . '</div></div></div></div><script>document.addEventListener("DOMContentLoaded",function(){var el=document.getElementById("userEditModal");if(el&&window.bootstrap)bootstrap.Modal.getOrCreateInstance(el).show();});</script>';
    }
    $rows = [];
    foreach (q("SELECT st.*, u.status ustatus, u.locked_until, GROUP_CONCAT(c.kode ORDER BY c.kode SEPARATOR ', ') kelas
                FROM students st JOIN users u ON u.id=st.user_id
                LEFT JOIN class_members cm ON cm.student_id=st.id AND cm.status='aktif'
                LEFT JOIN classes c ON c.id=cm.class_id GROUP BY st.id ORDER BY st.nama") as $r) {
        $detailAttrs = ' data-nim="' . e($r['nim']) . '" data-nama="' . e($r['nama']) . '" data-jk="' . ($r['jenis_kelamin'] === 'L' ? 'Laki-laki' : 'Perempuan')
            . '" data-angkatan="' . e($r['angkatan'] ?? '-') . '" data-kamar="' . e($r['kamar'] ?? '-') . '" data-kelas="' . e($r['kelas'] ?? '-')
            . '" data-kontak="' . e($r['kontak'] ?? '-') . '" data-status="' . e($r['ustatus']) . '"';
        $rows[] = [e($r['nim']), e($r['nama']), $r['jenis_kelamin'] === 'L' ? 'L' : 'P', status_badge($r['ustatus']),
            '<button type="button" class="btn btn-sm btn-outline-info" data-bs-toggle="modal" data-bs-target="#studentDetailModal"' . $detailAttrs . '><i class="bi bi-eye"></i> Detail</button> '
            . '<a class="btn btn-sm btn-outline-primary" href="route.php?m=mahasiswa&edit=' . (int)$r['id'] . '"><i class="bi bi-pencil"></i> Edit</a> '
            . post_form('mahasiswa', 'status', ['id' => $r['id']], $r['ustatus'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan', 'btn-sm btn-outline-secondary')
            . (($r['locked_until'] && strtotime($r['locked_until']) > time()) ? ' ' . post_form('mahasiswa', 'buka_kunci', ['id' => $r['id']], 'Buka kunci', 'btn-sm btn-danger') : '')
            . ' <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#resetPasswordModal" data-user-id="' . (int)$r['id'] . '"><i class="bi bi-key"></i> Reset password</button>'
            . ' <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteStudentModal" data-student-id="' . (int)$r['id'] . '" data-student-name="' . e($r['nama']) . '"><i class="bi bi-trash"></i> Hapus</button>'];
    }
    card('Data Mahasiswa', table_html(['NIM', 'Nama', 'JK', 'Status', 'Aksi'], $rows), add_button('mahasiswa', 'Tambah mahasiswa'));
    echo reset_password_modal('mahasiswa');
    echo '<div class="modal fade" id="studentDetailModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Detail Mahasiswa</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><div class="row g-3">'
        . '<div class="col-6"><small class="text-secondary">NIM</small><div class="fw-semibold" id="detailNim">-</div></div><div class="col-6"><small class="text-secondary">Nama</small><div class="fw-semibold" id="detailNama">-</div></div>'
        . '<div class="col-6"><small class="text-secondary">Jenis kelamin</small><div id="detailJk">-</div></div><div class="col-6"><small class="text-secondary">Angkatan</small><div id="detailAngkatan">-</div></div>'
        . '<div class="col-6"><small class="text-secondary">Kamar</small><div id="detailKamar">-</div></div><div class="col-6"><small class="text-secondary">Kelas</small><div id="detailKelas">-</div></div>'
        . '<div class="col-6"><small class="text-secondary">Kontak</small><div id="detailKontak">-</div></div><div class="col-6"><small class="text-secondary">Status</small><div id="detailStatus">-</div></div>'
        . '</div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button></div></div></div></div>';
    echo '<div class="modal fade" id="deleteStudentModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post" action="route.php?m=mahasiswa">' . csrf_in()
        . '<input type="hidden" name="aksi" value="hapus"><input type="hidden" name="id" id="deleteStudentId"><div class="modal-header"><h5 class="modal-title">Konfirmasi Hapus</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>'
        . '<div class="modal-body">Yakin ingin menghapus data mahasiswa <strong id="deleteStudentName"></strong>? Tindakan ini tidak dapat dibatalkan.</div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-danger"><i class="bi bi-trash"></i> Ya, hapus</button></div></form></div></div></div>';
    echo '<script>document.addEventListener("DOMContentLoaded",function(){var d=document.getElementById("studentDetailModal");if(d)d.addEventListener("show.bs.modal",function(ev){var b=ev.relatedTarget;var map={nim:"detailNim",nama:"detailNama",jk:"detailJk",angkatan:"detailAngkatan",kamar:"detailKamar",kelas:"detailKelas",kontak:"detailKontak",status:"detailStatus"};Object.keys(map).forEach(function(k){document.getElementById(map[k]).textContent=b.getAttribute("data-"+k)||"-";});});var x=document.getElementById("deleteStudentModal");if(x)x.addEventListener("show.bs.modal",function(ev){var b=ev.relatedTarget;document.getElementById("deleteStudentId").value=b.getAttribute("data-student-id");document.getElementById("deleteStudentName").textContent=b.getAttribute("data-student-name");});});</script>';
}

function view_pengurus(): void
{
    global $editable;
    tabs_nav(['mahasiswa' => ['Mahasiswa', 'bi-people'], 'pengurus' => ['Ustazah', 'bi-person-badge']], 'pengurus');
        if (isset($_GET['tambah']) || isset($_GET['edit'])) {
        $row = isset($_GET['edit']) ? (q('SELECT * FROM staff WHERE id=?', [(int)$_GET['edit']])[0] ?? null) : null;
        $mine = $row ? array_map('intval', array_column(q('SELECT class_id FROM staff_classes WHERE staff_id=?', [$row['id']]), 'class_id')) : [];
        $h = '<form method="post" class="row g-3">' . csrf_in() . '<input type="hidden" name="aksi" value="simpan">' . ($row ? '<input type="hidden" name="id" value="' . (int)$row['id'] . '">' : '');
        if (!$row) {
            $h .= field_wrap('Username', '<input class="form-control" name="username" required autocomplete="off">');
            $h .= field_wrap('Password awal (min. 8, huruf + angka)', '<input class="form-control" type="text" name="password" required autocomplete="off">');
        }
        foreach ($editable['pengurus']['fields'] as $f) $h .= field_wrap($f[1], input_html($f[2], $f[0], $row[$f[0]] ?? '', [], $f[3] ?? true));
        $h .= '<div class="col-12"><label class="form-label d-block">Kelas yang diampu</label>' . classes_checkboxes($mine) . '</div>';
        $h .= '<div class="col-12"><button class="btn btn-primary">Simpan</button> <a class="btn btn-light" href="route.php?m=pengurus">Batal</a></div></form>';
        echo '<div class="modal fade" id="staffEditModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">' . ($row ? 'Edit Data Ustazah' : 'Tambah Ustazah') . '</h5><a class="btn-close" href="route.php?m=pengurus"></a></div><div class="modal-body">' . $h . '</div></div></div></div><script>document.addEventListener("DOMContentLoaded",function(){var el=document.getElementById("staffEditModal");if(el&&window.bootstrap)bootstrap.Modal.getOrCreateInstance(el).show();});</script>';
    }
    $rows = [];
    foreach (q("SELECT s.*, u.username, u.status ustatus, u.locked_until, GROUP_CONCAT(c.kode ORDER BY c.kode SEPARATOR ', ') kelas
                FROM staff s JOIN users u ON u.id=s.user_id
                LEFT JOIN staff_classes sc ON sc.staff_id=s.id LEFT JOIN classes c ON c.id=sc.class_id GROUP BY s.id ORDER BY s.nama") as $r) {
        $rows[] = [e($r['nama']), e($r['username']), e($r['kontak'] ?? '-'), e($r['kelas'] ?? '-'), status_badge($r['ustatus']),
            '<a class="btn btn-sm btn-outline-primary" href="route.php?m=pengurus&edit=' . $r['id'] . '"><i class="bi bi-pencil"></i> Edit</a> '
            . post_form('pengurus', 'status', ['id' => $r['id']], $r['ustatus'] === 'aktif' ? 'Nonaktifkan' : 'Aktifkan', 'btn-sm btn-outline-secondary')
            . (($r['locked_until'] && strtotime($r['locked_until']) > time()) ? ' ' . post_form('pengurus', 'buka_kunci', ['id' => $r['id']], 'Buka kunci', 'btn-sm btn-danger') : '')
            . ' <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#resetPasswordModal" data-user-id="' . (int)$r['id'] . '"><i class="bi bi-key"></i> Reset password</button>'
            . ' ' . post_form('pengurus', 'hapus', ['id' => $r['id']], '<i class="bi bi-trash"></i>', 'btn-sm btn-outline-danger', 'Hapus ustazah ini?')];
    }
    card('Data Ustazah', table_html(['Nama', 'Username', 'Kontak', 'Kelas', 'Status', 'Aksi'], $rows), add_button('pengurus', 'Tambah ustazah'));
    echo reset_password_modal('pengurus');
}

function view_kelas(): void
{
    tabs_nav(['kelas' => ['Kelas', 'bi-journal-bookmark'], 'jadwal' => ['Jadwal', 'bi-calendar-week'], 'pertemuan' => ['Pertemuan', 'bi-calendar-event']], 'kelas');
    if (render_editable_form('kelas')) {}
    $rows = [];
    foreach (q("SELECT c.*, (SELECT COUNT(*) FROM class_members cm WHERE cm.class_id=c.id AND cm.status='aktif') mhs,
                (SELECT COUNT(*) FROM staff_classes sc WHERE sc.class_id=c.id) staf FROM classes c ORDER BY c.nama") as $r)
        $rows[] = [e($r['kode']), e($r['nama']), e(ucfirst($r['bahasa'])), (int)$r['mhs'], (int)$r['staf'], row_actions('kelas', (int)$r['id'], false)];
    card('Data Kelas', table_html(['Kode', 'Nama', 'Bahasa', 'Mahasiswa aktif', 'Ustazah', 'Aksi'], $rows, false));
}

function view_jadwal(): void
{
    global $role, $in, $ip, $hariOpts;
    if ($role === 'admin') {
        tabs_nav(['kelas' => ['Kelas', 'bi-journal-bookmark'], 'jadwal' => ['Jadwal', 'bi-calendar-week'], 'pertemuan' => ['Pertemuan', 'bi-calendar-event']], 'jadwal');
    } elseif ($role === 'pengurus') {
        tabs_nav(['jadwal' => ['Jadwal mingguan', 'bi-calendar-week'], 'pertemuan' => ['Pertemuan', 'bi-calendar-event']], 'jadwal');
    }
    render_editable_form('jadwal');
    $rows = [];
    foreach (q("SELECT sc.*, c.nama kelas FROM schedules sc JOIN classes c ON c.id=sc.class_id WHERE sc.class_id IN ($in) ORDER BY c.nama, sc.hari", $ip) as $r) {
        $rows[] = [e($r['kelas']), e($hariOpts[$r['hari']] ?? '-'), e(substr($r['jam_mulai'], 0, 5)) . ($r['jam_selesai'] ? ' - ' . e(substr($r['jam_selesai'], 0, 5)) : ' - selesai'),
            e($r['tempat'] ?? '-'), e($r['pengajar'] ?? '-'), status_badge($r['aktif'] ? 'aktif' : 'nonaktif'), $role === 'admin' ? row_actions('jadwal', (int)$r['id']) : ''];
    }
    $right = class_filter();
    if ($role === 'admin') $right .= ' ' . post_form('jadwal', 'buat_pertemuan', [], 'Buat pertemuan 4 minggu', 'btn-sm btn-outline-primary', 'Buat pertemuan otomatis dari jadwal aktif?') . ' ' . add_button('jadwal');
    card('Jadwal Kelas', table_html(['Kelas', 'Hari', 'Jam', 'Tempat', 'Pengajar', 'Status', 'Aksi'], $rows, false), $right);
    if ($role === 'mahasiswa') view_pertemuan();
}

function view_pertemuan(): void
{
    global $in, $ip, $role;
    if ($role === 'admin') {
        tabs_nav(['kelas' => ['Kelas', 'bi-journal-bookmark'], 'jadwal' => ['Jadwal', 'bi-calendar-week'], 'pertemuan' => ['Pertemuan', 'bi-calendar-event']], 'pertemuan');
    } elseif ($role === 'pengurus') {
        tabs_nav(['jadwal' => ['Jadwal mingguan', 'bi-calendar-week'], 'pertemuan' => ['Pertemuan', 'bi-calendar-event']], 'pertemuan');
    }
    render_editable_form('pertemuan');
    $rows = [];
    foreach (q("SELECT s.*, c.nama kelas, (SELECT COUNT(*) FROM attendances a WHERE a.session_id=s.id AND a.status='hadir') hadir
                FROM class_sessions s JOIN classes c ON c.id=s.class_id WHERE s.class_id IN ($in) ORDER BY s.tanggal DESC LIMIT 200", $ip) as $r)
        $rows[] = [e(tgl($r['tanggal'])), e($r['kelas']), e(substr($r['jam_mulai'], 0, 5)), e($r['topik'] ?? '-'), e($r['tempat'] ?? '-'), status_badge($r['status']), (int)$r['hadir'], row_actions('pertemuan', (int)$r['id'])];
    card('Pertemuan', table_html(['Tanggal', 'Kelas', 'Jam', 'Topik', 'Tempat', 'Status', 'Hadir', 'Aksi'], $rows), class_filter() . ' ' . (can_add('pertemuan') ? add_button('pertemuan') : ''));
}

function view_pengumuman(): void
{
    global $role, $inAll, $ipAll;
    render_editable_form('pengumuman');
    $where = $role === 'admin' ? '1=1'
        : "(a.class_id IS NULL OR a.class_id IN ($inAll)) AND a.target IN ('semua','" . ($role === 'mahasiswa' ? 'mahasiswa' : 'pengurus') . "') AND a.publish_at <= NOW()";
    $par = $role === 'admin' ? [] : $ipAll;
    $rows = [];
    foreach (q("SELECT a.*, c.nama kelas FROM announcements a LEFT JOIN classes c ON c.id=a.class_id WHERE $where ORDER BY a.publish_at DESC LIMIT 100", $par) as $r)
        $rows[] = ['<b>' . e($r['judul']) . '</b><br><small class="text-secondary">' . nl2br(e($r['isi'])) . '</small>', e($r['kelas'] ?? 'Semua kelas'), e(ucfirst($r['target'])), e(date('d/m/Y H:i', strtotime($r['publish_at']))), row_actions('pengumuman', (int)$r['id'])];
    card('Pengumuman', table_html(['Pengumuman', 'Kelas', 'Target', 'Tanggal', 'Aksi'], $rows), can_add('pengumuman') ? add_button('pengumuman') : '');
}

function view_absensi(): void
{
    global $role, $in, $ip, $sid, $allIds;
    if ($role === 'mahasiswa') {
        $sum = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alfa' => 0];
        $rows = [];
        foreach (q('SELECT a.status, s.tanggal, c.nama FROM attendances a JOIN class_sessions s ON s.id=a.session_id JOIN classes c ON c.id=s.class_id WHERE a.student_id=? ORDER BY s.tanggal DESC', [$sid]) as $r) {
            if (isset($sum[$r['status']])) $sum[$r['status']]++;
            $rows[] = [e(tgl($r['tanggal'])), e($r['nama']), status_badge($r['status'])];
        }
        $tot = array_sum($sum);
        stat_row([['bi-check2-circle', 'Hadir', $sum['hadir']], ['bi-envelope-paper', 'Izin', $sum['izin']], ['bi-heart-pulse', 'Sakit', $sum['sakit']], ['bi-percent', 'Kehadiran', ($tot ? round($sum['hadir'] / $tot * 100) : 0) . '%']]);
        card('Riwayat Absensi', table_html(['Tanggal', 'Kelas', 'Status'], $rows));
        return;
    }

    // Pilihan bahasa berlaku khusus pada daftar absensi, tanpa mengubah filter modul lain.
    $langRows = q("SELECT DISTINCT bahasa FROM classes WHERE id IN ($in) ORDER BY bahasa", $ip);
    $availableLangs = array_values(array_filter(array_column($langRows, 'bahasa'), fn($v) => in_array($v, ['arab', 'inggris'], true)));
    $lang = (string)($_GET['bahasa'] ?? 'semua');
    if ($lang !== 'semua' && !in_array($lang, $availableLangs, true)) $lang = 'semua';

    $whereLang = '';
    $sessionParams = $ip;
    if ($lang !== 'semua') {
        $whereLang = ' AND c.bahasa=?';
        $sessionParams[] = $lang;
    }
    $sessions = q("SELECT s.id,s.tanggal,s.jam_mulai,c.nama,c.bahasa
                   FROM class_sessions s JOIN classes c ON c.id=s.class_id
                   WHERE s.class_id IN ($in) AND s.status<>'dibatalkan' AND s.tanggal<=CURDATE() $whereLang
                   ORDER BY s.tanggal DESC,c.nama LIMIT 250", $sessionParams);

    $pick = (int)($_GET['sesi'] ?? 0);
    $cur = null;
    foreach ($sessions as $session) {
        if ((int) $session['id'] === $pick) {
            $cur = $session;
            break;
        }
    }
    if (!$cur && $sessions) {
        $cur = $sessions[0];
        $pick = (int) $cur['id'];
    }

    $h = '<form method="get" class="attendance-filter mb-3">'
        . '<input type="hidden" name="m" value="absensi">'
        . '<div class="attendance-filter-field"><label for="filterBahasa">Pilih bahasa</label><select id="filterBahasa" name="bahasa" class="form-select" onchange="this.form.submit()">'
        . '<option value="semua"' . ($lang === 'semua' ? ' selected' : '') . '>Semua Bahasa</option>';
    foreach (['arab' => 'Bahasa Arab', 'inggris' => 'Bahasa Inggris'] as $key => $label) {
        if (in_array($key, $availableLangs, true)) $h .= '<option value="' . $key . '"' . ($lang === $key ? ' selected' : '') . '>' . $label . '</option>';
    }
    $h .= '</select></div><div class="attendance-filter-field"><label for="filterSesi">Pilih pertemuan</label><select id="filterSesi" name="sesi" class="form-select" onchange="this.form.submit()">';
    if (!$sessions) $h .= '<option value="">Belum ada pertemuan</option>';
    foreach ($sessions as $session) {
        $label = tgl($session['tanggal']) . ' · ' . $session['nama'];
        $h .= '<option value="' . (int)$session['id'] . '"' . ((int)$session['id'] === $pick ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    $h .= '</select></div></form>';

    if (!$cur) {
        card('Absensi', $h . '<div class="student-empty"><i class="bi bi-calendar-x"></i><div><b>Belum ada pertemuan</b><p class="mb-0">Pilih bahasa lain atau buat pertemuan melalui menu Jadwal.</p></div></div>');
        return;
    }

    $cid = (int)q1('SELECT class_id FROM class_sessions WHERE id=?', [$pick]);
    $roster = q("SELECT st.id,st.nim,st.nama,st.kamar,a.status,a.sumber
                 FROM class_members cm JOIN students st ON st.id=cm.student_id
                 LEFT JOIN attendances a ON a.session_id=? AND a.student_id=st.id
                 WHERE cm.class_id=? AND cm.status='aktif' ORDER BY st.nama", [$pick, $cid]);

    $h .= '<form method="post" id="absenMenuForm" class="attendance-page">' . csrf_in()
        . '<input type="hidden" name="aksi" value="simpan_absen"><input type="hidden" name="sesi" value="' . $pick . '">';
    if ($roster) {
        $bahasaLabel = $cur['bahasa'] === 'arab' ? 'Bahasa Arab' : 'Bahasa Inggris';
        $h .= '<div class="attendance-session-banner">'
            . '<div class="attendance-session-icon"><i class="bi bi-calendar2-check"></i></div>'
            . '<div class="attendance-session-copy"><span class="attendance-eyebrow">SESI PEMBELAJARAN</span>'
            . '<h3>' . e($cur['nama']) . '</h3><p><span><i class="bi bi-translate"></i> ' . e($bahasaLabel) . '</span>'
            . '<span><i class="bi bi-calendar3"></i> ' . e(tgl($cur['tanggal'])) . '</span>'
            . '<span><i class="bi bi-clock"></i> ' . e(substr($cur['jam_mulai'], 0, 5)) . ' WIB</span></p></div>'
            . '<button type="button" class="btn attendance-all" id="semuaHadirMenu"><i class="bi bi-check2-all"></i> Tandai semua hadir</button></div>'
            . '<div class="attendance-roster-heading"><div><h4>Daftar mahasiswa</h4><p>Pilih satu status kehadiran untuk setiap mahasiswa.</p></div>'
            . '<span class="attendance-total"><i class="bi bi-people"></i> ' . count($roster) . ' mahasiswa</span></div>'
            . '<div class="attendance-roster">';
        $opsi = ['hadir' => ['Hadir', 'bi-check-circle'], 'izin' => ['Izin', 'bi-envelope'], 'sakit' => ['Sakit', 'bi-heart-pulse'], 'alfa' => ['Alfa', 'bi-x-circle']];
        foreach ($roster as $r) {
            $nama = trim((string)$r['nama']);
            $inisial = strtoupper(function_exists('mb_substr') ? mb_substr($nama, 0, 1, 'UTF-8') : substr($nama, 0, 1));
            $h .= '<article class="attendance-student"><div class="attendance-student-identity">'
                . '<span class="attendance-avatar">' . e($inisial) . '</span><div class="attendance-student-copy">'
                . '<b>' . e($nama) . '</b><small><span>NIM ' . e($r['nim']) . '</span>' . ($r['kamar'] ? '<span>Kamar ' . e($r['kamar']) . '</span>' : '') . '</small>'
                . (($r['sumber'] ?? '') === 'izin_otomatis' ? '<em><i class="bi bi-patch-check-fill"></i> Izin disetujui</em>' : '')
                . '</div></div><div class="attendance-status-group" role="group" aria-label="Status kehadiran ' . e($nama) . '">';
            foreach ($opsi as $v => [$label, $ikon]) {
                $idEl = 'menu_a' . (int)$r['id'] . '_' . $v;
                $h .= '<input type="radio" class="btn-check" name="status[' . (int)$r['id'] . ']" id="' . $idEl . '" value="' . $v . '"' . (($r['status'] ?? '') === $v ? ' checked' : '') . '>'
                    . '<label class="attendance-status attendance-status-' . $v . '" for="' . $idEl . '"><i class="bi ' . $ikon . '"></i><span>' . $label . '</span></label>';
            }
            $h .= '</div></article>';
        }
        $h .= '</div><div class="attendance-savebar"><div class="attendance-progress-copy"><span id="absenMenuCount" aria-live="polite">0 dari ' . count($roster) . ' dipilih</span><div class="attendance-progress"><span id="absenMenuProgress"></span></div></div>'
            . '<button class="btn attendance-save" id="simpanMenuAbsen" disabled><i class="bi bi-cloud-arrow-up"></i> Simpan absensi</button></div>'
            . '<script>(function(){var f=document.getElementById("absenMenuForm");if(!f)return;var c=document.getElementById("absenMenuCount"),p=document.getElementById("absenMenuProgress"),b=document.getElementById("simpanMenuAbsen");'
            . 'function update(){var total=f.querySelectorAll(".attendance-student").length,done=f.querySelectorAll("input[type=radio]:checked").length;c.textContent=done+" dari "+total+" mahasiswa sudah dipilih";p.style.width=(total?done/total*100:0)+"%";b.disabled=done!==total;}'
            . 'var all=document.getElementById("semuaHadirMenu");if(all)all.addEventListener("click",function(){f.querySelectorAll("input[value=hadir]").forEach(function(x){x.checked=true;});update();});f.addEventListener("change",update);update();})();</script>';
    } else {
        $h .= '<div class="student-empty"><i class="bi bi-people"></i><div><b>Belum ada mahasiswa aktif</b><p class="mb-0">Kelas ini belum memiliki anggota aktif.</p></div></div>';
    }
    $h .= '</form>';
    card('Absensi · ' . ($cur['bahasa'] === 'arab' ? 'Bahasa Arab' : 'Bahasa Inggris'), $h);
}

function pay_form(string $aksi, int $id, string $label, string $cls): string
{
    return '<form method="post" action="route.php?m=pembayaran" class="d-inline">' . csrf_in()
        . '<input type="hidden" name="aksi" value="' . e($aksi) . '"><input type="hidden" name="id" value="' . $id . '">'
        . '<button class="btn ' . $cls . '">' . $label . '</button></form>';
}

function view_perizinan(): void
{
    global $role, $sid, $in, $ip, $futureSessions;

    if ($role === 'mahasiswa') {
        $me = q('SELECT nim,nama,kamar FROM students WHERE id=?', [$sid])[0] ?? ['nim' => '', 'nama' => '', 'kamar' => ''];
        $fees = array_column(q('SELECT kode,nominal FROM permission_fees'), 'nominal', 'kode');
        $lembaga = setting('nama_lembaga', 'BAHASAQU');
        $asrama = setting('nama_asrama', 'Asrama Putri');
        $pengurusAsrama = setting('pengurus_asrama', 'Pengurus ' . $asrama);

        echo '<div class="row g-4 mb-2"><div class="col-lg-6">';
        $h = '<p class="small text-secondary">Biaya izin: H-2 atau lebih awal ' . money($fees['izin_h2'] ?? 0) . ', H-1 ' . money($fees['izin_h1'] ?? 0)
            . '. Hari H tidak bisa diajukan. Izin sakit gratis.</p>';
        if ($futureSessions) {
            $h .= '<form method="post" enctype="multipart/form-data" class="row g-3" id="formIzin">' . csrf_in() . '<input type="hidden" name="aksi" value="ajukan">'
                . field_wrap('Pertemuan', '<select class="form-select" name="sesi" id="izSesi" required>' . implode('', array_map(
                    fn($k, $v) => '<option value="' . (int)$k . '">' . e($v) . '</option>', array_keys($futureSessions), $futureSessions)) . '</select>', 'col-12')
                . field_wrap('Jenis', '<select class="form-select" name="jenis" id="izJenis"><option value="izin">Izin</option><option value="sakit">Sakit</option></select>', 'col-md-6')
                . field_wrap('Upload bukti surat (PDF/JPG/PNG)', '<input class="form-control" type="file" name="bukti" accept=".jpg,.jpeg,.png,.pdf" required>', 'col-md-6')
                . field_wrap('Alasan', '<textarea class="form-control" rows="3" name="alasan" id="izAlasan" required placeholder="Contoh: pulang ke rumah karena acara keluarga"></textarea>', 'col-12')
                . '<div class="col-12"><button class="btn btn-primary"><i class="bi bi-send"></i> Ajukan izin</button> '
                . '<small class="text-secondary ms-2">Surat izin dibuat otomatis, bisa dicetak setelah diajukan.</small></div></form>';
        } else {
            $h .= '<p class="m-0 text-secondary">Belum ada pertemuan mendatang yang dapat diajukan izin.</p>';
        }
        card('Ajukan izin', $h);
        echo '</div><div class="col-lg-6">';

        // Pratinjau surat yang terisi otomatis dari data mahasiswa
        $prev = '<div class="surat-prev"><div class="kop"><b>' . e(strtoupper($lembaga)) . '</b><br>' . e(strtoupper($asrama)) . '</div>'
            . '<h6>SURAT IZIN TIDAK MENGIKUTI KELAS BAHASA</h6>'
            . '<p class="mb-1">Kepada Yth. ' . e($pengurusAsrama) . ',</p><p class="mb-1">Yang bertanda tangan di bawah ini:</p>'
            . '<table><tr><td>Nama</td><td>: <b>' . e($me['nama']) . '</b></td></tr><tr><td>NIM</td><td>: ' . e($me['nim']) . '</td></tr>'
            . '<tr><td>Kamar</td><td>: ' . e($me['kamar'] ?: '-') . '</td></tr></table>'
            . '<p class="mt-2 mb-1">mengajukan <b id="pvJenis">izin</b> tidak mengikuti <span id="pvSesi">kelas</span>, dengan alasan: '
            . '<i id="pvAlasan" class="text-secondary">(isi alasan di form)</i>.</p>'
            . '<p class="mb-0">Demikian surat ini saya buat dengan sebenarnya. Terima kasih.</p></div>';
        card('Pratinjau surat izin', $prev);
        echo '</div></div>';
        echo '<script>(function(){var s=document.getElementById("izSesi"),j=document.getElementById("izJenis"),a=document.getElementById("izAlasan");if(!s||!j||!a)return;'
            . 'function u(){document.getElementById("pvJenis").textContent=j.value==="sakit"?"izin sakit":"izin";'
            . 'document.getElementById("pvSesi").textContent=s.options[s.selectedIndex]?s.options[s.selectedIndex].text:"kelas";'
            . 'document.getElementById("pvAlasan").textContent=a.value.trim()||"(isi alasan di form)";}'
            . '[s,j,a].forEach(function(el){el.addEventListener("input",u);el.addEventListener("change",u);});u();})();</script>';

        // Tagihan yang perlu dibayar (QRIS simulasi)
        foreach (q("SELECT p.*, s.tanggal FROM payments p JOIN permissions m ON m.id=p.permission_id JOIN class_sessions s ON s.id=m.session_id
                    WHERE m.student_id=? AND p.status IN ('menunggu_bayar','ditolak') AND TIMESTAMP(s.tanggal,s.jam_mulai) > NOW()", [$sid]) as $r) {
            $qris = ROOT . 'assets/img/qris-simulasi.svg';
            $h = '<div class="row g-3"><div class="col-md-4"><div class="qris-box"><img src="' . e($qris) . '" alt="QRIS simulasi"><div class="mt-2"><span class="sim-badge">SIMULASI</span></div></div></div>'
                . '<div class="col-md-8"><p class="mb-1">Referensi <b>' . e($r['referensi']) . '</b></p><p class="mb-1">Nominal <b>' . money($r['nominal']) . '</b></p>'
                . ($r['alasan_tolak'] ? '<p class="text-danger small mb-1">Ditolak: ' . e($r['alasan_tolak']) . '</p>' : '')
                . '<p class="small text-secondary">QRIS simulasi untuk tugas kuliah, tidak ada uang sungguhan. Klik tombol setelah "membayar"; unggah bukti jika ada.</p>'
                . '<form method="post" action="route.php?m=pembayaran" enctype="multipart/form-data" class="row g-2">' . csrf_in() . '<input type="hidden" name="aksi" value="bayar"><input type="hidden" name="id" value="' . (int)$r['id'] . '">'
                . '<div class="col-12"><input class="form-control" type="file" name="bukti" accept=".jpg,.jpeg,.png,.pdf"></div><div class="col-12"><button class="btn btn-primary">Selesaikan simulasi &amp; kirim bukti</button></div></form></div></div>';
            card('Beli Surat Izin (Simulasi) · ' . tgl($r['tanggal'], false), $h);
        }
    }

    $where = $role === 'mahasiswa' ? 'm.student_id=?' : "s.class_id IN ($in)";
    $par = $role === 'mahasiswa' ? [$sid] : $ip;
    $rows = [];
    $pengurusCards = [];
    foreach (q("SELECT m.*, s.tanggal, c.nama kelas, st.nama snama, p.id pid, p.status pstatus, p.bukti pbukti, p.alasan_tolak ptolak
                FROM permissions m JOIN class_sessions s ON s.id=m.session_id
                JOIN classes c ON c.id=s.class_id JOIN students st ON st.id=m.student_id
                LEFT JOIN payments p ON p.permission_id=m.id
                WHERE $where ORDER BY m.tanggal_pengajuan DESC LIMIT 200", $par) as $r) {
        $act = '<a class="btn btn-sm btn-outline-dark" target="_blank" href="' . ROOT . 'surat.php?id=' . (int)$r['id'] . '"><i class="bi bi-file-earmark-pdf"></i> Unduh Surat</a> ';
        if ($role !== 'mahasiswa') {
            if ($r['status'] === 'diajukan') {
                $act .= post_form('perizinan', 'setujui', ['id' => $r['id']], '<i class="bi bi-check-circle"></i> Setujui Izin', 'izin-action-btn izin-approve')
                    . '<form method="post" class="izin-reject-form">' . csrf_in() . '<input type="hidden" name="aksi" value="tolak"><input type="hidden" name="id" value="' . $r['id'] . '">'
                    . '<input class="form-control izin-reject-input" name="alasan_tolak" placeholder="Tulis alasan penolakan" required><button class="btn izin-action-btn izin-reject"><i class="bi bi-x-circle"></i> Tolak</button></form>';
            }
            if ($r['pstatus'] === 'menunggu_konfirmasi') {
                $act .= pay_form('konfirmasi', (int)$r['pid'], '<i class="bi bi-check2-circle"></i> Konfirmasi Pembayaran', 'izin-action-btn izin-approve')
                    . '<form method="post" action="route.php?m=pembayaran" class="izin-reject-form">' . csrf_in() . '<input type="hidden" name="aksi" value="tolak"><input type="hidden" name="id" value="' . (int)$r['pid'] . '">'
                    . '<input class="form-control izin-reject-input" name="alasan_tolak" placeholder="Alasan penolakan pembayaran" required><button class="btn izin-action-btn izin-reject"><i class="bi bi-x-circle"></i> Tolak</button></form>';
            }
        }
        if ($role === 'mahasiswa' && in_array($r['status'], ['diajukan', 'ditolak'], true)) {
            $act .= '<details class="mt-2"><summary class="btn btn-sm btn-outline-primary">Edit pengajuan</summary>'
                . '<form method="post" enctype="multipart/form-data" class="border rounded p-2 mt-2 text-start">'
                . csrf_in() . '<input type="hidden" name="aksi" value="ubah"><input type="hidden" name="id" value="' . (int)$r['id'] . '">'
                . '<label class="form-label small">Jenis izin</label><select name="jenis" class="form-select form-select-sm mb-2">'
                . '<option value="izin"' . ($r['jenis'] === 'izin' ? ' selected' : '') . '>Izin</option>'
                . '<option value="sakit"' . ($r['jenis'] === 'sakit' ? ' selected' : '') . '>Sakit</option></select>'
                . '<label class="form-label small">Alasan</label><textarea name="alasan" class="form-control form-control-sm mb-2" rows="3" required>' . e($r['alasan']) . '</textarea>'
                . '<label class="form-label small">Ganti bukti surat (opsional)</label><input type="file" name="bukti" class="form-control form-control-sm mb-2" accept=".jpg,.jpeg,.png,.pdf">'
                . '<button class="btn btn-sm btn-primary">Simpan perubahan</button></form></details>';
        }
        $act .= dl_link('izin', (int)$r['id'], $r['bukti'], 'Bukti') . ' ' . ($r['pid'] ? dl_link('bayar', (int)$r['pid'], $r['pbukti'], 'Bukti bayar') : '');
        $stat = status_badge($r['status']) . ($r['pstatus'] && $r['pstatus'] !== $r['status'] ? '<br><small class="text-secondary">Bayar: ' . e(str_replace('_', ' ', $r['pstatus'])) . '</small>' : '');
        $rows[] = [e(tgl($r['tanggal'])), e($r['kelas']), $role === 'mahasiswa' ? e(ucfirst($r['jenis'])) : e($r['snama']) . '<br><small class="text-secondary">' . e(ucfirst($r['jenis'])) . '</small>',
            e($r['alasan']) . ($r['alasan_tolak'] ? '<br><small class="text-danger">Ditolak: ' . e($r['alasan_tolak']) . '</small>' : ''), money($r['biaya_terkunci']), $stat, $act];
        if ($role === 'pengurus') {
            $jenisLabel = $r['jenis'] === 'sakit' ? 'Izin Sakit' : 'Izin';
            $statusText = ucfirst(str_replace('_', ' ', $r['status']));
            $statusClass = $r['status'] === 'diajukan' ? 'pending' : ($r['status'] === 'ditolak' ? 'rejected' : 'approved');
            $pengurusCards[] = '<article class="izin-request-card"><div class="izin-request-top"><div><span class="izin-type-pill ' . $statusClass . '">' . e($jenisLabel) . '</span>'
                . '<h5>' . e($r['snama']) . '</h5><div class="izin-request-meta"><span><i class="bi bi-calendar3"></i> ' . e(tgl($r['tanggal'])) . '</span><span><i class="bi bi-people"></i> ' . e($r['kelas']) . '</span></div></div>'
                . '<div class="izin-request-status">' . $stat . '<strong>' . e($statusText) . '</strong></div></div>'
                . '<div class="izin-reason-box"><small>ALASAN PENGAJUAN</small><p>' . e($r['alasan']) . '</p>'
                . ($r['alasan_tolak'] ? '<small class="text-danger">Catatan: ' . e($r['alasan_tolak']) . '</small>' : '') . '</div>'
                . '<div class="izin-request-bottom"><div><small>Biaya izin</small><b>' . money($r['biaya_terkunci']) . '</b></div><div class="izin-request-actions">' . $act . '</div></div></article>';
        }
    }
    if ($role === 'pengurus') {
        $content = '<div class="izin-management-intro"><div><span class="izin-intro-icon"><i class="bi bi-envelope-paper-heart"></i></span><div><h4>Kelola Perizinan</h4><p>Periksa pengajuan mahasiswa, setujui izin, atau berikan alasan penolakan.</p></div></div></div>'
            . ($pengurusCards ? '<div class="izin-request-list">' . implode('', $pengurusCards) . '</div>' : '<div class="izin-empty-state"><i class="bi bi-inbox"></i><b>Belum ada pengajuan izin</b><span>Pengajuan mahasiswa akan muncul di halaman ini.</span></div>');
        card('Pengajuan izin dan pembayaran', $content, class_filter());
    } else {
        card('Riwayat izin saya', table_html(['Pertemuan', 'Kelas', 'Jenis', 'Alasan', 'Biaya', 'Status', 'Aksi'], $rows), class_filter());
    }
}

function view_kas(): void
{
    global $in, $ip, $classOpts;
    $masuk = (int)q1("SELECT COALESCE(SUM(nominal),0) FROM cash_transactions WHERE class_id IN ($in) AND tipe='masuk' AND dibatalkan=0", $ip);
    $keluar = (int)q1("SELECT COALESCE(SUM(nominal),0) FROM cash_transactions WHERE class_id IN ($in) AND tipe='keluar' AND dibatalkan=0", $ip);
    stat_row([['bi-wallet2', 'Saldo kas', money($masuk - $keluar)], ['bi-arrow-down-circle', 'Total masuk', money($masuk)], ['bi-arrow-up-circle', 'Total keluar', money($keluar)]]);

    $kat = ['Biaya Izin', 'Iuran', 'Donasi', 'Konsumsi', 'Perlengkapan', 'Lainnya'];
    $h = '<form method="post" class="row g-3">' . csrf_in() . '<input type="hidden" name="aksi" value="tambah">'
        . field_wrap('Kelas', input_html('select', 'class_id', '', $classOpts), 'col-md-3')
        . field_wrap('Tipe', input_html('select', 'tipe', 'masuk', ['masuk' => 'Pemasukan', 'keluar' => 'Pengeluaran']), 'col-md-3')
        . field_wrap('Kategori', input_html('select', 'kategori', 'Iuran', array_combine($kat, $kat)), 'col-md-3')
        . field_wrap('Nominal (Rp)', input_html('number', 'nominal', ''), 'col-md-3')
        . field_wrap('Keterangan', input_html('text', 'keterangan', '', [], false), 'col-md-6')
        . field_wrap('Tanggal', input_html('date', 'tanggal', date('Y-m-d')), 'col-md-3')
        . '<div class="col-md-3 d-flex align-items-end"><button class="btn btn-primary w-100">Catat transaksi</button></div></form>';
    card('Catat Transaksi Kas', $h);

    $rows = [];
    foreach (q("SELECT k.*, c.kode FROM cash_transactions k JOIN classes c ON c.id=k.class_id WHERE k.class_id IN ($in) ORDER BY k.tanggal DESC, k.id DESC LIMIT 300", $ip) as $r) {
        $act = '';
        if (!$r['dibatalkan']) {
            $act = '<form method="post" class="d-inline-flex gap-1 flex-wrap">' . csrf_in() . '<input type="hidden" name="id" value="' . $r['id'] . '">'
                . '<input class="form-control form-control-sm" name="alasan" placeholder="Alasan (wajib)" required style="width:140px">'
                . ($r['payment_id'] ? '' : '<input class="form-control form-control-sm" type="number" name="nominal" value="' . (int)$r['nominal'] . '" style="width:100px"><input type="hidden" name="keterangan" value="' . e($r['keterangan']) . '"><button name="aksi" value="koreksi" class="btn btn-sm btn-outline-primary">Koreksi</button>')
                . '<button name="aksi" value="batal" class="btn btn-sm btn-outline-danger">Batalkan</button></form>';
        }
        $rows[] = [e(tgl($r['tanggal'], false)), e($r['kode']), status_badge($r['tipe']), e($r['kategori']), money($r['nominal']), e($r['keterangan'] ?? '-'),
            $r['dibatalkan'] ? badge('Dibatalkan', 'danger') : badge('Sah', 'success'), $act];
    }
    card('Riwayat Kas', table_html(['Tanggal', 'Kelas', 'Tipe', 'Kategori', 'Nominal', 'Keterangan', 'Status', 'Koreksi'], $rows), class_filter());
}

function view_materi(): void
{
    global $in, $ip;
    render_editable_form('materi');
    $rows = [];
    foreach (q("SELECT m.*, c.nama kelas FROM materials m JOIN classes c ON c.id=m.class_id WHERE m.class_id IN ($in) ORDER BY m.created_at DESC", $ip) as $r) {
        $link = $r['file'] ? '<a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener" href="' . e($r['file']) . '"><i class="bi bi-link-45deg"></i> Tautan</a> ' : '';
        $rows[] = ['<b>' . e($r['judul']) . '</b><br><small class="text-secondary">' . e($r['deskripsi'] ?? '') . '</small>', e($r['kelas']), e(date('d/m/Y', strtotime($r['created_at']))), $link . dl_link('materi', (int)$r['id'], $r['berkas']) . ' ' . row_actions('materi', (int)$r['id'])];
    }
    card('Materi Pembelajaran', table_html(['Materi', 'Kelas', 'Diunggah', 'Aksi'], $rows), class_filter() . ' ' . (can_add('materi') ? add_button('materi') : ''));
}

function view_tugas(): void
{
    global $role, $sid, $in, $ip;
    if ($role !== 'mahasiswa') {
        tabs_nav(['tugas' => ['Daftar tugas', 'bi-pencil-square'], 'pengumpulan' => ['Pengumpulan & nilai', 'bi-inbox']], 'tugas');
    }
    render_editable_form('tugas');
    $rows = [];
    $sql = "SELECT a.*, c.nama kelas, sb.id sbid, sb.nilai, sb.komentar, sb.teks, sb.file sbfile, sb.link sblink, sb.terlambat, sb.dikumpulkan_pada,
            (SELECT COUNT(*) FROM submissions x WHERE x.assignment_id=a.id) jml
            FROM assignments a JOIN classes c ON c.id=a.class_id LEFT JOIN submissions sb ON sb.assignment_id=a.id AND sb.student_id=?
            WHERE a.class_id IN ($in) ORDER BY a.batas_waktu DESC";
    foreach (q($sql, array_merge([$sid], $ip)) as $r) {
        $over = strtotime($r['batas_waktu']) < time();
        $info = '<b>' . e($r['judul']) . '</b><br><small class="text-secondary">' . e($r['deskripsi'] ?? '') . '</small>';
        if ($role === 'mahasiswa') {
            $sub = $r['sbid'] ? ['id' => $r['sbid'], 'file' => $r['sbfile'], 'link' => $r['sblink'], 'teks' => $r['teks']] : null;
            $st = $r['sbid'] ? ($r['nilai'] !== null ? badge('Nilai ' . $r['nilai'], 'success') : badge('Terkirim', 'primary')) . ($r['terlambat'] ? ' ' . badge('Terlambat', 'warning') : '') : ($over ? badge('Belum dikumpulkan (lewat batas)', 'danger') : badge('Belum dikumpulkan', 'secondary'));
            $act = dl_link('tugas', (int)$r['id'], $r['lampiran'], 'Lampiran');
            if ($sub) $act .= ' ' . kumpul_ringkas($sub);
            if (!$r['sbid'] || $r['nilai'] === null) {
                $act .= '<details class="mt-2"><summary class="btn btn-sm btn-primary">' . ($r['sbid'] ? 'Kirim ulang' : 'Kumpulkan') . '</summary><div class="mt-2">' . form_kumpul($r, $sub) . '</div></details>';
            }
            if ($r['komentar']) $info .= '<br><small class="text-success">Komentar: ' . e($r['komentar']) . '</small>';
            $rows[] = [$info, e($r['kelas']), e(date('d/m/Y H:i', strtotime($r['batas_waktu']))), $st, $act];
        } else {
            $rows[] = [$info, e($r['kelas']), e(date('d/m/Y H:i', strtotime($r['batas_waktu']))), (int)$r['jml'] . ' terkumpul', dl_link('tugas', (int)$r['id'], $r['lampiran'], 'Lampiran') . ' ' . row_actions('tugas', (int)$r['id'])];
        }
    }
    card('Tugas', table_html(['Tugas', 'Kelas', 'Batas waktu', $role === 'mahasiswa' ? 'Status' : 'Pengumpulan', 'Aksi'], $rows), class_filter() . ' ' . (can_add('tugas') ? add_button('tugas') : ''));
}

function view_pengumpulan(): void
{
    global $in, $ip;
    tabs_nav(['tugas' => ['Daftar tugas', 'bi-pencil-square'], 'pengumpulan' => ['Pengumpulan & nilai', 'bi-inbox']], 'pengumpulan');
    $rows = [];
    foreach (q("SELECT sb.*, a.judul, a.batas_waktu, st.nama snama, c.kode FROM submissions sb JOIN assignments a ON a.id=sb.assignment_id
                JOIN students st ON st.id=sb.student_id JOIN classes c ON c.id=a.class_id WHERE a.class_id IN ($in) ORDER BY sb.dikumpulkan_pada DESC LIMIT 300", $ip) as $r) {
        $form = '<form method="post" class="d-flex gap-1 flex-wrap">' . csrf_in() . '<input type="hidden" name="aksi" value="nilai"><input type="hidden" name="id" value="' . $r['id'] . '">'
            . '<input class="form-control form-control-sm" type="number" min="0" max="100" name="nilai" value="' . e($r['nilai'] ?? '') . '" style="width:80px" required placeholder="0-100">'
            . '<input class="form-control form-control-sm" name="komentar" value="' . e($r['komentar'] ?? '') . '" placeholder="Komentar" style="width:160px"><button class="btn btn-sm btn-primary">Simpan</button></form>';
        $rows[] = [e($r['snama']) . '<br><small class="text-secondary">' . e($r['kode']) . '</small>', e($r['judul']), e(date('d/m/Y H:i', strtotime($r['dikumpulkan_pada']))) . ($r['terlambat'] ? '<br>' . badge('Terlambat', 'warning') : ''),
            ($r['teks'] ? '<small>' . e(mb_strimwidth($r['teks'], 0, 120, '...')) . '</small><br>' : '') . kumpul_ringkas($r), $form];
    }
    card('Pengumpulan Tugas', table_html(['Mahasiswa', 'Tugas', 'Waktu', 'Jawaban (file / tautan)', 'Nilai'], $rows), class_filter());
}

function view_evaluasi(): void
{
    global $role, $sid, $in, $ip;
    render_editable_form('evaluasi');
    $where = $role === 'mahasiswa' ? 'ev.student_id=?' : "ev.class_id IN ($in)";
    $par = $role === 'mahasiswa' ? [$sid] : $ip;
    $rows = [];
    $sum = 0; $n = 0;
    foreach (q("SELECT ev.*, st.nama snama, c.nama kelas FROM evaluations ev JOIN students st ON st.id=ev.student_id JOIN classes c ON c.id=ev.class_id WHERE $where ORDER BY ev.tanggal DESC LIMIT 300", $par) as $r) {
        $sum += $r['nilai']; $n++;
        $rows[] = [e(tgl($r['tanggal'], false)), e($r['snama']), e($r['kelas']), e($r['jenis']), '<b>' . (int)$r['nilai'] . '</b>', e($r['catatan'] ?? '-'), row_actions('evaluasi', (int)$r['id'])];
    }
    if ($n) stat_row([['bi-award', 'Rata-rata nilai', round($sum / $n, 1)], ['bi-journal-check', 'Jumlah penilaian', $n]]);
    card('Evaluasi dan Nilai', table_html(['Tanggal', 'Mahasiswa', 'Kelas', 'Jenis', 'Nilai', 'Catatan', 'Aksi'], $rows), class_filter() . ' ' . (can_add('evaluasi') ? add_button('evaluasi', 'Tambah nilai') : ''));
}

function view_laporan(): void
{
    global $in, $ip;
    tabs_nav(['laporan' => ['Per kelas', 'bi-bar-chart'], 'rekap' => ['Per mahasiswa', 'bi-table']], 'laporan');
    $rows = [];
    foreach (q("SELECT id,nama FROM classes WHERE id IN ($in) ORDER BY nama", $ip) as $c) {
        $cid = (int)$c['id'];
        $sesi = (int)q1("SELECT COUNT(*) FROM class_sessions WHERE class_id=? AND status<>'dibatalkan' AND tanggal<=CURDATE()", [$cid]);
        $att = ['hadir' => 0, 'izin' => 0, 'sakit' => 0, 'alfa' => 0];
        foreach (q('SELECT a.status, COUNT(*) n FROM attendances a JOIN class_sessions s ON s.id=a.session_id WHERE s.class_id=? GROUP BY a.status', [$cid]) as $r) $att[$r['status']] = (int)$r['n'];
        $tot = array_sum($att);
        $mhs = (int)q1("SELECT COUNT(*) FROM class_members WHERE class_id=? AND status='aktif'", [$cid]);
        $in_ = (int)q1("SELECT COALESCE(SUM(nominal),0) FROM cash_transactions WHERE class_id=? AND tipe='masuk' AND dibatalkan=0", [$cid]);
        $out = (int)q1("SELECT COALESCE(SUM(nominal),0) FROM cash_transactions WHERE class_id=? AND tipe='keluar' AND dibatalkan=0", [$cid]);
        $avg = q1('SELECT ROUND(AVG(nilai),1) FROM evaluations WHERE class_id=?', [$cid]);
        $rows[] = ['<b>' . e($c['nama']) . '</b>', $mhs, $sesi, $att['hadir'], $att['izin'], $att['sakit'], $att['alfa'], ($tot ? round($att['hadir'] / $tot * 100) : 0) . '%', money($in_ - $out), e($avg ?? '-')];
    }
    $exp = '<div class="d-flex flex-wrap gap-2"><a class="btn btn-primary btn-sm" href="route.php?m=laporan&export=absensi&format=xls"><i class="bi bi-file-earmark-excel"></i> Excel Absensi</a> <a class="btn btn-outline-primary btn-sm" href="route.php?m=laporan&export=kas&format=xls"><i class="bi bi-file-earmark-excel"></i> Excel Kas</a></div>';
    card('Laporan per Kelas', table_html(['Kelas', 'Mahasiswa', 'Pertemuan', 'Hadir', 'Izin', 'Sakit', 'Alfa', 'Kehadiran', 'Saldo kas', 'Rata-rata nilai'], $rows, false), $exp);
}

function export_laporan(string $jenis): never
{
    global $in, $ip;
    if ($jenis === 'absensi') {
        $headers = ['Kelas', 'Tanggal', 'NIM', 'Nama', 'Status'];
        $data = q("SELECT c.nama kelas, s.tanggal, st.nim, st.nama, a.status FROM attendances a JOIN class_sessions s ON s.id=a.session_id JOIN classes c ON c.id=s.class_id JOIN students st ON st.id=a.student_id WHERE s.class_id IN ($in) ORDER BY s.tanggal, st.nama", $ip);
    } else {
        $headers = ['Kelas', 'Tanggal', 'Tipe', 'Kategori', 'Nominal', 'Keterangan', 'Dibatalkan'];
        $data = q("SELECT c.nama, k.tanggal, k.tipe, k.kategori, k.nominal, k.keterangan, k.dibatalkan FROM cash_transactions k JOIN classes c ON c.id=k.class_id WHERE k.class_id IN ($in) ORDER BY k.tanggal", $ip);
    }

    if (($_GET['format'] ?? '') === 'xls') {
        // File SpreadsheetML/HTML yang dapat dibuka langsung oleh Microsoft Excel.
        header('Content-Type: application/vnd.ms-excel; charset=utf-8');
        header('Content-Disposition: attachment; filename="laporan_' . $jenis . '_' . date('Ymd') . '.xls"');
        echo "\xEF\xBB\xBF<table border=\"1\"><thead><tr>";
        foreach ($headers as $head) echo '<th>' . e($head) . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($data as $row) {
            echo '<tr>';
            foreach ($row as $value) echo '<td>' . e((string)($value ?? '')) . '</td>';
            echo '</tr>';
        }
        echo '</tbody></table>';
        exit;
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="laporan_' . $jenis . '_' . date('Ymd') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, $headers);
    foreach ($data as $row) fputcsv($out, $row);
    fclose($out);
    exit;
}

function view_rekap(): void
{
    global $in, $ip;
    tabs_nav(['laporan' => ['Per kelas', 'bi-bar-chart'], 'rekap' => ['Per mahasiswa', 'bi-table']], 'rekap');
    $students = q("SELECT DISTINCT st.id, st.nim, st.nama FROM class_members cm JOIN students st ON st.id=cm.student_id WHERE cm.class_id IN ($in) AND cm.status='aktif' ORDER BY st.nama", $ip);
    $att = [];
    foreach (q("SELECT a.student_id, a.status, COUNT(*) n FROM attendances a JOIN class_sessions s ON s.id=a.session_id WHERE s.class_id IN ($in) GROUP BY a.student_id, a.status", $ip) as $r) $att[$r['student_id']][$r['status']] = (int)$r['n'];
    $avg = array_column(q("SELECT student_id, ROUND(AVG(nilai),1) v FROM evaluations WHERE class_id IN ($in) GROUP BY student_id", $ip), 'v', 'student_id');
    $tugas = array_column(q("SELECT sb.student_id, COUNT(*) n FROM submissions sb JOIN assignments a ON a.id=sb.assignment_id WHERE a.class_id IN ($in) GROUP BY sb.student_id", $ip), 'n', 'student_id');
    $rows = [];
    foreach ($students as $s) {
        $a = $att[$s['id']] ?? [];
        $tot = array_sum($a);
        $pct = $tot ? round(($a['hadir'] ?? 0) / $tot * 100) : 0;
        $rows[] = [e($s['nim']), e($s['nama']), (int)($a['hadir'] ?? 0), (int)($a['izin'] ?? 0), (int)($a['sakit'] ?? 0), (int)($a['alfa'] ?? 0),
            badge($pct . '%', $pct >= 80 ? 'success' : ($pct >= 60 ? 'warning' : 'danger')), e($avg[$s['id']] ?? '-'), (int)($tugas[$s['id']] ?? 0)];
    }
    card('Rekap Mahasiswa', table_html(['NIM', 'Nama', 'Hadir', 'Izin', 'Sakit', 'Alfa', 'Kehadiran', 'Rata-rata nilai', 'Tugas terkumpul'], $rows), class_filter());
}

function view_notifikasi(): void
{
    global $uid;
    $rows = [];
    foreach (q('SELECT * FROM notifications WHERE user_id=? ORDER BY created_at DESC LIMIT 100', [$uid]) as $r)
        $rows[] = [($r['dibaca'] ? '' : badge('Baru', 'primary') . ' ') . '<b>' . e($r['judul']) . '</b><br><small class="text-secondary">' . e($r['isi'] ?? '') . '</small>',
            e(date('d/m/Y H:i', strtotime($r['created_at']))),
            ($r['tautan'] ? '<a class="btn btn-sm btn-outline-primary" href="' . e($r['tautan']) . '">Buka</a> ' : '') . (!$r['dibaca'] ? post_form('notifikasi', 'baca', ['id' => $r['id']], 'Tandai dibaca', 'btn-sm btn-outline-secondary') : '')];
    card('Notifikasi', table_html(['Notifikasi', 'Waktu', 'Aksi'], $rows, false, 'Belum ada notifikasi.'), post_form('notifikasi', 'baca_semua', [], 'Tandai semua dibaca', 'btn-sm btn-outline-primary'));
}

function view_pengaturan(): void
{
    $set = array_column(q('SELECT kunci,nilai FROM settings'), 'nilai', 'kunci');
    $h = '<form method="post" class="row g-3">' . csrf_in() . '<input type="hidden" name="aksi" value="simpan_pengaturan">'
        . field_wrap('Nama lembaga', input_html('text', 'nama_lembaga', $set['nama_lembaga'] ?? ''))
        . field_wrap('Nama penerima QRIS (simulasi)', input_html('text', 'qris_nama_penerima', $set['qris_nama_penerima'] ?? ''))
        . field_wrap('Nama asrama (kop surat izin)', input_html('text', 'nama_asrama', $set['nama_asrama'] ?? 'Asrama Putri'))
        . field_wrap('Penerima / pengurus asrama (surat izin)', input_html('text', 'pengurus_asrama', $set['pengurus_asrama'] ?? 'Pengurus Asrama Putri'));
    foreach (q('SELECT kode,label,nominal FROM permission_fees ORDER BY id') as $f)
        $h .= field_wrap('Tarif: ' . $f['label'] . ' (Rp)', '<input class="form-control" type="number" min="0" name="tarif[' . e($f['kode']) . ']" value="' . (int)$f['nominal'] . '" required>', 'col-md-4');
    $h .= '<div class="col-12"><button class="btn btn-primary">Simpan pengaturan</button></div></form>';
    card('Pengaturan Sistem', $h);
    view_profil();
}

function view_profil(): void
{
    global $u, $role;
    $acc = q('SELECT * FROM users WHERE id=?', [$u['id']])[0];
    $h = '<dl class="row mb-0"><dt class="col-sm-4">Nama</dt><dd class="col-sm-8">' . e($u['nama']) . '</dd><dt class="col-sm-4">Username</dt><dd class="col-sm-8">' . e($acc['username']) . '</dd>'
        . '<dt class="col-sm-4">Peran</dt><dd class="col-sm-8">' . e(role_label($role)) . '</dd><dt class="col-sm-4">Login terakhir</dt><dd class="col-sm-8">' . e($acc['last_login'] ?? '-') . '</dd></dl>';
    echo '<div class="row g-4"><div class="col-lg-5">';
    card('Akun saya', $h);
    echo '</div><div class="col-lg-7">';
    $f = '<form method="post" class="row g-3">' . csrf_in() . '<input type="hidden" name="aksi" value="ganti_pw">'
        . field_wrap('Password lama', '<input class="form-control" type="password" name="lama" required>', 'col-12')
        . field_wrap('Password baru (min. 8, huruf + angka)', '<input class="form-control" type="password" name="baru" required>')
        . field_wrap('Konfirmasi password baru', '<input class="form-control" type="password" name="konfirmasi" required>')
        . '<div class="col-12"><button class="btn btn-primary">Ganti password</button></div></form>';
    card('Ganti password', $f);
    echo '</div></div>';
}

// ==================================================
// 4. DISPATCHER
// ==================================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $ok = true;
    try {
        handle_post($key);
    } catch (Throwable $ex) {
        flash('danger', friendly_error($ex));
        $ok = false;
    }
    $keep = '';
    if (!empty($_GET['kelas'])) $keep .= '&kelas=' . (int)$_GET['kelas'];
    if ($key === 'absensi' && !empty($_POST['sesi'])) $keep .= '&sesi=' . (int)$_POST['sesi'];
    if (!$ok && (isset($_GET['edit']) || isset($_GET['tambah']))) {
        redirect('route.php?m=' . $key . '&' . http_build_query(array_intersect_key($_GET, array_flip(['edit', 'tambah', 'kelas']))));
    }
    back($key, $keep);
}

if ($key === 'laporan' && in_array($_GET['export'] ?? '', ['absensi', 'kas'], true)) export_laporan($_GET['export']);

if ($key === 'pembayaran') redirect('route.php?m=perizinan');

page_start($titles[$key]);
flash_show();

$view = 'view_' . $key;
if (function_exists($view)) {
    $view();
} else {
    echo '<div class="alert alert-warning">Halaman ini belum tersedia.</div>';
}

page_end();
