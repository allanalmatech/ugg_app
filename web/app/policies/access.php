<?php
declare(strict_types=1);

const USER_COLUMNS = 'id, public_id, member_id, name, login_identifier, status, must_change_password, temp_password_expires_at, auth_version, last_login_at, row_version';

/** Loads an active user with their current permissions, read fresh on every request. */
function load_actor(int $userId): ?array
{
    $user = row('SELECT ' . USER_COLUMNS . " FROM users WHERE id = ? AND status = 'active'", [$userId]);
    if (!$user) {
        return null;
    }
    $user['roles'] = rows('SELECT r.code, r.name, ur.expires_at FROM user_roles ur JOIN roles r ON r.id = ur.role_id
        WHERE ur.user_id = ? AND (ur.expires_at IS NULL OR ur.expires_at > UTC_TIMESTAMP()) ORDER BY r.sort_order', [$userId]);
    $user['permissions'] = q('SELECT DISTINCT p.code FROM user_roles ur
        JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id
        WHERE ur.user_id = ? AND (ur.expires_at IS NULL OR ur.expires_at > UTC_TIMESTAMP()) ORDER BY p.code', [$userId])->fetchAll(PDO::FETCH_COLUMN);
    return $user;
}

function can(array $actor, string $permission): bool
{
    return in_array($permission, $actor['permissions'], true);
}

/** Every domain function calls this itself, so pages and API share the same rule. */
function require_permission(array $actor, string $permission): void
{
    if (!can($actor, $permission)) {
        throw new AppError(403, 'FORBIDDEN', 'Your role does not allow this.');
    }
}
