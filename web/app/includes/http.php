<?php
declare(strict_types=1);

function request_id(): string
{
    static $id = null;
    return $id ??= bin2hex(random_bytes(8));
}

function is_api(): bool
{
    return defined('UGG_API');
}

function is_https(): bool
{
    if (($_SERVER['HTTPS'] ?? '') !== '' && strtolower($_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    $proxies = array_filter(array_map('trim', explode(',', config('TRUSTED_PROXIES', ''))));
    return in_array($_SERVER['REMOTE_ADDR'] ?? '', $proxies, true) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/** Behind a proxy, Apache's mod_remoteip must set the real address (see the installation guide). */
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? 'cli';
}

function begin_request(): void
{
    ob_start();
    header_remove('X-Powered-By');
    header('X-Request-Id: ' . request_id());
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self'; font-src 'self'; img-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
    header('Cache-Control: no-store');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    } elseif (is_production()) {
        if (!is_api() && $_SERVER['REQUEST_METHOD'] === 'GET') {
            header('Location: ' . rtrim(config('APP_URL'), '/') . '/', true, 302);
            exit;
        }
        throw new AppError(403, 'HTTPS_REQUIRED', 'Use the secure https address.');
    }
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

/** Only paths on this site; anything else goes to the overview. */
function safe_return_path(mixed $path): string
{
    return is_string($path) && preg_match('#^/(?![/\\\\])[A-Za-z0-9/_.?=&%-]*$#', $path) && !str_starts_with($path, '/log') ? $path : '/dashboard.php';
}

function page_number(): int
{
    return filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
}

function query_text(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) && mb_check_encoding($value, 'UTF-8') ? mb_substr(trim($value), 0, 100) : '';
}

/** The technical log has no request content: database messages can contain personal data. */
function log_exception(Throwable $e): void
{
    $entry = ['time' => gmdate('c'), 'request_id' => request_id(), 'type' => $e::class, 'code' => (string) $e->getCode(),
        'at' => str_replace(realpath(UGG_ROOT) . '/', '', $e->getFile()) . ':' . $e->getLine()];
    try {
        $development = !is_production();
    } catch (Throwable) {
        $development = false;
        $entry['message'] = 'Configuration problem';
    }
    if ($development) {
        $entry['message'] = $e->getMessage();
        $entry['trace'] = explode("\n", $e->getTraceAsString());
    }
    @file_put_contents(UGG_STORAGE . '/logs/app-' . gmdate('Y-m') . '.log', json_encode($entry, JSON_INVALID_UTF8_SUBSTITUTE) . "\n", FILE_APPEND | LOCK_EX);
}

function handle_exception(Throwable $e): void
{
    if (!$e instanceof AppError) {
        log_exception($e);
        $e = new AppError(500, 'SERVER_ERROR', 'Something went wrong on our side. Nothing was saved. Try again, and give the administrator the reference below if it keeps happening.');
    }
    if (!headers_sent()) {
        http_response_code($e->status);
        foreach ($e->headers as $name => $value) {
            header("$name: $value");
        }
    }
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (is_api()) {
        send_json(['ok' => false, 'error' => ['code' => $e->errorCode, 'message' => $e->getMessage()] + ($e->fields ? ['fields' => $e->fields] : [])], $e->status);
        return;
    }
    render_error($e);
}

function send_json(array $body, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    $ok = array_shift($body);
    echo json_encode(['ok' => $ok, 'request_id' => request_id(), 'server_time' => gmdate('Y-m-d\TH:i:s\Z')] + $body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}
