<?php
declare(strict_types=1);
require __DIR__ . '/_cli.php';

// First-time setup. Refuses to run once a configuration file exists.
// Values can come from the environment (UGG_DB_PASSWORD and so on) for unattended setup.
$options = getopt('', ['web-group:', 'env:']);
$path = env_file_path();
if (file_exists($path)) {
    throw new RuntimeException('This system is already set up. Setup will not run again.');
}
$missing = array_filter(REQUIRED_EXTENSIONS, fn ($e) => !extension_loaded($e));
if (PHP_VERSION_ID < 80300 || $missing) {
    throw new RuntimeException('Needs PHP 8.3 or newer' . ($missing ? ' and these extensions: ' . implode(', ', $missing) : '') . '.');
}
$value = fn (string $key, string $question, ?string $default, bool $secret = false): string
    => getenv("UGG_$key") !== false ? getenv("UGG_$key") : ($secret ? ask_secret($question) : ask($question, $default));

$env = $options['env'] ?? 'production';
if (!in_array($env, ['production', 'development'], true)) {
    throw new RuntimeException('--env must be production or development.');
}
$url = rtrim($value('APP_URL', 'Web address', $env === 'production' ? 'https://' : 'http://localhost:8080'), '/');
if (!filter_var($url, FILTER_VALIDATE_URL) || ($env === 'production' && !str_starts_with($url, 'https://'))) {
    throw new RuntimeException('A production web address must be complete and start with https://.');
}
$settings = [
    'APP_ENV' => $env, 'APP_URL' => $url, 'APP_KEY' => bin2hex(random_bytes(32)),
    'DB_HOST' => $value('DB_HOST', 'Database server', '127.0.0.1'), 'DB_PORT' => $value('DB_PORT', 'Database port', '3306'),
    'DB_NAME' => $value('DB_NAME', 'Database name', 'ugg'), 'DB_USER' => $value('DB_USER', 'Database user', 'ugg_app'),
    'DB_PASSWORD' => $value('DB_PASSWORD', 'Database password', null, true),
    'TRUSTED_PROXIES' => '', 'SESSION_IDLE_MINUTES' => '30', 'SESSION_ABSOLUTE_HOURS' => '12',
    'BACKUP_DIR' => getenv('UGG_BACKUP_DIR') ?: '', 'BACKUP_KEY_FILE' => getenv('UGG_BACKUP_KEY_FILE') ?: '', 'BACKUP_DB_USER' => '', 'BACKUP_DB_PASSWORD' => '', 'OCR_LANGUAGE' => 'eng', 'VIRUS_SCAN_COMMAND' => '',
];
// Try the connection before writing anything.
new PDO("mysql:host={$settings['DB_HOST']};port={$settings['DB_PORT']};dbname={$settings['DB_NAME']}", $settings['DB_USER'], $settings['DB_PASSWORD'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

$text = '';
foreach ($settings as $key => $v) {
    $text .= env_line($key, $v);
}
umask(0077);
if (file_put_contents($path, $text) === false) {
    throw new RuntimeException('Could not write the configuration file.');
}
if (isset($options['web-group'])) {
    chgrp($path, $options['web-group']);
    chmod($path, 0640);
    foreach (['private', 'quarantine', 'temp', 'logs'] as $dir) {
        chgrp(UGG_STORAGE . "/$dir", $options['web-group']);
        chmod(UGG_STORAGE . "/$dir", 02770);
    }
}
echo "Configuration saved. Keep a separate copy of APP_KEY.\n";
echo "Next: php web/cli/migrate.php, then php web/cli/create-admin.php\n";
