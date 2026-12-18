<?php
// Surat izin otomatis untuk asrama putri. Data diisi dari akun mahasiswa dan pengajuan izin; cetak lewat browser.
require_once __DIR__ . '/includes/helpers.php';

$u = require_login(['mahasiswa', 'pengurus', 'admin']);
$id = (int)($_GET['id'] ?? 0);

$d = q(
    "SELECT m.*, s.tanggal, s.jam_mulai, s.tempat, s.class_id, c.nama kelas, c.bahasa,
            st.nama snama, st.nim, st.kamar, st.jenis_kelamin,
            sf.nama pemutus
     FROM permissions m
     JOIN class_sessions s ON s.id = m.session_id
     JOIN classes c ON c.id = s.class_id
     JOIN students st ON st.id = m.student_id
     LEFT JOIN staff sf ON sf.user_id = m.diputuskan_oleh
     WHERE m.id = ?",
    [$id]
)[0] ?? null;

if (!$d) {
    http_response_code(404);
    exit('Surat tidak ditemukan.');
}

// Hak akses: mahasiswa hanya miliknya, ustazah hanya kelasnya, admin semua
$boleh = $u['role'] === 'admin'
    || ($u['role'] === 'mahasiswa' && (int)$d['student_id'] === (int)($u['student_id'] ?? 0))
    || ($u['role'] === 'pengurus' && in_array((int)$d['class_id'], $u['class_ids'], true));
if (!$boleh) {
    http_response_code(403);
    exit('403 - Akses ditolak.');
}

$lembaga = setting('nama_lembaga', 'BAHASAQU');
$asrama = setting('nama_asrama', 'Asrama Putri');
$pengurusAsrama = setting('pengurus_asrama', 'Pengurus ' . $asrama);

$romawi = [1 => 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'];
$tglAju = new DateTime($d['tanggal_pengajuan']);
$nomor = sprintf('%03d/IZIN/BQ/%s/%s', $d['id'], $romawi[(int)$tglAju->format('n')], $tglAju->format('Y'));

$label = [
    'dikonfirmasi' => ['DISETUJUI', 'ok'],
    'diajukan' => ['MENUNGGU PERSETUJUAN', 'wait'],
    'menunggu_bayar' => ['MENUNGGU PEMBAYARAN', 'wait'],
    'menunggu_konfirmasi' => ['MENUNGGU KONFIRMASI BAYAR', 'wait'],
    'ditolak' => ['DITOLAK', 'no'],
    'kedaluwarsa' => ['KEDALUWARSA', 'no'],
][$d['status']] ?? [strtoupper($d['status']), 'wait'];

$jenis = $d['jenis'] === 'sakit' ? 'izin sakit' : 'izin';
$disetujui = $d['status'] === 'dikonfirmasi';
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Surat Izin <?= e($nomor) ?> - <?= e($d['snama']) ?></title>
<style>
  :root { --ink:#111827; --muted:#6b7280; }
  * { box-sizing: border-box; }
  body { margin:0; background:#e5e7eb; color:var(--ink); font-family:"Times New Roman", Times, serif; font-size:12.5pt; line-height:1.55; }
  .bar { max-width:210mm; margin:14px auto 0; display:flex; gap:8px; justify-content:space-between; align-items:center; font-family:system-ui, sans-serif; font-size:14px; padding:0 4px; }
  .bar a, .bar button { font:inherit; padding:8px 14px; border-radius:8px; border:1px solid #cbd5e1; background:#fff; color:#111827; text-decoration:none; cursor:pointer; }
  .bar button { background:#1d4ed8; color:#fff; border-color:#1d4ed8; }
  .kertas { position:relative; width:210mm; min-height:297mm; margin:12px auto 30px; background:#fff; padding:20mm 22mm; box-shadow:0 6px 24px rgba(0,0,0,.15); }
  .kop { text-align:center; border-bottom:3px double #111827; padding-bottom:10px; margin-bottom:18px; }
  .kop b { font-size:16pt; letter-spacing:.5px; }
  .kop div { font-size:11pt; color:#374151; }
  h1 { text-align:center; font-size:13.5pt; text-decoration:underline; margin:0; }
  .nomor { text-align:center; font-size:11.5pt; margin-bottom:16px; }
  table.data { margin:4px 0 10px 24px; border-collapse:collapse; }
  table.data td { padding:1px 6px 1px 0; vertical-align:top; }
  p { margin:0 0 10px; text-align:justify; }
  .ttd { display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px; margin-top:34px; text-align:center; font-size:11.5pt; }
  .ttd .kosong { height:70px; display:flex; align-items:center; justify-content:center; }
  .ttd .nama { font-weight:bold; text-decoration:underline; }
  .cap { display:inline-block; border:2px solid; padding:2px 10px; font:bold 10.5pt system-ui, sans-serif; letter-spacing:1px; transform:rotate(-6deg); }
  .cap.ok { color:#15803d; } .cap.wait { color:#b45309; } .cap.no { color:#b91c1c; }
  .lampiran { margin-top:18px; font-size:10.5pt; color:var(--muted); }
  @media print {
    body { background:#fff; }
    .bar { display:none; }
    .kertas { margin:0; box-shadow:none; width:auto; min-height:0; padding:0; }
    @page { size:A4; margin:20mm 22mm; }
  }
  @media (max-width: 800px) { .kertas { width:auto; padding:16px; min-height:0; margin:8px; } .ttd { grid-template-columns:1fr; } }
</style>
</head>
<body>
<div class="bar">
  <a href="javascript:history.back()">&larr; Kembali</a>
  <button type="button" onclick="window.print()">Unduh / Simpan Surat sebagai PDF</button>
</div>

<div class="kertas">
  <div class="kop">
    <b><?= e(strtoupper($lembaga)) ?></b>
    <div><?= e(strtoupper($asrama)) ?></div>
    <div>Sekretariat Kelas Bahasa Inggris &amp; Arab</div>
  </div>

  <h1>SURAT IZIN TIDAK MENGIKUTI KELAS BAHASA</h1>
  <div class="nomor">Nomor: <?= e($nomor) ?></div>

  <p>Kepada Yth.<br><b><?= e($pengurusAsrama) ?></b><br>di tempat</p>

  <p>Dengan hormat, saya yang bertanda tangan di bawah ini:</p>
  <table class="data">
    <tr><td>Nama</td><td>:</td><td><b><?= e($d['snama']) ?></b></td></tr>
    <tr><td>NIM</td><td>:</td><td><?= e($d['nim']) ?></td></tr>
    <tr><td>Kamar</td><td>:</td><td><?= e($d['kamar'] ?: '-') ?></td></tr>
    <tr><td>Kelas</td><td>:</td><td><?= e($d['kelas']) ?></td></tr>
  </table>

  <p>Bersama surat ini saya mengajukan <b><?= e($jenis) ?></b> tidak dapat mengikuti kegiatan <b><?= e($d['kelas']) ?></b>
     pada hari/tanggal <b><?= e(tgl($d['tanggal'])) ?></b>, pukul <?= e(substr($d['jam_mulai'], 0, 5)) ?> WIB<?= $d['tempat'] ? ', bertempat di ' . e($d['tempat']) : '' ?>,
     dengan alasan:</p>
  <p style="margin-left:24px"><i><?= nl2br(e($d['alasan'])) ?></i></p>

  <p>Demikian surat izin ini saya buat dengan sebenarnya. Atas perhatian dan kebijaksanaannya, saya ucapkan terima kasih.</p>

  <div class="ttd">
    <div>Mengetahui,<br><?= e($pengurusAsrama) ?><div class="kosong"></div><span class="nama">(..............................)</span></div>
    <div>Ustazah Pengajar<div class="kosong"><span class="cap <?= e($label[1]) ?>"><?= e($label[0]) ?></span></div>
      <span class="nama"><?= $disetujui && $d['pemutus'] ? e($d['pemutus']) : '(..............................)' ?></span>
      <?php if ($disetujui && $d['diputuskan_pada']): ?><br><small><?= e(date('d/m/Y H:i', strtotime($d['diputuskan_pada']))) ?></small><?php endif; ?>
    </div>
    <div><?= e(tgl($tglAju->format('Y-m-d'), false)) ?><br>Pemohon<div class="kosong"></div><span class="nama"><?= e($d['snama']) ?></span></div>
  </div>

  <?php if ($d['status'] === 'ditolak' && $d['alasan_tolak']): ?>
    <div class="lampiran">Catatan penolakan: <?= e($d['alasan_tolak']) ?></div>
  <?php endif; ?>
  <?php if ($d['bukti']): ?>
    <div class="lampiran">Lampiran: bukti/surat keterangan (tersimpan di sistem).</div>
  <?php endif; ?>
</div>
</body>
</html>
