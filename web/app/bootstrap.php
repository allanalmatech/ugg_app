<?php
declare(strict_types=1);

foreach (['exceptions/exceptions', 'config/config', 'database/db', 'database/migrations', 'validation/validate', 'policies/access',
    'auth/login', 'auth/session', 'auth/tokens', 'domain/audit', 'domain/settings', 'domain/users', 'domain/health', 'domain/dashboard',
    'domain/money', 'domain/records', 'domain/members', 'domain/ledger', 'domain/financial_records', 'domain/accounts', 'domain/documents', 'domain/ocr', 'domain/reports', 'domain/imports', 'domain/backup',
    'includes/http', 'includes/html', 'includes/components', 'includes/layout', 'includes/record_pages', 'includes/api'] as $file) {
    require_once __DIR__ . "/$file.php";
}

date_default_timezone_set('UTC');
error_reporting(E_ALL);
ini_set('display_errors', PHP_SAPI === 'cli' ? '1' : '0');
ini_set('log_errors', '0');
ini_set('zend.exception_ignore_args', '1');

set_error_handler(function (int $level, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $level)) {
        return false;
    }
    // A newer PHP may warn that library code uses something due for removal. The library still works, so only our own code is strict.
    if ($level === E_DEPRECATED && str_starts_with($file, dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR)) {
        return true;
    }
    throw new ErrorException($message, 0, $level, $file, $line);
});

if (PHP_SAPI !== 'cli') {
    set_exception_handler('handle_exception');
    register_shutdown_function(function (): void {
        $e = error_get_last();
        if ($e && ($e['type'] & (E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR))) {
            handle_exception(new ErrorException($e['message'], 0, $e['type'], $e['file'], $e['line']));
        }
    });
    begin_request();
}
