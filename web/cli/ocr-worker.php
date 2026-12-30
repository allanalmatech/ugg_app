<?php
declare(strict_types=1);
require __DIR__ . '/_cli.php';

// Run every minute from cron as the web server's user. One copy works at a time.
$lock = fopen(UGG_STORAGE . '/temp/ocr-worker.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    exit;
}
$count = 0;
$until = time() + 50;
while (time() < $until && run_ocr_job()) {
    $count++;
}
touch(UGG_STORAGE . '/temp/ocr-worker.ran');
if (in_array('--verbose', $argv, true)) {
    echo "Read $count document(s).\n";
}
