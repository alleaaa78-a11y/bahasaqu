<?php
// Konfigurasi per bahasa: nama, tema, sapaan, istilah penilaian, dan fokus belajar.
// Ubah isi Arab / Inggris cukup di file ini.
$LANG = [
    'inggris' => ['nama' => 'Bahasa Inggris', 'cls' => 'eng', 'icon' => 'bi-chat-quote', 'sapa' => 'Welcome', 'tag' => 'Speaking, grammar, dan vocabulary setiap pekan.', 'pal' => ['#2563EB', '#38BDF8', '#F59E0B', '#EF4444', '#8B5CF6']],
    'arab'    => ['nama' => 'Bahasa Arab',    'cls' => 'arb', 'icon' => 'bi-book-half', 'sapa' => 'أهلاً وسهلاً', 'tag' => 'Mufradat, nahwu, dan muhadatsah setiap pekan.', 'pal' => ['#0F766E', '#D4A017', '#10B981', '#EF4444', '#8B5CF6']],
];

// Istilah penilaian & fokus belajar berbeda untuk tiap bahasa
$LANG['inggris']['istilah'] = ['Kuis' => 'Vocabulary Quiz', 'Ujian Lisan' => 'Speaking Test', 'Ujian Tulis' => 'Grammar & Writing Test', 'Penilaian Pengurus' => 'Penilaian Ustazah'];
$LANG['arab']['istilah']    = ['Kuis' => 'Kuis Mufradat', 'Ujian Lisan' => 'Muhadatsah (Lisan)', 'Ujian Tulis' => 'Nahwu & Kitabah (Tulis)', 'Penilaian Pengurus' => 'Penilaian Ustazah'];
$LANG['inggris']['fokus'] = [['bi-chat-dots', 'Speaking', 'Berbicara bahasa Inggris selama kegiatan kelas.'], ['bi-spellcheck', 'Grammar', 'Tenses dan struktur kalimat dasar.'], ['bi-card-text', 'Vocabulary', 'Kosakata baru setiap pertemuan.']];
$LANG['arab']['fokus']    = [['bi-mic', 'Muhadatsah', 'Percakapan sehari-hari berbahasa Arab.'], ['bi-journal-text', 'Nahwu & Sharaf', 'Kaidah kalimat dan perubahan kata.'], ['bi-card-list', 'Mufradat', 'Setoran kosakata baru setiap pekan.']];
function eval_name(string $jenis, string $bahasa): string
{
    global $LANG;

    return $LANG[$bahasa]['istilah'][$jenis] ?? $jenis;
}
function fokus_panel(string $view): string {
    global $LANG; if (!isset($LANG[$view])) return '';
    $h = ''; foreach ($LANG[$view]['fokus'] as [$ic, $t, $d]) $h .= '<div class="item"><i class="bi ' . $ic . ' me-2 text-primary"></i><b>' . e($t) . '</b><br><small>' . e($d) . '</small></div>';
    return $h;
}
