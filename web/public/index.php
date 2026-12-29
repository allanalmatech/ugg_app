<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

// The built-in development server sends unknown addresses here; Apache returns its own 404.
if (!in_array(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH), ['/', '/index.php'], true)) {
    throw new AppError(404, 'NOT_FOUND', 'This page does not exist.');
}
$actor = session_actor();
redirect($actor ? (can($actor, 'dashboard.view') ? '/dashboard.php' : '/account/index.php') : '/login.php');
