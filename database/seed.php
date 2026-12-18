<?php
/**
 * Seeder BAHASAQU v2 - mengisi SEMUA tabel dengan data contoh yang saling konsisten.
 *
 *   php database/seed.php           -> hanya jalan jika database masih kosong
 *   php database/seed.php --fresh   -> kosongkan semua data lalu isi ulang
 *
 * Isi: 1 admin, 2 pengurus, 57 mahasiswa unik (Inggris 34, Arab 30, 7 orang di keduanya),
 * pertemuan 8 minggu lalu + 4 minggu ke depan, absensi, perizinan, pembayaran QRIS (simulasi),
 * kas, materi, tugas + pengumpulan, evaluasi, pengumuman, notifikasi, dan log aktivitas.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Jalankan melalui terminal/CMD.\\n");
}
require __DIR__ . '/../config/database.php';
$pdo = db();
mt_srand(2026); // hasil selalu sama setiap dijalankan

$fresh = in_array('--fresh', $argv ?? [], true);
if (!$fresh && $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
    exit("Database sudah berisi data. Jalankan dengan --fresh untuk mengosongkan lalu mengisi ulang.\n");
}
// Data dasar dari bahasaqu.sql (kelas, tarif, jadwal) ikut dikosongkan lalu diisi ulang oleh seeder ini.
{
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
    $tables = [
        'cash_audits', 'attendance_logs', 'activity_logs', 'notifications',
        'evaluations', 'submissions', 'assignments', 'materials',
        'announcements', 'cash_transactions', 'payments', 'permissions',
        'permission_fees', 'attendances', 'class_sessions', 'schedules',
        'class_members', 'staff_classes', 'staff', 'students', 'classes',
        'users', 'settings'
    ];

    foreach ($tables as $table) {
        $pdo->exec("TRUNCATE TABLE $table");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
}

function ins(PDO $pdo, string $sql, array $p): int
{
    $pdo->prepare($sql)->execute($p);
    return (int) $pdo->lastInsertId();
}
function pick(array $a)
{
    return $a[mt_rand(0, count($a) - 1)];
}
function weighted(array $w): string
{
    $r = mt_rand(1, array_sum($w));

    foreach ($w as $k => $v) {
        $r -= $v;

        if ($r <= 0) {
            return $k;
        }
    }

    return array_key_last($w);
}

$pdo->beginTransaction();
try {
    $today = new DateTime('today');
    $now = new DateTime();

    // ---------- Pengaturan & tarif ----------
    $pdo->exec("INSERT INTO settings (kunci,nilai) VALUES ('timezone','Asia/Jakarta'),('payment_deadline','pertemuan_mulai'),('qris_mode','simulasi'),('nama_lembaga','BAHASAQU Asrama'),('qris_nama_penerima','BAHASAQU KAS KELAS'),('nama_asrama','Asrama Putri'),('pengurus_asrama','Pengurus Asrama Putri')");
    $pdo->exec("INSERT INTO permission_fees (kode,label,nominal) VALUES ('izin_h2','Izin H-2 atau lebih awal',3000),('izin_h1','Izin H-1',5000),('sakit','Izin sakit',0)");
    $fee = ['izin_h2' => 3000, 'izin_h1' => 5000, 'sakit' => 0];

    // ---------- Kelas & jadwal ----------
    $eng = ins($pdo, 'INSERT INTO classes (kode,nama,bahasa) VALUES (?,?,?)', ['ENG', 'Kelas Bahasa Inggris', 'inggris']);
    $arb = ins($pdo, 'INSERT INTO classes (kode,nama,bahasa) VALUES (?,?,?)', ['ARB', 'Kelas Bahasa Arab', 'arab']);
    $schE = ins($pdo, 'INSERT INTO schedules (class_id,hari,jam_mulai,keterangan) VALUES (?,?,?,?)', [$eng, 2, '19:30:00', 'Setiap malam Selasa, sampai selesai']);
    $schA = ins($pdo, 'INSERT INTO schedules (class_id,hari,jam_mulai,keterangan) VALUES (?,?,?,?)', [$arb, 3, '19:30:00', 'Setiap malam Rabu, sampai selesai']);
    $classes = [
        $eng => ['sch' => $schE, 'dow' => 2, 'topics' => ['Greeting & Introduction','Daily Routine','Simple Present Tense','Describing People','Asking for Directions','Past Tense Stories','Listening Practice','Speaking Club','Vocabulary Building','Reading Comprehension','Mini Presentation','Review & Quiz']],
        $arb => ['sch' => $schA, 'dow' => 3, 'topics' => ['Ta\'aruf (Perkenalan)','Mufradat Yaumiyyah','Dhamir (Kata Ganti)','Isim dan Fi\'il','Jumlah Ismiyyah','Jumlah Fi\'liyyah','Muhadatsah','Qira\'ah Sederhana','Huruf Jar','Idhafah','Latihan Menulis (Kitabah)','Muraja\'ah & Kuis']],
    ];

    // ---------- Admin & pengurus ----------
    $mkUser = fn(string $u, string $p, string $r): int => ins($pdo, 'INSERT INTO users (username,password_hash,role) VALUES (?,?,?)', [$u, password_hash($p, PASSWORD_DEFAULT), $r]);
    $adminId = $mkUser('admin', 'Admin#2026', 'admin');
    $staff = []; // class_id => user_id
    foreach ([['pengurus_eng', 'Pengurus Inggris', '081200000001', $eng], ['pengurus_arb', 'Pengurus Arab', '081200000002', $arb]] as [$un, $nm, $hp, $cid]) {
        $uid = $mkUser($un, 'Pengurus#2026', 'pengurus');
        $sid = ins($pdo, 'INSERT INTO staff (user_id,nama,kontak) VALUES (?,?,?)', [$uid, $nm, $hp]);
        $pdo->prepare('INSERT INTO staff_classes (staff_id,class_id) VALUES (?,?)')->execute([$sid, $cid]);
        $staff[$cid] = $uid;
    }

    // ---------- Mahasiswa: 34 Inggris, 30 Arab, 7 di keduanya = 57 orang unik ----------
    $both = [['Aditya Pratama','L'],['Aisyah Putri','P'],['Andi Saputra','L'],['Aulia Rahma','P'],['Bagas Maulana','L'],['Rafli Hidayat','L'],['Nabila Azzahra','P']];
    $onlyEng = [['Citra Lestari','P'],['Dimas Ramadhan','L'],['Fajar Nugroho','L'],['Farah Nabila','P'],['Fikri Hidayat','L'],['Intan Permata','P'],['Kevin Alexander','L'],['Laila Safitri','P'],['Maya Anggraini','P'],['Naufal Akbar','L'],['Nisa Khairunnisa','P'],['Rizky Firmansyah','L'],['Salsabila Zahra','P'],['Tegar Wibowo','L'],['Zahra Amalia','P'],['Gilang Permana','L'],['Putri Ayu','P'],['Reza Pahlevi','L'],['Silvia Anjani','P'],['Hendra Wijaya','L'],['Melati Kusuma','P'],['Arif Budiman','L'],['Dinda Prameswari','P'],['Yoga Prasetyo','L'],['Nova Rahayu','P'],['Wahyu Setiawan','L'],['Tiara Wulandari','P']];
    $onlyArb = [['Abdul Aziz','L'],['Ahmad Fauzan','L'],['Amira Hasanah','P'],['Anisa Maulida','P'],['Bilal Hakim','L'],['Dewi Safitri','P'],['Fauzi Rahman','L'],['Hana Fadhilah','P'],['Hasan Abdullah','L'],['Ibrahim Malik','L'],['Jihan Azzahra','P'],['Khalid Ramadhan','L'],['Maryam Nadhira','P'],['Miftahul Jannah','P'],['Muhammad Rafi','L'],['Nadia Rahmawati','P'],['Omar Faruq','L'],['Rania Zahira','P'],['Salman Alfarizi','L'],['Yusuf Ibrahim','L'],['Zaki Mubarok','L'],['Syifa Kamila','P'],['Faris Hakim','L']];
    $people = [];
    foreach ($both as $p) $people[] = [$p[0], $p[1], [$eng, $arb]];
    foreach ($onlyEng as $p) $people[] = [$p[0], $p[1], [$eng]];
    foreach ($onlyArb as $p) $people[] = [$p[0], $p[1], [$arb]];

    $members = [$eng => [], $arb => []]; // class_id => [student_id => user_id]
    $studentName = [];
    foreach ($people as $i => [$nama, $jk, $cls]) {
        $no = $i + 1;
        $uid = $mkUser(sprintf('mhs%03d', $no), 'Mahasiswa#2026', 'mahasiswa');
        $angkatan = pick([2023, 2024, 2025]);
        $sid = ins($pdo, 'INSERT INTO students (user_id,nim,nama,jenis_kelamin,angkatan,kamar,kontak) VALUES (?,?,?,?,?,?,?)',
            [$uid, sprintf('%d%04d', $angkatan, $no), $nama, $jk, $angkatan, ($jk === 'L' ? 'A-' : 'B-') . (100 + mt_rand(1, 30)), '0812' . sprintf('%08d', 30000000 + $no * 7919)]);
        $studentName[$sid] = $nama;
        foreach ($cls as $cid) {
            $pdo->prepare('INSERT INTO class_members (student_id,class_id,joined_at) VALUES (?,?,?)')->execute([$sid, $cid, $today->format('Y') . '-07-20']);
            $members[$cid][$sid] = $uid;
        }
    }

    // ---------- Pertemuan: 8 minggu lalu (selesai) + 4 minggu ke depan ----------
    $sessions = [];
    foreach ($classes as $cid => $c) {
        $d = clone $today;
        while ((int)$d->format('N') !== $c['dow']) $d->modify('-1 day');
        if ($d >= $today) $d->modify('-7 days');
        $d->modify('-49 days'); // 8 pertemuan lampau (termasuk $d terakhir) + 4 mendatang
        for ($w = 0; $w < 12; $w++) {
            $past = $d < $today;
            $sid = ins($pdo, 'INSERT INTO class_sessions (class_id,schedule_id,tanggal,jam_mulai,topik,status) VALUES (?,?,?,?,?,?)',
                [$cid, $c['sch'], $d->format('Y-m-d'), '19:30:00', $c['topics'][$w], $past ? 'selesai' : 'terjadwal']);
            $sessions[$cid][] = ['id' => $sid, 'date' => clone $d, 'past' => $past];
            $d->modify('+7 days');
        }
    }

    // ---------- Absensi, perizinan, pembayaran, kas biaya izin ----------
    $payCounter = 0;
    $cashIns = $pdo->prepare('INSERT INTO cash_transactions (class_id,tipe,kategori,nominal,keterangan,tanggal,payment_id,dibuat_oleh) VALUES (?,?,?,?,?,?,?,?)');
    $notif = $pdo->prepare('INSERT INTO notifications (user_id,judul,isi,tautan,dibaca,created_at) VALUES (?,?,?,?,?,?)');
    $reasonsIzin = ['Ada keperluan keluarga','Mengikuti kegiatan kampus','Ada praktikum yang bentrok','Mengurus berkas administrasi','Menghadiri acara organisasi'];
    $reasonsSakit = ['Demam dan flu','Sakit kepala','Sakit perut','Kurang enak badan, istirahat'];

    foreach ($classes as $cid => $c) {
        foreach ($sessions[$cid] as $ses) {
            if (!$ses['past']) continue;
            foreach ($members[$cid] as $stId => $stUser) {
                $st = weighted(['hadir' => 80, 'izin' => 9, 'sakit' => 5, 'alfa' => 6]);
                $source = 'pengurus';
                if ($st === 'izin' || $st === 'sakit') {
                    $source = 'izin_otomatis';
                    $daysBefore = $st === 'sakit' ? 0 : pick([1, 2, 2, 3, 4]);
                    $submitted = (clone $ses['date'])->modify("-{$daysBefore} days")->setTime(mt_rand(8, 17), mt_rand(0, 59));
                    $kode = $st === 'sakit' ? 'sakit' : ($daysBefore >= 2 ? 'izin_h2' : 'izin_h1');
                    $biaya = $fee[$kode];
                    $permId = ins($pdo, 'INSERT INTO permissions (session_id,student_id,jenis,alasan,biaya_terkunci,tanggal_pengajuan,status) VALUES (?,?,?,?,?,?,?)',
                        [$ses['id'], $stId, $st, pick($st === 'sakit' ? $reasonsSakit : $reasonsIzin), $biaya, $submitted->format('Y-m-d H:i:s'), 'dikonfirmasi']);
                    if ($biaya > 0) {
                        $payCounter++;
                        $ref = sprintf('BQ-%s-%04d', $submitted->format('Ymd'), $payCounter);
                        $paidAt = (clone $submitted)->modify('+' . mt_rand(5, 120) . ' minutes');
                        $confirmAt = (clone $paidAt)->modify('+1 hour');
                        $payId = ins($pdo, "INSERT INTO payments (permission_id,referensi,nominal,metode,mode,status,dikonfirmasi_oleh,dikonfirmasi_pada,created_at) VALUES (?,?,?,'QRIS','simulasi','dikonfirmasi',?,?,?)",
                            [$permId, $ref, $biaya, $staff[$cid], $confirmAt->format('Y-m-d H:i:s'), $submitted->format('Y-m-d H:i:s')]);
                        $cashIns->execute([$cid, 'masuk', 'Biaya Izin', $biaya, 'Biaya izin ' . $studentName[$stId] . ' (' . $ref . ')', $confirmAt->format('Y-m-d'), $payId, $staff[$cid]]);
                    }
                }
                $pdo->prepare('INSERT INTO attendances (session_id,student_id,status,sumber,dicatat_oleh) VALUES (?,?,?,?,?)')
                    ->execute([$ses['id'], $stId, $st, $source, $source === 'pengurus' ? $staff[$cid] : null]);
            }
        }
        // Perizinan untuk pertemuan mendatang: berbagai status alur
        $future = array_values(array_filter($sessions[$cid], fn($s) => !$s['past']));
        $ids = array_keys($members[$cid]);
        $flow = [['izin', 'menunggu_bayar'], ['izin', 'menunggu_konfirmasi'], ['sakit', 'dikonfirmasi'], ['izin', 'ditolak'], ['izin', 'diajukan']];
        foreach ($flow as $k => [$jenis, $status]) {
            $stId = $ids[($k * 3 + 1) % count($ids)];
            $ses = $future[$k % 2];
            $submitted = (clone $today)->setTime(9, 15);
            $kode = $jenis === 'sakit' ? 'sakit' : 'izin_h2';
            $biaya = $fee[$kode];
            $permId = ins($pdo, 'INSERT INTO permissions (session_id,student_id,jenis,alasan,biaya_terkunci,tanggal_pengajuan,status) VALUES (?,?,?,?,?,?,?)',
                [$ses['id'], $stId, $jenis, pick($jenis === 'sakit' ? $reasonsSakit : $reasonsIzin), $biaya, $submitted->format('Y-m-d H:i:s'), $status]);
            if ($biaya > 0 && in_array($status, ['menunggu_bayar', 'menunggu_konfirmasi', 'ditolak'], true)) {
                $payCounter++;
                $ref = sprintf('BQ-%s-%04d', $today->format('Ymd'), $payCounter);
                ins($pdo, "INSERT INTO payments (permission_id,referensi,nominal,metode,mode,status,alasan_tolak,created_at) VALUES (?,?,?,'QRIS','simulasi',?,?,?)",
                    [$permId, $ref, $biaya, $status, $status === 'ditolak' ? 'Bukti pembayaran tidak sesuai nominal' : null, $submitted->format('Y-m-d H:i:s')]);
            }
            if ($status === 'dikonfirmasi') $pdo->prepare("INSERT INTO attendances (session_id,student_id,status,sumber) VALUES (?,?,?,'izin_otomatis')")->execute([$ses['id'], $stId, $jenis]);
            $notif->execute([$members[$cid][$stId], 'Status perizinan: ' . str_replace('_', ' ', $status), 'Pertemuan ' . $ses['date']->format('d-m-Y'), 'route.php?m=perizinan', 0, $submitted->format('Y-m-d H:i:s')]);
            if ($status === 'menunggu_konfirmasi') $notif->execute([$staff[$cid], 'Pembayaran izin menunggu konfirmasi', $studentName[$stId], 'route.php?m=pembayaran', 0, $submitted->format('Y-m-d H:i:s')]);
        }
    }

    // ---------- Kas: iuran, donasi, pengeluaran ----------
    foreach ([$eng, $arb] as $cid) {
        $start = (clone $today)->modify('-8 weeks');
        $cashIns->execute([$cid, 'masuk', 'Iuran', 100000, 'Iuran awal semester', $start->format('Y-m-d'), null, $staff[$cid]]);
        $cashIns->execute([$cid, 'masuk', 'Donasi', 150000, 'Donasi alumni asrama', (clone $start)->modify('+2 weeks')->format('Y-m-d'), null, $staff[$cid]]);
        $cashIns->execute([$cid, 'keluar', 'Konsumsi', 85000, 'Konsumsi pertemuan evaluasi', (clone $start)->modify('+4 weeks')->format('Y-m-d'), null, $staff[$cid]]);
        $cashIns->execute([$cid, 'keluar', 'Perlengkapan', 60000, 'Spidol, kertas, dan fotokopi materi', (clone $start)->modify('+5 weeks')->format('Y-m-d'), null, $staff[$cid]]);
        $cashIns->execute([$cid, 'keluar', 'Lainnya', 25000, 'Salah catat (dibatalkan)', (clone $start)->modify('+6 weeks')->format('Y-m-d'), null, $staff[$cid]]);
        $pdo->exec("UPDATE cash_transactions SET dibatalkan=1 WHERE class_id=$cid AND keterangan LIKE 'Salah catat%'");
    }

    // ---------- Pengumuman ----------
    $ann = $pdo->prepare('INSERT INTO announcements (class_id,judul,isi,penulis_id,created_at) VALUES (?,?,?,?,?)');
    $ann->execute([null, 'Selamat datang di BAHASAQU', 'Sistem manajemen kelas Bahasa Inggris dan Arab asrama kini aktif. Cek jadwal dan absensi secara berkala.', $adminId, (clone $today)->modify('-8 weeks')->format('Y-m-d 08:00:00')]);
    $ann->execute([null, 'Aturan perizinan', 'Izin H-2 atau lebih awal Rp3.000, izin H-1 Rp5.000, izin sakit gratis. Pembayaran sebelum pertemuan dimulai.', $adminId, (clone $today)->modify('-7 weeks')->format('Y-m-d 09:00:00')]);
    $ann->execute([$eng, 'English Day', 'Pekan ini kelas Inggris wajib berbicara bahasa Inggris selama kegiatan berlangsung.', $staff[$eng], (clone $today)->modify('-3 weeks')->format('Y-m-d 18:00:00')]);
    $ann->execute([$arb, 'Setoran mufradat', 'Setiap peserta menyiapkan 10 mufradat baru untuk pertemuan berikutnya.', $staff[$arb], (clone $today)->modify('-2 weeks')->format('Y-m-d 18:30:00')]);
    $ann->execute([null, 'Jadwal pekan evaluasi', 'Pekan depan ada kuis singkat di kedua kelas. Mohon hadir tepat waktu.', $adminId, (clone $today)->modify('-1 day')->format('Y-m-d 10:00:00')]);

    // ---------- Materi ----------
    $mat = $pdo->prepare('INSERT INTO materials (class_id,judul,deskripsi,file,penulis_id,created_at) VALUES (?,?,?,?,?,?)');
    $materi = [
        $eng => [['Modul 1: Greeting & Introduction','Ungkapan sapaan dan perkenalan diri.'],['Modul 2: Simple Present Tense','Rumus dan contoh kalimat kebiasaan.'],['Modul 3: Describing People','Kosakata sifat dan penampilan.'],['Modul 4: Asking for Directions','Dialog bertanya arah.']],
        $arb => [['Modul 1: Ta\'aruf','Perkenalan dasar dalam bahasa Arab.'],['Modul 2: Dhamir','Kata ganti huwa, hiya, anta, anti, dan lainnya.'],['Modul 3: Jumlah Ismiyyah','Susunan mubtada dan khabar.'],['Modul 4: Mufradat Yaumiyyah','Kosakata aktivitas harian.']],
    ];
    foreach ($materi as $cid => $list) foreach ($list as $k => [$j, $d]) $mat->execute([$cid, $j, $d, null, $staff[$cid], (clone $today)->modify('-' . (8 - $k * 2) . ' weeks')->format('Y-m-d 12:00:00')]);

    // ---------- Tugas, pengumpulan, evaluasi ----------
    $sub = $pdo->prepare('INSERT INTO submissions (assignment_id,student_id,teks,dikumpulkan_pada,terlambat,nilai,komentar) VALUES (?,?,?,?,?,?,?)');
    $ev = $pdo->prepare('INSERT INTO evaluations (class_id,student_id,jenis,nilai,catatan,tanggal,dinilai_oleh) VALUES (?,?,?,?,?,?,?)');
    $tasks = [
        $eng => [['Self Introduction','Tulis perkenalan diri 100 kata.',-35],['My Daily Routine','Ceritakan rutinitas harian dalam 8 kalimat.',-14],['Describe Your Friend','Deskripsikan teman terdekatmu.',6]],
        $arb => [['Ta\'aruf Singkat','Tulis perkenalan diri 5 kalimat.',-35],['Latihan Dhamir','Lengkapi 10 kalimat dengan dhamir yang tepat.',-14],['Mufradat Pekan Ini','Susun 5 kalimat dari mufradat baru.',6]],
    ];
    foreach ($tasks as $cid => $list) {
        foreach ($list as [$judul, $desc, $offset]) {
            $due = (clone $today)->modify(($offset >= 0 ? '+' : '') . $offset . ' days')->setTime(23, 59);
            $aid = ins($pdo, 'INSERT INTO assignments (class_id,judul,deskripsi,batas_waktu,dibuat_oleh) VALUES (?,?,?,?,?)', [$cid, $judul, $desc, $due->format('Y-m-d H:i:s'), $staff[$cid]]);
            if ($offset >= 0) continue;
            foreach ($members[$cid] as $stId => $_) {
                if (mt_rand(1, 100) <= 12) continue;
                $late = mt_rand(1, 100) <= 10;
                $at = (clone $due)->modify($late ? '+' . mt_rand(3, 30) . ' hours' : '-' . mt_rand(2, 72) . ' hours');
                $nilai = $late ? mt_rand(60, 80) : mt_rand(70, 98);
                $sub->execute([$aid, $stId, 'Jawaban ' . $studentName[$stId] . ' untuk "' . $judul . '".', $at->format('Y-m-d H:i:s'), $late ? 1 : 0, $nilai, $nilai >= 85 ? 'Bagus sekali.' : ($nilai >= 70 ? 'Sudah baik, perbanyak latihan.' : 'Perlu perbaikan struktur kalimat.')]);
            }
        }
        foreach ([['Kuis', -28], ['Ujian Lisan', -14], ['Penilaian Pengurus', -7]] as [$jenis, $off]) {
            foreach ($members[$cid] as $stId => $_) {
                $ev->execute([$cid, $stId, $jenis, mt_rand(65, 98), $jenis === 'Penilaian Pengurus' ? 'Keaktifan dan sikap belajar' : null, (clone $today)->modify("$off days")->format('Y-m-d'), $staff[$cid]]);
            }
        }
    }

    // ---------- Log aktivitas & notifikasi pengumuman ----------
    $log = $pdo->prepare('INSERT INTO activity_logs (user_id,aksi,detail,ip,created_at) VALUES (?,?,?,?,?)');
    $log->execute([$adminId, 'login', null, '127.0.0.1', (clone $now)->modify('-3 hours')->format('Y-m-d H:i:s')]);
    $log->execute([$staff[$eng], 'login', null, '127.0.0.1', (clone $now)->modify('-2 hours')->format('Y-m-d H:i:s')]);
    $log->execute([$staff[$eng], 'catat absensi', 'Kelas ENG pertemuan terakhir', '127.0.0.1', (clone $now)->modify('-90 minutes')->format('Y-m-d H:i:s')]);
    $log->execute([$staff[$arb], 'tambah pengumuman', 'Setoran mufradat', '127.0.0.1', (clone $now)->modify('-1 hour')->format('Y-m-d H:i:s')]);
    $log->execute([$adminId, 'seed', 'Data contoh dibuat', '127.0.0.1', $now->format('Y-m-d H:i:s')]);
    $sent = [];
    foreach ($members as $cid => $list) foreach ($list as $stId => $uid) {
        if (isset($sent[$uid])) continue; $sent[$uid] = 1;
        $notif->execute([$uid, 'Pengumuman baru', 'Jadwal pekan evaluasi', 'route.php?m=pengumuman', mt_rand(0, 1), (clone $today)->modify('-1 day')->format('Y-m-d 10:00:00')]);
    }

    $pdo->commit();
    echo "Seeder selesai.\n";
    foreach (['users','students','class_members','class_sessions','attendances','permissions','payments','cash_transactions','materials','assignments','submissions','evaluations','announcements','notifications'] as $t)
        printf("  %-18s %d\n", $t, $pdo->query("SELECT COUNT(*) FROM $t")->fetchColumn());
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    exit('Seeder gagal: ' . $e->getMessage() . "\n");
}
