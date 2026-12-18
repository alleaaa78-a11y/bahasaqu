<?php

require_once __DIR__ . '/../config/database.php';

// ==================================================
// 1. PENGATURAN ROOT
// ==================================================

// ROOT = awalan path menuju folder utama.
// Kosong jika file berada di root.
// Gunakan '../' jika file berada di folder admin/pengurus/mahasiswa.

if (!defined('ROOT')) {
    define('ROOT', '');
}


// ==================================================
// 2. PENGATURAN SESSION
// ==================================================

if (session_status() === PHP_SESSION_NONE) {

    // Cookie sesi berlaku selama browser terbuka.
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    ini_set('session.use_strict_mode', '1');

    session_start();
}


// ==================================================
// 3. FUNGSI KEAMANAN DAN FORMAT
// ==================================================

function e($s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}


function redirect(string $u): never
{
    header("Location: $u");
    exit;
}


function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}


function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_token() . '">';
}


function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(419);
        exit('Token tidak valid.');
    }
}


// ==================================================
// 4. FUNGSI ROLE DAN LOGIN
// ==================================================

function home_for(string $role): string
{
    return [
        'admin' => 'admin/dashboard.php',
        'pengurus' => 'pengurus/dashboard.php',
        'mahasiswa' => 'mahasiswa/dashboard.php'
    ][$role] ?? 'login.php';
}


function user(): ?array
{
    return $_SESSION['user'] ?? null;
}


function require_login(array $roles = []): array
{
    $u = user();

    if (!$u) {
        redirect(ROOT . 'login.php');
    }

    if ($roles && !in_array($u['role'], $roles, true)) {
        http_response_code(403);
        exit('403 - Akses ditolak.');
    }

    return $u;
}


// ==================================================
// 4b. PESAN SEKALI TAMPIL (FLASH)
// ==================================================

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function flash_show(): void
{
    foreach ($_SESSION['flash'] ?? [] as [$t, $m]) {
        echo '<div class="alert alert-' . e($t) . ' alert-dismissible fade show" role="alert">' . e($m)
            . '<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    unset($_SESSION['flash']);
}


// Lencana status (dipakai dasbor dan halaman data)
function badge(string $text, string $color = 'secondary'): string
{
    return '<span class="badge bg-' . e($color) . '">' . e($text) . '</span>';
}

function status_badge(string $s): string
{
    $map = [
        'hadir' => 'success', 'izin' => 'info', 'sakit' => 'warning', 'alfa' => 'danger',
        'diajukan' => 'warning', 'menunggu_bayar' => 'warning', 'menunggu_konfirmasi' => 'primary',
        'dikonfirmasi' => 'success', 'ditolak' => 'danger', 'kedaluwarsa' => 'secondary',
        'terjadwal' => 'primary', 'berlangsung' => 'success', 'selesai' => 'secondary', 'dibatalkan' => 'danger',
        'aktif' => 'success', 'nonaktif' => 'secondary', 'masuk' => 'success', 'keluar' => 'danger',
    ];
    return badge(ucwords(str_replace('_', ' ', $s)), $map[$s] ?? 'secondary');
}


// ==================================================
// 5. FUNGSI FORMAT UANG DAN TANGGAL
// ==================================================

function money($n): string
{
    return 'Rp' . number_format((float) $n, 0, ',', '.');
}


function tgl(string $d, bool $hari = true): string
{
    $h = [
        'Minggu',
        'Senin',
        'Selasa',
        'Rabu',
        'Kamis',
        'Jumat',
        'Sabtu'
    ];

    $b = [
        1 => 'Januari',
        'Februari',
        'Maret',
        'April',
        'Mei',
        'Juni',
        'Juli',
        'Agustus',
        'September',
        'Oktober',
        'November',
        'Desember'
    ];

    $t = new DateTime($d);

    return ($hari ? $h[(int) $t->format('w')] . ', ' : '')
        . $t->format('j') . ' '
        . $b[(int) $t->format('n')] . ' '
        . $t->format('Y');
}


// ==================================================
// 6. FUNGSI SQL
// ==================================================

function in_clause(array $ids): array
{
    $ids = $ids ?: [0];

    return [
        implode(',', array_fill(0, count($ids), '?')),
        array_values($ids)
    ];
}


function q(string $sql, array $p = []): array
{
    $statement = db()->prepare($sql);
    $statement->execute($p);

    return $statement->fetchAll();
}


function q1(string $sql, array $p = [])
{
    $statement = db()->prepare($sql);
    $statement->execute($p);

    return $statement->fetchColumn();
}

// Jalankan migrasi struktur database yang aman dan tidak menghapus data.
require_once __DIR__ . '/migrate.php';
ensure_schema();


/** Mengambil satu nilai dari tabel settings (dengan nilai bawaan). */
function setting(string $kunci, string $bawaan = ''): string
{
    $v = q1('SELECT nilai FROM settings WHERE kunci=?', [$kunci]);
    return ($v === false || $v === null || $v === '') ? $bawaan : (string)$v;
}


// ==================================================
// 7. LOG AKTIVITAS
// ==================================================

function log_activity(string $aksi, string $detail = ''): void
{
    q(
        'INSERT INTO activity_logs (user_id, aksi, detail, ip)
         VALUES (?, ?, ?, ?)',
        [
            user()['id'] ?? null,
            $aksi,
            $detail,
            $_SERVER['REMOTE_ADDR'] ?? null
        ]
    );
}


// ==================================================
// 8. VALIDASI PASSWORD
// ==================================================

function pw_error(string $p): ?string
{
    if (strlen($p) < 8) {
        return 'Password minimal 8 karakter.';
    }

    if (!preg_match('/[A-Za-z]/', $p) || !preg_match('/\d/', $p)) {
        return 'Password harus mengandung huruf dan angka.';
    }

    return null;
}


// ==================================================
// 9. SECURITY HEADER
// ==================================================

if (!headers_sent()) {

    header('X-Frame-Options: SAMEORIGIN');

    header('X-Content-Type-Options: nosniff');

    header('Referrer-Policy: same-origin');
}
