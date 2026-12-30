<?php
declare(strict_types=1);
require __DIR__ . '/_cli.php';

// php web/cli/restore.php --file=X.uggb --database=ugg_restore --storage=/srv/restore [--key-file=PATH] [--record]
// The database account comes from UGG_RESTORE_USER and UGG_RESTORE_PASSWORD. --record notes a successful drill in the live system.
$o = getopt('', ['file:', 'database:', 'storage:', 'key-file:', 'record']);
if (!isset($o['file'], $o['database'], $o['storage'])) {
    throw new RuntimeException('Give --file, --database and --storage. Both targets must be empty.');
}
$user = getenv('UGG_RESTORE_USER') ?: ask('Database user for the restore');
$password = getenv('UGG_RESTORE_PASSWORD') !== false ? getenv('UGG_RESTORE_PASSWORD') : ask_secret('Password');
$done = restore_backup($o['file'], $o['database'], rtrim($o['storage'], '/'), $user, $password, $o['key-file'] ?? null);
echo "Restored and checked:\n- " . implode("\n- ", $done) . "\n";
if (isset($o['record'])) {
    q("INSERT INTO backup_runs (kind, file_name, checksum, byte_size, outcome, details, finished_at) VALUES ('restore_test', ?, ?, ?, 'ok', ?, UTC_TIMESTAMP())", [basename($o['file']), hash_file('sha256', $o['file']), filesize($o['file']), mb_substr(implode('; ', $done), 0, 500)]);
    audit('backup.restore_tested', 'backup', basename($o['file']));
}
