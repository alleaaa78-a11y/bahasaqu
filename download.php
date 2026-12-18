<?php
session_start();

require 'includes/helpers.php';

// Memeriksa apakah pengguna sudah login
$u = require_login();

// Mengambil data dari URL
$t = $_GET['t'] ?? '';
$id = $_GET['id'] ?? 0;

// Menyiapkan variabel
$sql = "";
$folder = "";

// Memeriksa jenis file
if ($t == "materi") {

    $sql = "SELECT berkas AS f, class_id AS c, NULL AS sid
            FROM materials WHERE id = ?";

    $folder = "materi";

} elseif ($t == "tugas") {

    $sql = "SELECT lampiran AS f, class_id AS c, NULL AS sid
            FROM assignments WHERE id = ?";

    $folder = "tugas";

} elseif ($t == "kumpul") {

    $sql = "SELECT sb.file AS f, a.class_id AS c,
            sb.student_id AS sid
            FROM submissions sb
            JOIN assignments a ON sb.assignment_id = a.id
            WHERE sb.id = ?";

    $folder = "pengumpulan";

} elseif ($t == "bayar") {

    $sql = "SELECT p.bukti AS f, s.class_id AS c,
            m.student_id AS sid
            FROM payments p
            JOIN permissions m ON p.permission_id = m.id
            JOIN class_sessions s ON m.session_id = s.id
            WHERE p.id = ?";

    $folder = "bukti";

} elseif ($t == "izin") {

    $sql = "SELECT m.bukti AS f, s.class_id AS c,
            m.student_id AS sid
            FROM permissions m
            JOIN class_sessions s ON m.session_id = s.id
            WHERE m.id = ?";

    $folder = "bukti";

} else {

    http_response_code(404);
    exit("Jenis file tidak ditemukan.");
}

// Memeriksa ID
if ($id < 1) {
    http_response_code(404);
    exit("File tidak ditemukan.");
}

// Mengambil data file dari database
$data = q($sql, [$id]);

if (count($data) == 0) {
    http_response_code(404);
    exit("File tidak ditemukan.");
}

$file = $data[0];

// Memeriksa apakah file tersedia
if (empty($file['f'])) {
    http_response_code(404);
    exit("File tidak ditemukan.");
}

// Memeriksa hak akses pengguna
$akses = false;

if ($u['role'] == "admin") {

    $akses = true;

} elseif ($file['sid'] != null) {

    if ($u['role'] == "mahasiswa") {

        if ($file['sid'] == $u['student_id']) {
            $akses = true;
        }

    } else {

        if (in_array($file['c'], $u['class_ids'])) {
            $akses = true;
        }
    }

} else {

    if (in_array($file['c'], $u['class_ids'])) {
        $akses = true;
    }
}

// Jika tidak memiliki akses
if ($akses == false) {
    http_response_code(403);
    exit("403 - Akses ditolak.");
}

// Menentukan lokasi file
$nama_file = basename($file['f']);

$path = __DIR__ . "/uploads/" . $folder . "/" . $nama_file;

// Memeriksa apakah file ada di folder
if (!file_exists($path)) {
    http_response_code(404);
    exit("File tidak ada di server.");
}

// Mengambil ekstensi file
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));

// Menentukan jenis file
$jenis_file = "application/octet-stream";
$inline = false;

if ($ext == "pdf") {
    $jenis_file = "application/pdf";
    $inline = true;

} elseif ($ext == "jpg" || $ext == "jpeg") {
    $jenis_file = "image/jpeg";
    $inline = true;

} elseif ($ext == "png") {
    $jenis_file = "image/png";
    $inline = true;

} elseif ($ext == "txt") {
    $jenis_file = "text/plain; charset=utf-8";
    $inline = true;
}

// Mengirim file ke browser
header("Content-Type: " . $jenis_file);
header("Content-Length: " . filesize($path));

if ($inline == true) {

    header("Content-Disposition: inline; filename=\"bahasaqu_" . $t . "_" . $id . "." . $ext . "\"");

} else {

    header("Content-Disposition: attachment; filename=\"bahasaqu_" . $t . "_" . $id . "." . $ext . "\"");
}

// Membuka atau mengunduh file
readfile($path);

?>
