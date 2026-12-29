<?php
declare(strict_types=1);

const ACCESS_TOKEN_MINUTES = 15;
const REFRESH_TOKEN_DAYS = 30;

function issue_tokens(int $userId, string $familyId, string $deviceLabel): array
{
    $tokens = [];
    foreach (['access' => ACCESS_TOKEN_MINUTES * 60, 'refresh' => REFRESH_TOKEN_DAYS * 86400] as $type => $seconds) {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        q('INSERT INTO api_tokens (user_id, family_id, token_type, token_hash, device_label, created_at, expires_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)',
            [$userId, $familyId, $type, hash('sha256', $token), $deviceLabel, utc_now($seconds)]);
        $tokens[$type . '_token'] = $token;
        $tokens[$type . '_expires_at'] = iso_utc(utc_now($seconds));
    }
    return $tokens;
}

function revoke_user_tokens(int $userId): void
{
    q('UPDATE api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE user_id = ? AND revoked_at IS NULL', [$userId]);
}

function revoke_family(string $familyId): void
{
    q('UPDATE api_tokens SET revoked_at = UTC_TIMESTAMP() WHERE family_id = ? AND revoked_at IS NULL', [$familyId]);
}

/** Swaps a refresh token for a new pair. An old one used twice signs that device out. */
function refresh_tokens(mixed $refreshToken): array
{
    $invalid = fn () => new AppError(401, 'INVALID_TOKEN', 'Sign in again.');
    if (!is_string($refreshToken) || $refreshToken === '') {
        throw $invalid();
    }
    q('DELETE FROM api_tokens WHERE expires_at < UTC_TIMESTAMP() - INTERVAL 30 DAY LIMIT 500');
    // The revocation must be saved, so the error is thrown after the transaction.
    $result = transaction(function () use ($refreshToken) {
        $token = row("SELECT t.*, u.status, u.public_id FROM api_tokens t JOIN users u ON u.id = t.user_id
            WHERE t.token_hash = ? AND t.token_type = 'refresh' FOR UPDATE", [hash('sha256', $refreshToken)]);
        if (!$token || $token['status'] !== 'active' || $token['expires_at'] <= utc_now()) {
            return null;
        }
        if ($token['revoked_at'] !== null) {
            $live = scalar('SELECT 1 FROM api_tokens WHERE family_id = ? AND revoked_at IS NULL LIMIT 1', [$token['family_id']]);
            if ($live) {
                revoke_family($token['family_id']);
                audit('auth.token_reuse', 'user', $token['public_id']);
            }
            return null;
        }
        revoke_family($token['family_id']);
        return issue_tokens((int) $token['user_id'], $token['family_id'], $token['device_label']);
    });
    return $result ?? throw $invalid();
}

function bearer_token(): string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    return preg_match('/^Bearer ([A-Za-z0-9_-]{20,200})$/', $header, $m) ? $m[1] : '';
}

/** @return array{0:array,1:string} the actor and the token family */
function token_actor(): array
{
    $token = row("SELECT id, user_id, family_id FROM api_tokens WHERE token_hash = ? AND token_type = 'access'
        AND revoked_at IS NULL AND expires_at > UTC_TIMESTAMP()", [hash('sha256', bearer_token())]);
    $actor = $token ? load_actor((int) $token['user_id']) : null;
    if (!$actor) {
        throw new AppError(401, 'UNAUTHENTICATED', 'Sign in to continue.', [], ['WWW-Authenticate' => 'Bearer']);
    }
    q('UPDATE api_tokens SET last_used_at = UTC_TIMESTAMP() WHERE id = ?', [$token['id']]);
    return [$actor, $token['family_id']];
}
