<?php
// Fungsi bantu unggah berkas (materi, tugas, pengumpulan, bukti pembayaran).
// File disimpan di folder uploads/<jenis>/ dengan nama acak; unduh lewat download.php.

require_once __DIR__ . '/helpers.php';

/**
 * Simpan satu berkas dari $_FILES[$field].
 * Mengembalikan nama berkas tersimpan, null jika tidak ada berkas, atau melempar RuntimeException jika tidak valid.
 */
function simpan_upload(string $field, string $folder, array $ekstensi = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'jpg', 'jpeg', 'png'], int $maxMb = 5): ?string
{
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    $f = $_FILES[$field];

    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Berkas gagal diunggah (kode ' . $f['error'] . ').');
    }

    if ($f['size'] > $maxMb * 1024 * 1024) {
        throw new RuntimeException("Ukuran berkas maksimal {$maxMb} MB.");
    }

    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $ekstensi, true)) {
        throw new RuntimeException('Jenis berkas tidak diizinkan. Gunakan: ' . implode(', ', $ekstensi) . '.');
    }

    $dir = __DIR__ . '/../uploads/' . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        throw new RuntimeException('Folder unggahan tidak dapat dibuat.');
    }

    $nama = bin2hex(random_bytes(12)) . '.' . $ext;

    if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $nama)) {
        throw new RuntimeException('Berkas tidak dapat disimpan.');
    }

    return $nama;
}
