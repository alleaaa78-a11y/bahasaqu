<?php
// Router halaman data untuk peran 'pengurus' (menu samping mengarah ke route.php?m=...).
define('ROOT', '../');
require __DIR__ . '/../includes/helpers.php';
require_login(['pengurus']);
require __DIR__ . '/../includes/engine.php';
