<?php
/** Tambah 5 akun/data mahasiswa contoh secara aman dan dapat dijalankan ulang.
 * CMD dari folder proyek: php database/tambah_mahasiswa_contoh.php
 * Username demo001-demo005, password awal DemoMhs#2026
 * Tidak menghapus atau mengubah data mahasiswa/admin yang sudah ada.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Jalankan melalui CMD/Terminal.\n");
}
require __DIR__ . '/../config/database.php';
$pdo = db();
$people = [
    ['demo001','DEMO2026001','Aditya Pratama','L',2026,'A-101','081200000101','ENG'],
    ['demo002','DEMO2026002','Aisyah Putri','P',2026,'B-102','081200000102','ENG'],
    ['demo003','DEMO2026003','Fajar Nugroho','L',2026,'A-103','081200000103','ARB'],
    ['demo004','DEMO2026004','Nabila Azzahra','P',2026,'B-104','081200000104','ARB'],
    ['demo005','DEMO2026005','Rizky Firmansyah','L',2026,'A-105','081200000105','ENG'],
];
try {
    $pdo->beginTransaction();
    $pdo->exec("INSERT IGNORE INTO classes (kode,nama,bahasa) VALUES ('ENG','Kelas Bahasa Inggris','inggris'),('ARB','Kelas Bahasa Arab','arab')");
    $classIds = [];
    foreach (['ENG','ARB'] as $kode) {
        $st = $pdo->prepare('SELECT id FROM classes WHERE kode=?');
        $st->execute([$kode]);
        $classIds[$kode] = (int)$st->fetchColumn();
        if (!$classIds[$kode]) throw new RuntimeException("Kelas {$kode} tidak ditemukan.");
    }
    $findUser = $pdo->prepare('SELECT id,role FROM users WHERE username=?');
    $addUser = $pdo->prepare("INSERT INTO users (username,password_hash,role,status) VALUES (?,?,'mahasiswa','aktif')");
    $addStudent = $pdo->prepare('INSERT INTO students (user_id,nim,nama,jenis_kelamin,angkatan,kamar,kontak) VALUES (?,?,?,?,?,?,?)');
    $findStudent = $pdo->prepare('SELECT id FROM students WHERE user_id=?');
    $addMember = $pdo->prepare("INSERT IGNORE INTO class_members (student_id,class_id,status,joined_at) VALUES (?,?,'aktif',CURDATE())");
    $hash = password_hash('DemoMhs#2026', PASSWORD_DEFAULT);
    $added = 0;
    foreach ($people as [$username,$nim,$nama,$jk,$angkatan,$kamar,$kontak,$kode]) {
        $findUser->execute([$username]);
        $user = $findUser->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            $addUser->execute([$username,$hash]);
            $userId = (int)$pdo->lastInsertId();
        } else {
            if ($user['role'] !== 'mahasiswa') throw new RuntimeException("Username {$username} sudah dipakai role lain.");
            $userId = (int)$user['id'];
        }
        $findStudent->execute([$userId]);
        $studentId = (int)$findStudent->fetchColumn();
        if (!$studentId) {
            $addStudent->execute([$userId,$nim,$nama,$jk,$angkatan,$kamar,$kontak]);
            $studentId = (int)$pdo->lastInsertId();
            $added++;
        }
        $addMember->execute([$studentId,$classIds[$kode]]);
    }
    $pdo->commit();
    echo "Selesai. Data mahasiswa contoh baru ditambahkan: {$added}\n";
    echo "Akun: demo001 sampai demo005\nPassword awal: DemoMhs#2026\n";
    echo "Data yang sudah ada tidak dihapus. Ganti password setelah login.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    fwrite(STDERR, "Gagal: " . $e->getMessage() . "\n");
    exit(1);
}
