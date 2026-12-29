<?php
declare(strict_types=1);

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $dir = UGG_STORAGE . '/private/sessions';
    if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) {
        throw new RuntimeException('Session storage is not writable.');
    }
    $absolute = max(1, (int) config('SESSION_ABSOLUTE_HOURS', '12')) * 3600;
    session_name(is_https() ? '__Host-ugg' : 'ugg_session');
    session_start([
        'save_path' => realpath($dir),
        'use_strict_mode' => 1, 'use_only_cookies' => 1, 'use_trans_sid' => 0,
        'cookie_httponly' => 1, 'cookie_samesite' => 'Lax', 'cookie_secure' => is_https() ? 1 : 0,
        'cookie_path' => '/', 'cookie_lifetime' => 0, 'cache_limiter' => '',
        'gc_maxlifetime' => $absolute, 'gc_probability' => 1, 'gc_divisor' => 100,
    ]);
    $now = time();
    $idle = max(5, (int) config('SESSION_IDLE_MINUTES', '30')) * 60;
    if (isset($_SESSION['user_id']) && ($now - $_SESSION['seen_at'] > $idle || $now - $_SESSION['started_at'] > $absolute)) {
        $_SESSION = ['notice' => ['info', 'You were signed out because the session ended. Sign in again.']];
        session_regenerate_id(true);
    }
    if (isset($_SESSION['user_id'])) {
        $_SESSION['seen_at'] = $now;
    }
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function sign_in_session(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION = [
        'user_id' => $userId,
        'auth_version' => (int) scalar('SELECT auth_version FROM users WHERE id = ?', [$userId]),
        'started_at' => time(), 'seen_at' => time(),
        'csrf' => bin2hex(random_bytes(32)),
    ];
}

function sign_out_session(): void
{
    $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
    session_regenerate_id(true);
}

function session_actor(): ?array
{
    start_session();
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    $actor = load_actor((int) $_SESSION['user_id']);
    if (!$actor || (int) $actor['auth_version'] !== $_SESSION['auth_version']) {
        sign_out_session();
        return null;
    }
    return $actor;
}

/** Entry check for every signed-in page. */
function page_actor(?string $permission = null, bool $allowTemporaryPassword = false): array
{
    $actor = session_actor();
    if (!$actor) {
        if ($_SERVER['REQUEST_METHOD'] === 'GET') {
            $_SESSION['after_login'] = $_SERVER['REQUEST_URI'];
        }
        redirect('/login.php');
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'HEAD') {
        check_csrf();
    }
    if ($actor['must_change_password'] && !$allowTemporaryPassword) {
        redirect('/account/password.php');
    }
    if ($permission !== null) {
        require_permission($actor, $permission);
    }
    return $actor;
}

function check_csrf(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals($_SESSION['csrf'] ?? '', $sent) || $sent === '') {
        throw new AppError(403, 'CSRF', 'This form is out of date. Go back, reload the page and try again.');
    }
}

function flash(string $type, string $message): void
{
    $_SESSION['notice'] = [$type, $message];
}
