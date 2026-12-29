<?php
declare(strict_types=1);

// Tests erase their database, so its name must end in _test.
$database = getenv('UGG_TEST_DB') ?: 'ugg_test';
if (!str_ends_with($database, '_test')) {
    exit("UGG_TEST_DB must end in _test.\n");
}
$file = tempnam(sys_get_temp_dir(), 'ugg-test-env-');
register_shutdown_function(fn () => @unlink($file));
putenv("UGG_ENV_FILE=$file");
require __DIR__ . '/../app/config/config.php';
$text = '';
foreach (['APP_ENV' => 'development', 'APP_URL' => 'http://127.0.0.1', 'APP_KEY' => str_repeat('ab', 32), 'DB_HOST' => getenv('UGG_TEST_DB_HOST') ?: '127.0.0.1',
    'DB_NAME' => $database, 'DB_USER' => getenv('UGG_TEST_DB_USER') ?: 'ugg_migrate', 'DB_PASSWORD' => getenv('UGG_TEST_DB_PASSWORD') ?: ''] as $k => $v) {
    $text .= env_line($k, $v);
}
file_put_contents($file, $text);
require __DIR__ . '/../app/bootstrap.php';
require __DIR__ . '/DatabaseTestCase.php';
restore_error_handler();

db()->exec('SET foreign_key_checks = 0');
foreach (db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $table) {
    db()->exec("DROP TABLE `$table`");
}
db()->exec('SET foreign_key_checks = 1');
run_migrations(db());
