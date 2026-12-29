<?php
declare(strict_types=1);
require __DIR__ . '/_cli.php';

// Creates the first administrator. --roles adds others, for example --roles=secretary,member
// --recovery allows it when an administrator already exists but nobody can sign in as one.
$options = getopt('', ['name:', 'login:', 'roles:', 'recovery']);
$exists = scalar("SELECT 1 FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.code = 'system_admin' AND u.status = 'active' LIMIT 1");
if ($exists && !isset($options['recovery'])) {
    throw new RuntimeException('An administrator already exists. They can add accounts from Settings. Use --recovery only if nobody can sign in as one.');
}
$errors = [];
[$name, $login] = clean_user_fields(['name' => $options['name'] ?? ask('Full name'), 'login_identifier' => $options['login'] ?? ask('Sign-in name')], $errors);
$codes = array_unique(array_merge(['system_admin'], array_filter(explode(',', $options['roles'] ?? ''))));
$grants = clean_role_grants(['roles' => $codes], $errors);
if ($errors) {
    throw new ValidationError($errors, 'The account was not created.');
}
[, $password] = insert_user($name, $login, $grants, null);
echo "Administrator created.\nTemporary password: $password\nIt works for " . TEMP_PASSWORD_DAYS . " days and must be changed at first sign-in.\n";
