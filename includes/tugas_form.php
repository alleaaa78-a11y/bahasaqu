<?php
// Form pengumpulan tugas (unggah berkas + tautan) yang dipakai di halaman Tugas dan di dasbor mahasiswa.
require_once __DIR__ . '/helpers.php';

const TUGAS_EKSTENSI = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'jpg', 'jpeg', 'png', 'zip', 'txt', 'mp3', 'm4a'];

/** Merapikan tautan; menolak selain http/https. Mengembalikan null bila kosong. */
function url_aman(string $u): ?string
{
    $u = trim($u);
    if ($u === '') {
        return null;
    }
    if (!preg_match('~^[a-z][a-z0-9+.-]*://~i', $u)) {
        $u = 'https://' . $u;
    }
    $skema = strtolower((string)parse_url($u, PHP_URL_SCHEME));
    if (strlen($u) > 500 || !in_array($skema, ['http', 'https'], true) || !filter_var($u, FILTER_VALIDATE_URL)) {
        throw new RuntimeException('Tautan tidak valid. Contoh: https://drive.google.com/...');
    }
    return $u;
}

/**
 * Form kumpul tugas.
 * $a   = baris assignments, $sub = baris submissions milik mahasiswa (atau null)
 * $kembali = 'dashboard' bila form dikirim dari dasbor, $bahasa = tab bahasa dasbor.
 */
function form_kumpul(array $a, ?array $sub, string $kembali = '', string $bahasa = ''): string
{
    $id = (int)$a['id'];
    $h = '<form method="post" action="route.php?m=tugas" enctype="multipart/form-data" class="kumpul-form">' . csrf_field()
        . '<input type="hidden" name="aksi" value="kumpul"><input type="hidden" name="id" value="' . $id . '">';
    if ($kembali === 'dashboard') {
        $h .= '<input type="hidden" name="kembali" value="dashboard"><input type="hidden" name="kembali_q" value="' . e($bahasa) . '">';
    }

    $h .= '<label class="form-label small fw-semibold mb-1"><i class="bi bi-paperclip"></i> Unggah file</label>'
        . '<input class="form-control form-control-sm mb-1" type="file" name="berkas" accept=".' . implode(',.', TUGAS_EKSTENSI) . '">'
        . '<div class="form-text mt-0 mb-2">PDF, Word, PPT, Excel, gambar, ZIP, atau audio (MP3/M4A). Maks. 10 MB.'
        . (!empty($sub['file']) ? ' <span class="text-success">File sebelumnya tersimpan; unggah lagi untuk menggantinya.</span>' : '') . '</div>'

        . '<label class="form-label small fw-semibold mb-1"><i class="bi bi-link-45deg"></i> Atau tempel tautan</label>'
        . '<input class="form-control form-control-sm mb-2" type="text" inputmode="url" name="link" maxlength="500" '
        . 'placeholder="https://drive.google.com/... atau YouTube, Docs, dsb." value="' . e($sub['link'] ?? '') . '">'

        . '<label class="form-label small fw-semibold mb-1"><i class="bi bi-chat-left-text"></i> Catatan (opsional)</label>'
        . '<textarea class="form-control form-control-sm mb-2" name="teks" rows="2" placeholder="Jawaban singkat atau catatan untuk ustazah">' . e($sub['teks'] ?? '') . '</textarea>'
        . '<button class="btn btn-sm btn-primary"><i class="bi bi-send"></i> ' . ($sub ? 'Kirim ulang' : 'Kumpulkan') . '</button></form>';
    return $h;
}

/** Ringkasan apa yang sudah dikumpulkan (file / tautan) sebagai tombol kecil. */
function kumpul_ringkas(array $sub): string
{
    $h = '';
    if (!empty($sub['file']) && !empty($sub['id'])) {
        $h .= '<a class="btn btn-sm btn-outline-secondary me-1" href="' . ROOT . 'download.php?t=kumpul&id=' . (int)$sub['id'] . '"><i class="bi bi-paperclip"></i> File</a>';
    }
    if (!empty($sub['link'])) {
        $h .= '<a class="btn btn-sm btn-outline-secondary" target="_blank" rel="noopener noreferrer" href="' . e($sub['link']) . '"><i class="bi bi-link-45deg"></i> Tautan</a>';
    }
    return $h;
}
