<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/');
}
$actor = page_actor(allowTemporaryPassword: true);
audit('auth.logout', 'user', $actor['public_id'], ['channel' => 'web'], (int) $actor['id']);
sign_out_session();
flash('info', 'You are signed out.');
redirect('/login.php');
