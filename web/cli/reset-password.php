<?php
declare(strict_types=1);
require __DIR__ . '/_cli.php';

// For when no administrator can sign in. The reset is recorded in the audit history.
$login = normalize_login($argv[1] ?? ask('Sign-in name'));
$id = scalar('SELECT public_id FROM users WHERE login_identifier = ?', [$login]);
if (!$id) {
    throw new RuntimeException('No account has this sign-in name.');
}
echo 'Temporary password: ' . reset_password($id, null) . "\n";
