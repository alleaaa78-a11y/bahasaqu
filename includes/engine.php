<?php
// Mesin halaman data (tabel, form, aksi).
// Dipanggil dari admin/route.php, pengurus/route.php, mahasiswa/route.php.

require_once __DIR__ . '/layout.php';
require_once __DIR__ . '/upload.php';

$u = require_login();
$role = $u['role'];
$uid = (int)$u['id'];
$sid = (int)($u['student_id'] ?? 0);

$isStaff = in_array($role, ['admin', 'pengurus'], true);

$allIds = $role === 'admin'
    ? array_map('intval', array_column(q('SELECT id FROM classes'), 'id'))
    : $u['class_ids'];

$key = $_GET['m'] ?? '';

// Filter kelas
$ids = $allIds;

if (isset($_GET['kelas']) && in_array((int)$_GET['kelas'], $allIds, true)) {
    $ids = [(int)$_GET['kelas']];
}

[$in, $ip] = in_clause($ids);
[$inAll, $ipAll] = in_clause($allIds);

$own = $role === 'mahasiswa' ? ' AND st.id=?' : '';
$ownP = $role === 'mahasiswa' ? [$sid] : [];

// Perizinan yang belum dibayar sampai pertemuan dimulai otomatis kedaluwarsa
q("
    UPDATE payments p
    JOIN permissions m ON m.id=p.permission_id
    JOIN class_sessions s ON s.id=m.session_id
    SET p.status='kedaluwarsa', m.status='kedaluwarsa'
    WHERE p.status='menunggu_bayar'
    AND TIMESTAMP(s.tanggal,s.jam_mulai) < NOW()
");

function can_class(int $cid): bool {
    global $allIds;
    return in_array($cid, $allIds, true);
}

function notify(int $userId, string $judul, string $isi, string $link): void {
    q(
        'INSERT INTO notifications (user_id,judul,isi,tautan) VALUES (?,?,?,?)',
        [$userId, $judul, $isi, $link]
    );
}

function class_staff_users(int $cid): array {
    return array_map(
        'intval',
        array_column(
            q(
                'SELECT s.user_id
                 FROM staff s
                 JOIN staff_classes sc ON sc.staff_id=s.id
                 WHERE sc.class_id=?',
                [$cid]
            ),
            'user_id'
        )
    );
}

function set_attendance(
    int $sessionId,
    int $studentId,
    string $status,
    string $source,
    ?int $by,
    ?string $alasan = null
): void {

    $old = q(
        'SELECT status FROM attendances
         WHERE session_id=? AND student_id=?',
        [$sessionId, $studentId]
    )[0]['status'] ?? null;

    if ($old !== $status) {
        q(
            'INSERT INTO attendance_logs
             (session_id,student_id,status_lama,status_baru,alasan,diubah_oleh)
             VALUES (?,?,?,?,?,?)',
            [
                $sessionId,
                $studentId,
                $old,
                $status,
                $alasan ?? ($source === 'izin_otomatis'
                    ? 'Izin disetujui pengurus'
                    : null),
                $by
            ]
        );
    }

    q(
        "INSERT INTO attendances
         (session_id,student_id,status,sumber,dicatat_oleh)
         VALUES (?,?,?,?,?)
         ON DUPLICATE KEY UPDATE
         status=VALUES(status),
         sumber=VALUES(sumber),
         dicatat_oleh=VALUES(dicatat_oleh)",
        [$sessionId, $studentId, $status, $source, $by]
    );
}

// --------------------------------------------------
// OPSI FORM
// --------------------------------------------------

$classOpts = [];

foreach (
    q(
        "SELECT id,nama FROM classes
         WHERE id IN ($inAll)
         ORDER BY nama",
        $ipAll
    ) as $c
) {
    $classOpts[$c['id']] = $c['nama'];
}

$studentOpts = [];

foreach (
    q(
        "SELECT cm.class_id,s.id sid,s.nama,c.kode
         FROM class_members cm
         JOIN students s ON s.id=cm.student_id
         JOIN classes c ON c.id=cm.class_id
         WHERE cm.status='aktif'
         AND cm.class_id IN ($inAll)
         ORDER BY c.kode,s.nama",
        $ipAll
    ) as $r
) {
    $studentOpts[$r['class_id'] . ':' . $r['sid']] =
        $r['nama'] . ' (' . $r['kode'] . ')';
}

$futureSessions = [];

if ($role === 'mahasiswa') {
    foreach (
        q(
            "SELECT s.id,s.tanggal,c.nama
             FROM class_sessions s
             JOIN classes c ON c.id=s.class_id
             WHERE s.class_id IN ($inAll)
             AND s.status='terjadwal'
             AND TIMESTAMP(s.tanggal,s.jam_mulai) > NOW()
             AND NOT EXISTS (
                 SELECT 1 FROM permissions p
                 WHERE p.session_id=s.id
                 AND p.student_id=?
             )
             ORDER BY s.tanggal",
            array_merge($ipAll, [$sid])
        ) as $r
    ) {
        $futureSessions[$r['id']] =
            $r['nama'] . ' - ' . tgl($r['tanggal']);
    }
}

$bahasaOpts = [
    'inggris' => 'Inggris',
    'arab' => 'Arab'
];

$hariOpts = [
    1 => 'Senin',
    2 => 'Selasa',
    3 => 'Rabu',
    4 => 'Kamis',
    5 => 'Jumat',
    6 => 'Sabtu',
    7 => 'Minggu'
];

$targetOpts = [
    'semua' => 'Semua pengguna',
    'mahasiswa' => 'Mahasiswa saja',
    'pengurus' => 'Pengurus saja'
];

$S = ['admin', 'pengurus'];
$A = ['admin', 'pengurus', 'mahasiswa'];

$allStudentOpts = [];

if ($role === 'admin') {
    foreach (q('SELECT id,nim,nama FROM students ORDER BY nama') as $r) {
        $allStudentOpts[$r['id']] =
            $r['nama'] . ' (' . $r['nim'] . ')';
    }
}

$evalTypes = [
    'Kuis' => 'Kuis',
    'Ujian Lisan' => 'Ujian Lisan',
    'Ujian Tulis' => 'Ujian Tulis',
    'Penilaian Pengurus' => 'Penilaian Pengurus'
];

// Tabel yang boleh diedit/dihapus
$editable = [
    'mahasiswa' => [
        'table' => 'students',
        'scope' => null,
        'roles' => ['admin'],
        'fields' => [
            ['nim', 'NIM', 'text'],
            ['nama', 'Nama', 'text'],
            [
                'jenis_kelamin',
                'Jenis kelamin',
                'select',
                true,
                [
                    'L' => 'Laki-laki',
                    'P' => 'Perempuan'
                ]
            ],
            ['angkatan', 'Angkatan', 'number', false],
            ['kamar', 'Kamar', 'text', false],
            ['kontak', 'Kontak', 'text', false]
        ]
    ],

    'pengurus' => [
        'table' => 'staff',
        'scope' => null,
        'roles' => ['admin'],
        'fields' => [
            ['nama', 'Nama', 'text'],
            ['kontak', 'Kontak', 'text', false]
        ]
    ],

    'kelas' => [
        'table' => 'classes',
        'scope' => null,
        'roles' => ['admin'],
        'fields' => [
            ['nama', 'Nama kelas', 'text']
        ]
    ],

    'jadwal' => [
        'table' => 'schedules',
        'scope' => 'class_id',
        'roles' => ['admin'],
        'del' => true,
        'fields' => [
            ['hari', 'Hari', 'select', true, $hariOpts],
            ['jam_mulai', 'Jam mulai', 'time'],
            ['jam_selesai', 'Jam selesai (kosong = sampai selesai)', 'time', false],
            ['tempat', 'Tempat', 'text', false],
            ['pengajar', 'Pengajar', 'text', false],
            ['keterangan', 'Keterangan', 'text', false],
            [
                'aktif',
                'Status',
                'select',
                true,
                [
                    '1' => 'Aktif',
                    '0' => 'Nonaktif'
                ]
            ]
        ]
    ],

    'pengumuman' => [
        'table' => 'announcements',
        'scope' => 'class_id',
        'roles' => $S,
        'del' => true,
        'fields' => [
            ['judul', 'Judul', 'text'],
            ['isi', 'Isi', 'textarea'],
            ['target', 'Target penerima', 'select', true, $targetOpts],
            ['publish_at', 'Tanggal publikasi', 'datetime-local']
        ]
    ],

    'materi' => [
        'table' => 'materials',
        'scope' => 'class_id',
        'roles' => $S,
        'del' => true,
        'fields' => [
            ['judul', 'Judul', 'text'],
            ['deskripsi', 'Deskripsi', 'textarea', false],
            ['file', 'Tautan (https://...)', 'text', false]
        ]
    ],

    'tugas' => [
        'table' => 'assignments',
        'scope' => 'class_id',
        'roles' => $S,
        'del' => true,
        'fields' => [
            ['judul', 'Judul', 'text'],
            ['deskripsi', 'Deskripsi', 'textarea', false],
            ['batas_waktu', 'Batas waktu', 'datetime-local']
        ]
    ],

    'evaluasi' => [
        'table' => 'evaluations',
        'scope' => 'class_id',
        'roles' => $S,
        'del' => true,
        'fields' => [
            ['jenis', 'Jenis', 'select', true, $evalTypes],
            ['nilai', 'Nilai (0-100)', 'number'],
            ['catatan', 'Catatan', 'text', false],
            ['tanggal', 'Tanggal', 'date']
        ]
    ],

    'pertemuan' => [
        'table' => 'class_sessions',
        'scope' => 'class_id',
        'roles' => $S,
        'del' => true,
        'fields' => [
            ['topik', 'Topik', 'text', false],
            ['jam_mulai', 'Jam mulai', 'time'],
            ['jam_selesai', 'Jam selesai', 'time', false],
            ['tempat', 'Tempat', 'text', false],
            ['pengajar', 'Pengajar', 'text', false],
            [
                'status',
                'Status',
                'select',
                true,
                [
                    'terjadwal' => 'Terjadwal',
                    'berlangsung' => 'Berlangsung',
                    'selesai' => 'Selesai',
                    'dibatalkan' => 'Dibatalkan'
                ]
            ]
        ]
    ]
];

function editable_row(string $mk, int $id): array {
    global $editable, $role;

    $c = $editable[$mk] ?? null;

    if (!$c || !in_array($role, $c['roles'], true)) {
        throw new RuntimeException('Tidak berwenang.');
    }

    $row = q(
        "SELECT * FROM {$c['table']} WHERE id=?",
        [$id]
    )[0] ?? null;

    if (!$row) {
        throw new RuntimeException('Data tidak ditemukan.');
    }

    if ($c['scope']) {
        $cv = $row[$c['scope']];

        if (
            $cv === null
                ? $role !== 'admin'
                : !can_class((int)$cv)
        ) {
            throw new RuntimeException('Tidak berwenang atas data ini.');
        }
    }

    return [$c, $row];
}

$classOptsAll = ['' => 'Semua kelas'] + $classOpts;

/**
 * Jumlah data riwayat yang terikat pada akun.
 */
function user_history(array $usr): int {
    $id = (int)$usr['id'];
    $n = 0;

    if ($usr['role'] === 'mahasiswa') {
        $sid = (int)q1(
            'SELECT id FROM students WHERE user_id=?',
            [$id]
        );

        foreach (
            ['attendances', 'permissions', 'submissions', 'evaluations']
            as $tb
        ) {
            $n += (int)q1(
                "SELECT COUNT(*) FROM $tb WHERE student_id=?",
                [$sid]
            );
        }
    } else {
        $tables = [
            'attendances' => 'dicatat_oleh',
            'cash_transactions' => 'dibuat_oleh',
            'materials' => 'penulis_id',
            'announcements' => 'penulis_id',
            'assignments' => 'dibuat_oleh',
            'evaluations' => 'dinilai_oleh',
            'payments' => 'dikonfirmasi_oleh'
        ];

        foreach ($tables as $tb => $col) {
            $n += (int)q1(
                "SELECT COUNT(*) FROM $tb WHERE $col=?",
                [$id]
            );
        }
    }

    return $n;
}

// Pemroses aksi dan tampilan halaman menu.
require __DIR__ . '/pages.php';
