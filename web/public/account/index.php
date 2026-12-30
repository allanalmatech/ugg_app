<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor();
page_start($actor, 'My account', 'account');
echo card('Your details', details_list(['Name' => e($actor['name']), 'Sign-in name' => e($actor['login_identifier']), 'Roles' => e(implode(', ', array_column($actor['roles'], 'name')) ?: 'None'), 'Last sign-in' => e(local_time($actor['last_login_at']))])
    . '<p class="muted">To correct your name, sign-in name or roles, ask a system administrator.</p>');
echo card('Sign-in', '<div class="steps">' . link_button('Change password', '/account/password.php', 'quiet', 'key-round') . '<form method="post" action="/logout.php">' . csrf_field() . button('Sign out', 'quiet', 'log-out') . '</form></div>');
page_end($actor, 'account');
