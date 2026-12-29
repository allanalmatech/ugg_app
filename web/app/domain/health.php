<?php
declare(strict_types=1);

const REQUIRED_EXTENSIONS = ['pdo_mysql', 'mbstring', 'fileinfo', 'intl', 'zip', 'openssl'];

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
        ['label' => 'Backups', 'ok' => false, 'detail' => 'Not built yet. Do not enter real group records until they are.'],
    ];
}
