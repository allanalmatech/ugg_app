<?php
declare(strict_types=1);

const REQUIRED_EXTENSIONS = ['pdo_mysql', 'mbstring', 'fileinfo', 'intl', 'zip', 'openssl', 'gd', 'exif', 'dom', 'xmlreader', 'sodium'];

/** @return list<array{label:string,ok:bool,detail:string}> without paths, names or secrets */
function health_checks(array $actor): array
{
    require_permission($actor, 'health.view');
    $missing = array_filter(REQUIRED_EXTENSIONS, fn ($e) => !extension_loaded($e));
    $unwritable = array_filter(['private', 'quarantine', 'temp', 'logs'], fn ($d) => !is_writable(UGG_STORAGE . "/$d"));
    $pending = pending_migrations(db());
    $free = @disk_free_space(UGG_STORAGE);
    return [
        ['label' => 'Database', 'ok' => true, 'detail' => 'Connected, MySQL ' . strtok((string) scalar('SELECT VERSION()'), '-')],
        ['label' => 'Database updates', 'ok' => !$pending, 'detail' => $pending ? count($pending) . ' waiting. Run the migration command.' : 'Up to date'],
        ['label' => 'File storage', 'ok' => !$unwritable, 'detail' => $unwritable ? 'Cannot write to: ' . implode(', ', $unwritable) : 'Writable'],
        ['label' => 'Free disk space', 'ok' => $free !== false && $free > 1024 ** 3, 'detail' => $free === false ? 'Unknown' : number_format($free / 1024 ** 3, 1) . ' GB'],
        ['label' => 'PHP', 'ok' => !$missing, 'detail' => $missing ? 'Missing: ' . implode(', ', $missing) : PHP_VERSION],
        ['label' => 'Secure connection', 'ok' => is_https(), 'detail' => is_https() ? 'HTTPS' : 'Not encrypted. Only acceptable on a development machine.'],
        health_age('Backup', scalar("SELECT MAX(finished_at) FROM backup_runs WHERE kind = 'backup' AND outcome = 'ok'") ?: null, 26 * 3600, 'No backup has been made. Do not enter real group records yet.'),
        health_age('Restore test', scalar("SELECT MAX(finished_at) FROM backup_runs WHERE kind = 'restore_test' AND outcome = 'ok'") ?: null, 100 * 86400, 'No backup has been test-restored yet.'),
        health_age('Text reader', ($ran = @filemtime(UGG_STORAGE . '/temp/ocr-worker.ran')) ? gmdate('Y-m-d H:i:s', $ran) : null, 600, 'The background reader has not run. Check its cron entry.'),
        ['label' => 'Documents that could not be read', 'ok' => ($failed = (int) scalar("SELECT COUNT(*) FROM ocr_jobs WHERE state = 'failed'")) === 0, 'detail' => (string) $failed],
    ];
}

/** A check that passes while the last run is recent enough. */
function health_age(string $label, ?string $last, int $limit, string $never): array
{
    return ['label' => $label, 'ok' => $last !== null && strtotime("$last UTC") > time() - $limit, 'detail' => $last === null ? $never : 'Last: ' . local_time($last)];
}
