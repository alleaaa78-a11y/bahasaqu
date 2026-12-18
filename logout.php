<?php require __DIR__ . '/includes/helpers.php';
if (user()) log_activity('logout');
$_SESSION = []; session_destroy(); redirect('login.php');
