<?php
// Pemroses aksi (POST) dan tampilan halaman data untuk route.php?m=...
// Dipanggil di akhir includes/engine.php. Semua variabel konfigurasi (mis. $editable,
// $classOpts, $studentOpts) berasal dari engine.php.

require_once __DIR__ . '/upload.php';

// ==================================================
// 1. PESAN (FLASH) DAN KOMPONEN KECIL
// ==================================================

function back(string $key, string $extra = ''): never
{
    // Aksi dari dashboard kembali ke dashboard (daftar putih, bukan alamat bebas)
    if (($_POST['kembali'] ?? '') === 'dashboard') {
        redirect('dashboard.php' . (!empty($_POST['kembali_q']) ? '?' . http_build_query(['bahasa' => (string)$_POST['kembali_q']]) : ''));
    }
    // Pembayaran dan pengumpulan sudah menyatu di halaman induknya
    $key = ['pembayaran' => 'perizinan'][$key] ?? $key;
    redirect('route.php?m=' . $key . $extra);
}

function csrf_in(): string
{
    return csrf_field();
}

function post_form(string $key, string $aksi, array $hidden, string $label, string $cls = 'btn-sm btn-outline-primary', string $confirm = ''): string
{
    $h = '<form method="post" class="d-inline"' . ($confirm ? ' data-confirm="' . e($confirm) . '"' : '') . '>' . csrf_in()
        . '<input type="hidden" name="aksi" value="' . e($aksi) . '">';
    foreach ($hidden as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    return $h . '<button class="btn ' . $cls . '">' . $label . '</button></form>';
}

/** Tabel data dengan pencarian, filter status, dan pagination (dikendalikan assets/js/script.js). */
function table_html(array $head, array $rows, bool $searchable = true, string $empty = 'Belum ada data.'): string
{
    $h = '';
    if ($searchable) {
        $h .= '<div class="row g-2 mb-3"><div class="col-md-5"><input class="form-control" data-table-search placeholder="Cari data..."></div>'
            . '<div class="col-md-4"><select class="form-select" data-table-status><option value="">Semua status</option></select></div>'
            . '<div class="col-md-3"><select class="form-select" data-table-size><option>10</option><option>25</option><option>50</option></select></div></div>';
    }
    $h .= '<div class="table-responsive"><table class="table table-hover align-middle"' . ($searchable ? ' id="tbl"' : '') . '><thead><tr>';
    foreach ($head as $c) $h .= '<th>' . e($c) . '</th>';
    $h .= '</tr></thead><tbody>';
    foreach ($rows as $r) {
        $h .= '<tr>';
        foreach ($r as $cell) $h .= '<td>' . $cell . '</td>';
        $h .= '</tr>';
    }
    if (!$rows) $h .= '<tr class="empty-row"><td colspan="' . count($head) . '" class="text-center text-secondary py-4">' . e($empty) . '</td></tr>';
    $h .= '</tbody></table></div>';
    if ($searchable) $h .= '<div class="d-flex justify-content-between align-items-center"><small id="tbl-info" class="text-secondary"></small><ul class="pagination pagination-sm m-0" id="tbl-pager"></ul></div>';
    return $h;
}

function card(string $title, string $body, string $right = ''): void
{
    echo '<div class="cardx mb-4" style="height:auto"><div class="d-flex justify-content-between align-items-center mb-3"><h6 class="m-0">'
        . e($title) . '</h6><div>' . $right . '</div></div>' . $body . '</div>';
}

function class_filter(): string
{
    global $allIds, $classOpts, $key;
    if (count($allIds) < 2) return '';
    $h = '<form method="get" class="d-inline-flex gap-2"><input type="hidden" name="m" value="' . e($key) . '">'
        . '<select name="kelas" class="form-select form-select-sm" onchange="this.form.submit()"><option value="">Semua kelas</option>';
    foreach ($classOpts as $id => $n) $h .= '<option value="' . (int)$id . '"' . ((int)($_GET['kelas'] ?? 0) === (int)$id ? ' selected' : '') . '>' . e($n) . '</option>';
    return $h . '</select></form>';
}

function add_button(string $key, string $label = 'Tambah'): string
{
    return '<a class="btn btn-primary btn-sm" href="route.php?m=' . e($key) . '&tambah=1"><i class="bi bi-plus-lg"></i> ' . e($label) . '</a>';
}

function stat_row(array $stats): void
{
    echo '<div class="row g-3 mb-4">';
    foreach ($stats as $i => [$icon, $label, $val]) render_stat($icon, $label, $val, $i === 0);
    echo '</div>';
}

function input_html(string $type, string $name, $val, array $opts = [], bool $req = true): string
{
    $r = $req ? ' required' : '';
    $n = 'name="' . e($name) . '"';
    if ($type === 'textarea') return '<textarea class="form-control" rows="3" ' . $n . $r . '>' . e($val) . '</textarea>';
    if ($type === 'select') {
        $h = '<select class="form-select" ' . $n . $r . '>';
        foreach ($opts as $k => $l) $h .= '<option value="' . e($k) . '"' . ((string)$val === (string)$k ? ' selected' : '') . '>' . e($l) . '</option>';
        return $h . '</select>';
    }
    if ($type === 'datetime-local' && $val) $val = str_replace(' ', 'T', substr((string)$val, 0, 16));
    return '<input class="form-control" type="' . e($type) . '" ' . $n . ' value="' . e($val) . '"' . $r . '>';
}

function field_wrap(string $label, string $html, string $col = 'col-md-6'): string
{
    return '<div class="' . $col . '"><label class="form-label">' . e($label) . '</label>' . $html . '</div>';
}

function post_val(string $name): string
{
    return trim((string) ($_POST[$name] ?? ''));
}

// ==================================================
// 2. PERAN, DAN IZIN AKSES HALAMAN
// ==================================================

$allowedKeys = [];
$titles = [];
foreach (menu_for($role) as $m) {
    parse_str((string)parse_url($m[2], PHP_URL_QUERY), $qs);
    if (!empty($qs['m'])) {
        $allowedKeys[] = $qs['m'];
        $titles[$qs['m']] = $m[0];
    }
}
$allowedKeys = array_merge($allowedKeys, hidden_keys($role));
$titles += [
    'notifikasi' => 'Notifikasi', 'pengurus' => 'Pengguna', 'pengguna' => 'Pengguna', 'pertemuan' => 'Pertemuan',
    'jadwal' => 'Jadwal', 'rekap' => 'Laporan', 'profil' => 'Profil', 'absensi' => 'Absensi', 'pengumpulan' => 'Tugas',
    'pembayaran' => 'Perizinan',
];

if (!in_array($key, $allowedKeys, true)) {
    http_response_code(404);
    page_start('Halaman tidak ditemukan');
    echo '<div class="alert alert-warning">Halaman tidak tersedia untuk akun ini.</div>';
    page_end();
    exit;
}

// ==================================================
// 3. SIMPAN / HAPUS UNTUK TABEL $editable
// ==================================================

function collect_fields(array $cfg): array
{
    $data = [];
    foreach ($cfg['fields'] as $f) {
        [$name, $label, $type] = $f;
        $req = $f[3] ?? true;
        $opts = $f[4] ?? [];
        $v = post_val($name);
        if ($v === '') {
            if ($req) throw new RuntimeException($label . ' wajib diisi.');
            $data[$name] = null;
            continue;
        }
        if ($type === 'select' && !array_key_exists($v, $opts)) throw new RuntimeException($label . ' tidak valid.');
        if ($type === 'number' && !is_numeric($v)) throw new RuntimeException($label . ' harus berupa angka.');
        if ($type === 'datetime-local') $v = str_replace('T', ' ', $v) . (strlen($v) === 16 ? ':00' : '');
        if ($type === 'time' && strlen($v) === 5) $v .= ':00';
        $data[$name] = $v;
    }
    return $data;
}

function save_editable(string $key): void
{
    global $editable, $u, $role, $classOpts, $studentOpts;
    $cfg = $editable[$key] ?? null;
    if (!$cfg || !in_array($role, $cfg['roles'], true)) throw new RuntimeException('Tidak berwenang.');

    $id = (int)($_POST['id'] ?? 0);
    $data = collect_fields($cfg);

    if (isset($data['nilai']) && ($data['nilai'] < 0 || $data['nilai'] > 100)) throw new RuntimeException('Nilai harus 0-100.');

    // Berkas unggahan opsional
    $fileCol = ['materi' => ['berkas', 'materi'], 'tugas' => ['lampiran', 'tugas']][$key] ?? null;
    if ($fileCol && ($name = simpan_upload('berkas', $fileCol[1])) !== null) $data[$fileCol[0]] = $name;

    if ($id) {
        editable_row($key, $id);
        $set = implode(',', array_map(fn($c) => "$c=?", array_keys($data)));
        q("UPDATE {$cfg['table']} SET $set WHERE id=?", array_merge(array_values($data), [$id]));
        log_activity('ubah_' . $key, "id=$id");
        flash('success', 'Data berhasil diperbarui.');
        return;
    }

    if (!in_array($key, ['jadwal', 'pertemuan', 'pengumuman', 'materi', 'tugas', 'evaluasi'], true)) throw new RuntimeException('Data baru untuk menu ini ditambahkan lewat form khusus.');

    // Kelas tujuan
    $cid = post_val('class_id');
    if ($key === 'evaluasi') {
        $sel = post_val('siswa');
        if (!isset($studentOpts[$sel])) throw new RuntimeException('Mahasiswa tidak valid.');
        [$cid, $sidv] = array_map('intval', explode(':', $sel));
        $data['student_id'] = $sidv;
        $data['dinilai_oleh'] = (int)$u['id'];
    }
    if ($cid === '' && $key === 'pengumuman' && $role === 'admin') {
        $data['class_id'] = null;
    } else {
        $cid = (int)$cid;
        if (!can_class($cid)) throw new RuntimeException('Kelas tidak valid.');
        $data['class_id'] = $cid;
    }
    if ($key === 'pertemuan') {
        $tgl = post_val('tanggal');
        if (!$tgl) throw new RuntimeException('Tanggal wajib diisi.');
        $data['tanggal'] = $tgl;
    }
    if (in_array($key, ['pengumuman', 'materi'], true)) $data['penulis_id'] = (int)$u['id'];
    if ($key === 'tugas') $data['dibuat_oleh'] = (int)$u['id'];

    $cols = implode(',', array_keys($data));
    $ph = implode(',', array_fill(0, count($data), '?'));
    q("INSERT INTO {$cfg['table']} ($cols) VALUES ($ph)", array_values($data));
    $newId = (int)db()->lastInsertId();
    log_activity('tambah_' . $key, "id=$newId");

    // Pemberitahuan untuk anggota kelas
    if (in_array($key, ['pengumuman', 'materi', 'tugas'], true) && !empty($data['class_id'])) {
        $label = ['pengumuman' => 'Pengumuman baru', 'materi' => 'Materi baru', 'tugas' => 'Tugas baru'][$key];
        foreach (q("SELECT s.user_id FROM class_members cm JOIN students s ON s.id=cm.student_id WHERE cm.class_id=? AND cm.status='aktif'", [$data['class_id']]) as $r)
            notify((int)$r['user_id'], $label, (string)$data['judul'], 'route.php?m=' . $key);
    }
    flash('success', 'Data berhasil ditambahkan.');
}

function delete_editable(string $key): void
{
    global $editable;
    $id = (int)($_POST['id'] ?? 0);
    [$cfg] = editable_row($key, $id);
    if (empty($cfg['del'])) throw new RuntimeException('Data ini tidak dapat dihapus.');
    q("DELETE FROM {$cfg['table']} WHERE id=?", [$id]);
    log_activity('hapus_' . $key, "id=$id");
    flash('success', 'Data dihapus.');
}

/** Form tambah/ubah untuk modul $editable. */
function editable_form(string $key, ?array $row): void
{
    global $editable, $classOpts, $studentOpts, $classOptsAll, $role;
    $cfg = $editable[$key];
    $multipart = in_array($key, ['materi', 'tugas'], true) ? ' enctype="multipart/form-data"' : '';
    $h = '<form method="post"' . $multipart . ' class="row g-3">' . csrf_in() . '<input type="hidden" name="aksi" value="simpan">';
    if ($row) $h .= '<input type="hidden" name="id" value="' . (int)$row['id'] . '">';
    if (!$row) {
        if ($key === 'evaluasi') {
            $h .= field_wrap('Mahasiswa', input_html('select', 'siswa', '', $studentOpts));
        } elseif (in_array($key, ['jadwal', 'pertemuan', 'pengumuman', 'materi', 'tugas'], true)) {
            $opts = ($key === 'pengumuman' && $role === 'admin') ? $classOptsAll : $classOpts;
            $h .= field_wrap('Kelas', input_html('select', 'class_id', '', $opts));
        }
        if ($key === 'pertemuan') $h .= field_wrap('Tanggal', input_html('date', 'tanggal', date('Y-m-d')));
    }
    foreach ($cfg['fields'] as $f) {
        [$name, $label, $type] = $f;
        $val = $row[$name] ?? ($key === 'evaluasi' && $name === 'tanggal' ? date('Y-m-d') : '');
        if ($key === 'pengumuman' && $name === 'publish_at' && !$row) $val = date('Y-m-d H:i');
        $col = $type === 'textarea' ? 'col-12' : 'col-md-6';
        $h .= field_wrap($label, input_html($type, $name, $val, $f[4] ?? [], $f[3] ?? true), $col);
    }
    if ($multipart) $h .= field_wrap('Berkas (opsional, maks. 5 MB)', '<input class="form-control" type="file" name="berkas">', 'col-12');
    $h .= '<div class="col-12"><button class="btn btn-primary">Simpan</button> <a class="btn btn-light" href="route.php?m=' . e($key) . '">Batal</a></div></form>';
    card($row ? 'Ubah data' : 'Tambah data', $h);
}

function wants_form(string $key): bool
{
    global $editable, $role;
    $cfg = $editable[$key] ?? null;
    return $cfg && in_array($role, $cfg['roles'], true) && (isset($_GET['tambah']) || isset($_GET['edit']));
}

function render_editable_form(string $key): bool
{
    if (!wants_form($key)) return false;
    $row = null;
    if (isset($_GET['edit'])) {
        try {
            [, $row] = editable_row($key, (int) $_GET['edit']);
        } catch (Throwable $ex) {
            flash('danger', $ex->getMessage());
            flash_show();
            return false;
        }
    } elseif ($key === 'kelas' || $key === 'mahasiswa' || $key === 'pengurus') {
        return false;
    }
    editable_form($key, $row);
    return true;
}

function row_actions(string $key, int $id, bool $canDel = true): string
{
    global $editable, $role;
    $cfg = $editable[$key] ?? null;
    if (!$cfg || !in_array($role, $cfg['roles'], true)) return '';
    $h = '<a class="btn btn-sm btn-outline-primary" href="route.php?m=' . e($key) . '&edit=' . $id . '"><i class="bi bi-pencil"></i></a> ';
    if ($canDel && !empty($cfg['del'])) $h .= post_form($key, 'hapus', ['id' => $id], '<i class="bi bi-trash"></i>', 'btn-sm btn-outline-danger', 'Hapus data ini?');
    return $h;
}

function can_add(string $key): bool
{
    global $editable, $role;
    return isset($editable[$key]) && in_array($role, $editable[$key]['roles'], true);
}

function dl_link(string $t, int $id, $file, string $label = 'Unduh'): string
{
    return $file ? '<a class="btn btn-sm btn-outline-secondary" href="' . ROOT . 'download.php?t=' . e($t) . '&id=' . $id . '"><i class="bi bi-download"></i> ' . e($label) . '</a>' : '';
}

require __DIR__ . '/pages_modul.php';
