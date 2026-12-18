<?php
// Router halaman data untuk peran 'mahasiswa' (menu samping mengarah ke route.php?m=...).
define('ROOT', '../');
require __DIR__ . '/../includes/helpers.php';
require_login(['mahasiswa']);
require __DIR__ . '/../includes/engine.php';
