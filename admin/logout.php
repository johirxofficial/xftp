<?php
declare(strict_types=1);

require dirname(__DIR__) . '/inc/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Location: ' . (ctg_is_admin() ? 'index.php' : 'login.php'), true, 302);
    exit;
}

ctg_csrf_require();
ctg_admin_logout();
header('Location: login.php?logged_out=1', true, 303);
exit;
