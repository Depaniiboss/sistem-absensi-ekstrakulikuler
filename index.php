<?php
declare(strict_types=1);

session_start();
$user = $_SESSION['user'] ?? null;
if (!$user) {
    header('Location: auth/login.php');
    exit;
}
if (($user['role'] ?? '') === 'admin') {
    header('Location: admin/index.php');
    exit;
}
require __DIR__ . '/index/index.php';
