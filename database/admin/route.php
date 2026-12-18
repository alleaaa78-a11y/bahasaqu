<?php
// Router halaman data untuk peran 'admin' (menu samping mengarah ke route.php?m=...).
define('ROOT', '../');
require __DIR__ . '/../includes/helpers.php';
require_login(['admin']);
require __DIR__ . '/../includes/engine.php';
