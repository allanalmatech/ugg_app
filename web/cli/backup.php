<?php
declare(strict_types=1);
require __DIR__ . '/_cli.php';

// Run daily from cron. --new-key=PATH makes a key file once; keep a copy away from the server.
$options = getopt('', ['new-key:']);
if (isset($options['new-key'])) {
    if (file_exists($options['new-key'])) {
        throw new RuntimeException('That file already exists.');
    }
    umask(0077);
    file_put_contents($options['new-key'], sodium_bin2hex(sodium_crypto_secretstream_xchacha20poly1305_keygen()) . "\n") ?: throw new RuntimeException('Could not write the key.');
    echo "Key saved. Without this file no backup can be opened. Keep a copy somewhere other than this server.\n";
    exit;
}
$path = make_backup();
$removed = prune_backups();
echo 'Backup made: ' . basename($path) . ', ' . number_format(filesize($path) / 1024) . " KB. Old backups removed: $removed.\n";
