<?php
declare(strict_types=1);
require __DIR__ . '/_cli.php';

// A separate account with table-changing rights can be given for this command only.
$user = getenv('UGG_MIGRATE_USER') ?: config('DB_USER');
$password = getenv('UGG_MIGRATE_USER') ? (string) getenv('UGG_MIGRATE_PASSWORD') : config('DB_PASSWORD', '');
$pdo = db_connect($user, $password);
$pending = pending_migrations($pdo);
if (in_array('--status', $argv, true)) {
    echo $pending ? 'Waiting: ' . implode(', ', $pending) . "\n" : "Up to date.\n";
    exit;
}
$installed = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'users'")->fetchColumn();
if ($installed && $pending && !in_array('--backup-done', $argv, true)) {
    throw new RuntimeException('Back up the database and storage first, then run this again with --backup-done.');
}
try {
    $done = run_migrations($pdo);
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? 0) === 1419) {
        throw new RuntimeException('MySQL refused to create the audit triggers. A database administrator must run: SET PERSIST log_bin_trust_function_creators = 1; then recreate the empty database and run this again.');
    }
    throw $e;
}
echo $done ? 'Applied: ' . implode(', ', $done) . "\n" : "Up to date.\n";
