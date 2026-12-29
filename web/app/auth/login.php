<?php
declare(strict_types=1);

const LOGIN_WINDOW_MINUTES = 15;
const LOGIN_MAX_PER_USER_AND_IP = 5;
const LOGIN_MAX_PER_USER = 30;
const LOGIN_MAX_PER_IP = 40;
const TEMP_PASSWORD_DAYS = 7;

function hash_password(string $password): string
{
    return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}

/**
 * Records the attempt before the password is checked, so parallel guesses are counted too.
 * Returns the attempt id, or throws when there have been too many failures.
 */
function begin_attempt(string $login, string $ip): int
{
    $key = hash_hmac('sha256', $login, purpose_key('login-attempts'));
    q('DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 30 DAY LIMIT 500');
    q('INSERT INTO login_attempts (identifier_hash, ip_address, attempted_at) VALUES (?, ?, UTC_TIMESTAMP())', [$key, $ip]);
    $id = (int) db()->lastInsertId();
    $since = 'attempted_at > UTC_TIMESTAMP() - INTERVAL ' . LOGIN_WINDOW_MINUTES . ' MINUTE AND succeeded = 0';
    // A success clears the short count for the same person and address, not the wider ones.
    $lastSuccess = (int) scalar('SELECT COALESCE(MAX(id), 0) FROM login_attempts WHERE identifier_hash = ? AND ip_address = ? AND succeeded = 1', [$key, $ip]);
    $pair = (int) scalar("SELECT COUNT(*) FROM login_attempts WHERE identifier_hash = ? AND ip_address = ? AND id > ? AND $since", [$key, $ip, $lastSuccess]);
    $user = (int) scalar("SELECT COUNT(*) FROM login_attempts WHERE identifier_hash = ? AND $since", [$key]);
    $address = (int) scalar("SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND $since", [$ip]);
    if ($pair > LOGIN_MAX_PER_USER_AND_IP || $user > LOGIN_MAX_PER_USER || $address > LOGIN_MAX_PER_IP) {
        // Blocked tries do not extend the wait.
        q('DELETE FROM login_attempts WHERE id = ?', [$id]);
        if ($pair === LOGIN_MAX_PER_USER_AND_IP + 1) {
            audit_blocked_once($key, $ip);
        }
        throw new AppError(429, 'RATE_LIMITED', 'Too many attempts. Wait 15 minutes and try again.', [], ['Retry-After' => (string) (LOGIN_WINDOW_MINUTES * 60)]);
    }
    return $id;
}

/** One audit entry per block, so an attacker cannot flood the history. */
function audit_blocked_once(string $key, string $ip): void
{
    $marker = substr(hash('sha256', $key . $ip), 0, 40);
    $recent = scalar("SELECT 1 FROM audit_events WHERE entity_type = 'login' AND entity_id = ? AND event_time > UTC_TIMESTAMP() - INTERVAL " . LOGIN_WINDOW_MINUTES . ' MINUTE LIMIT 1', [$marker]);
    if (!$recent) {
        audit('auth.login_blocked', 'login', $marker);
    }
}

/** Checks a sign-in and returns the user id. Unknown users take as long as known ones. */
function authenticate(mixed $login, mixed $password, string $channel): int
{
    $login = substr(normalize_login($login), 0, 200);
    $password = is_string($password) && strlen($password) <= 512 ? $password : '';
    $attempt = begin_attempt($login, client_ip());
    $user = row('SELECT id, public_id, password_hash, status, must_change_password, temp_password_expires_at FROM users WHERE login_identifier = ?', [$login]);
    $valid = password_verify($password, $user['password_hash'] ?? dummy_password_hash());
    if (!$user || !$valid || $user['status'] !== 'active') {
        audit('auth.login_failed', 'user', $user['public_id'] ?? null, ['channel' => $channel]);
        throw new AppError(401, 'INVALID_LOGIN', 'The sign-in name or password is not correct.');
    }
    if ($user['must_change_password'] && $user['temp_password_expires_at'] !== null && $user['temp_password_expires_at'] <= utc_now()) {
        audit('auth.login_failed', 'user', $user['public_id'], ['channel' => $channel, 'reason' => 'temporary password expired']);
        throw new AppError(401, 'TEMP_PASSWORD_EXPIRED', 'This temporary password has expired. Ask an administrator for a new one.');
    }
    transaction(function () use ($attempt, $user, $password, $channel) {
        q('UPDATE login_attempts SET succeeded = 1 WHERE id = ?', [$attempt]);
        q('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', [$user['id']]);
        if (password_needs_rehash($user['password_hash'], PASSWORD_ARGON2ID)) {
            q('UPDATE users SET password_hash = ? WHERE id = ? AND password_hash = ?', [hash_password($password), $user['id'], $user['password_hash']]);
        }
        audit('auth.login', 'user', $user['public_id'], ['channel' => $channel], $user['id']);
    });
    return (int) $user['id'];
}

/** A valid hash of a random value, with the same cost as real ones. */
function dummy_password_hash(): string
{
    return '$argon2id$v=19$m=65536,t=4,p=1$dmZkWUZvL1E4L0dGVlRnNA$wccbkTbY7aNv+OeMEIkvy2568lLHtpYkmIXDVwcUJic';
}

/** Changes the caller's own password and signs out every other session and device. */
function change_own_password(array $actor, mixed $current, mixed $new, mixed $confirm): void
{
    // Counted like a sign-in so a stolen session cannot be used to guess the password.
    $attempt = begin_attempt($actor['login_identifier'], client_ip());
    $hash = (string) scalar('SELECT password_hash FROM users WHERE id = ?', [$actor['id']]);
    if (!is_string($current) || strlen($current) > 512 || !password_verify($current, $hash)) {
        throw new ValidationError(['current_password' => 'This is not your current password.']);
    }
    q('UPDATE login_attempts SET succeeded = 1 WHERE id = ?', [$attempt]);
    $errors = [];
    if ($problem = password_problem($new, $actor['login_identifier'], $actor['name'])) {
        $errors['new_password'] = $problem;
    } elseif ($new === $current) {
        $errors['new_password'] = 'Choose a password you are not using now.';
    } elseif ($new !== $confirm) {
        $errors['confirm_password'] = 'The two new passwords are different.';
    }
    if ($errors) {
        throw new ValidationError($errors, 'Your password was not changed.');
    }
    $newHash = hash_password($new);
    transaction(function () use ($actor, $newHash, $hash) {
        $changed = q('UPDATE users SET password_hash = ?, must_change_password = 0, temp_password_expires_at = NULL,
            auth_version = auth_version + 1, row_version = row_version + 1 WHERE id = ? AND password_hash = ?', [$newHash, $actor['id'], $hash])->rowCount();
        if ($changed !== 1) {
            throw new ConflictError('Your password was changed somewhere else. Sign in again.');
        }
        revoke_user_tokens((int) $actor['id']);
        audit('auth.password_changed', 'user', $actor['public_id'], [], (int) $actor['id']);
    });
}
