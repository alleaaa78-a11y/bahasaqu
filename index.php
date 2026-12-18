<?php
session_start();

if (!isset($_SESSION['user'])) {
    header("Location: login.php");
    exit;
}

$role = $_SESSION['user']['role'];

switch ($role) {
    case 'admin':
        header("Location: admin/dashboard.php");
        break;

    case 'pengurus':
        header("Location: pengurus/dashboard.php");
        break;

    case 'mahasiswa':
        header("Location: mahasiswa/dashboard.php");
        break;

    default:
        session_destroy();
        header("Location: login.php");
        break;
}

exit;
?>