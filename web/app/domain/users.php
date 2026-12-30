<?php
declare(strict_types=1);

function all_roles(): array
{
    return rows('SELECT * FROM roles ORDER BY sort_order');
}

function list_users(array $actor, string $search, string $status, int $page, int $pageSize = 25): array
{
    require_permission($actor, 'users.view');
    $where = ['1 = 1'];
    $params = [];
    if ($search !== '') {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $where[] = '(u.name LIKE ? OR u.login_identifier LIKE ?)';
        array_push($params, $like, $like);
    }
    if (in_array($status, ['active', 'disabled'], true)) {
        $where[] = 'u.status = ?';
        $params[] = $status;
    }
    $sqlWhere = implode(' AND ', $where);
    $total = (int) scalar("SELECT COUNT(*) FROM users u WHERE $sqlWhere", $params);
    $items = rows("SELECT u.public_id, u.name, u.login_identifier, u.status, u.must_change_password, u.last_login_at,
        (SELECT GROUP_CONCAT(r.name ORDER BY r.sort_order SEPARATOR ', ') FROM user_roles ur JOIN roles r ON r.id = ur.role_id
         WHERE ur.user_id = u.id AND (ur.expires_at IS NULL OR ur.expires_at > UTC_TIMESTAMP())) AS role_names
        FROM users u WHERE $sqlWhere ORDER BY u.name, u.id LIMIT ? OFFSET ?", [...$params, $pageSize, ($page - 1) * $pageSize]);
    return ['items' => $items, 'total' => $total, 'pages' => max(1, (int) ceil($total / $pageSize))];
}

function find_user(array $actor, string $publicId): array
{
    require_permission($actor, 'users.view');
    $user = row('SELECT ' . USER_COLUMNS . ', created_at FROM users WHERE public_id = ?', [$publicId]);
    if (!$user) {
        throw new AppError(404, 'NOT_FOUND', 'This account does not exist.');
    }
    $user['role_grants'] = [];
    foreach (rows('SELECT r.code, ur.expires_at FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ?', [$user['id']]) as $grant) {
        $user['role_grants'][$grant['code']] = $grant['expires_at'];
    }
    return $user;
}

/** Easy to read aloud: no look-alike characters. About 79 bits. */
function temporary_password(): string
{
    $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
    $groups = [];
    for ($g = 0; $g < 4; $g++) {
        $group = '';
        for ($i = 0; $i < 4; $i++) {
            $group .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $groups[] = $group;
    }
    return implode('-', $groups);
}

/**
 * Reads the roles chosen on a form: roles[] codes, and expires[code] as the last day of access.
 * @return array<string,?string> role code => UTC expiry
 */
function clean_role_grants(array $input, array &$errors): array
{
    $chosen = is_array($input['roles'] ?? null) ? $input['roles'] : [];
    $dates = is_array($input['expires'] ?? null) ? $input['expires'] : [];
    $zone = new DateTimeZone(group_settings()['timezone']);
    $grants = [];
    foreach (all_roles() as $role) {
        $code = $role['code'];
        if (!in_array($code, $chosen, true)) {
            continue;
        }
        $raw = $dates[$code] ?? '';
        $day = valid_date($raw);
        if ($raw !== '' && !$day) {
            $errors['roles'] = "The end date for {$role['name']} is not a valid date.";
        } elseif (!$day && $role['requires_expiry']) {
            $errors['roles'] = "{$role['name']} needs an end date.";
        } elseif ($day && $code === 'system_admin') {
            $errors['roles'] = 'System administrator cannot have an end date.';
        }
        // Access lasts to the end of the chosen day, group time.
        $grants[$code] = $day ? (new DateTimeImmutable($day, $zone))->modify('+1 day')->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s') : null;
    }
    if (count(array_diff($chosen, array_keys($grants))) > 0) {
        $errors['roles'] = 'One of the chosen roles does not exist.';
    }
    if (!$grants) {
        $errors['roles'] ??= 'Choose at least one role.';
    }
    return $grants;
}

/** Day shown on forms for a stored expiry. */
function expiry_day(?string $utc): string
{
    return $utc === null ? '' : local_time($utc, 'Y-m-d', -1);
}

function clean_user_fields(array $input, array &$errors): array
{
    $name = clean_text($input, 'name', 'the full name', 120, $errors);
    $login = normalize_login($input['login_identifier'] ?? '');
    if (!preg_match('/^[a-z0-9._@+-]{3,100}$/', $login)) {
        $errors['login_identifier'] = 'Use 3 to 100 letters, numbers or . _ @ + - without spaces.';
    }
    return [$name, $login];
}

/** The member this account belongs to, if any. It decides which private records they see as a member. */
function clean_member_link(array $input, array &$errors): ?int
{
    $id = $input['member'] ?? '';
    if ($id === '' || $id === null) {
        return null;
    }
    $member = is_string($id) ? reference_any_id('member', $id) : null;
    if ($member === null) {
        $errors['member'] = 'Choose a member from the list.';
    }
    return $member;
}

function duplicate_user_error(PDOException $e): ValidationError
{
    return new ValidationError(str_contains($e->getMessage(), 'uq_users_member') ? ['member' => 'Another account already belongs to this member.'] : ['login_identifier' => 'Another account already uses this sign-in name.']);
}

function save_role_grants(int $userId, array $grants, ?int $actorId): void
{
    $ids = array_column(all_roles(), 'id', 'code');
    $current = array_column(rows('SELECT role_id, expires_at FROM user_roles WHERE user_id = ?', [$userId]), 'expires_at', 'role_id');
    $wanted = [];
    foreach ($grants as $code => $expires) {
        $wanted[$ids[$code]] = $expires;
        if (!array_key_exists($ids[$code], $current)) {
            q('INSERT INTO user_roles (user_id, role_id, expires_at, granted_by) VALUES (?, ?, ?, ?)', [$userId, $ids[$code], $expires, $actorId]);
        } elseif ($current[$ids[$code]] !== $expires) {
            q('UPDATE user_roles SET expires_at = ?, granted_by = ?, granted_at = UTC_TIMESTAMP() WHERE user_id = ? AND role_id = ?', [$expires, $actorId, $userId, $ids[$code]]);
        }
    }
    foreach (array_diff_key($current, $wanted) as $roleId => $_) {
        q('DELETE FROM user_roles WHERE user_id = ? AND role_id = ?', [$userId, $roleId]);
    }
}

/** Shared by the web form and the command line. Returns [public id, temporary password]. */
function insert_user(string $name, string $login, array $grants, ?int $actorId, ?int $memberId = null): array
{
    $password = temporary_password();
    $hash = hash_password($password);
    $publicId = uuid();
    try {
        transaction(function () use ($publicId, $name, $login, $hash, $actorId, $grants, $memberId) {
            q('INSERT INTO users (public_id, member_id, name, login_identifier, password_hash, must_change_password, temp_password_expires_at, created_by) VALUES (?, ?, ?, ?, ?, 1, ?, ?)',
                [$publicId, $memberId, $name, $login, $hash, utc_now(TEMP_PASSWORD_DAYS * 86400), $actorId]);
            save_role_grants((int) db()->lastInsertId(), $grants, $actorId);
            audit('user.created', 'user', $publicId, ['roles' => $grants], $actorId);
        });
    } catch (PDOException $e) {
        if (is_duplicate_key($e)) {
            throw duplicate_user_error($e);
        }
        throw $e;
    }
    return [$publicId, $password];
}

function create_user(array $actor, array $input): array
{
    require_permission($actor, 'users.manage');
    $errors = [];
    [$name, $login] = clean_user_fields($input, $errors);
    $grants = clean_role_grants($input, $errors);
    $memberId = clean_member_link($input, $errors);
    if ($errors) {
        throw new ValidationError($errors);
    }
    return insert_user($name, $login, $grants, (int) $actor['id'], $memberId);
}

function update_user(array $actor, string $publicId, array $input): void
{
    require_permission($actor, 'users.manage');
    $version = clean_version($input);
    $errors = [];
    [$name, $login] = clean_user_fields($input, $errors);
    $isSelf = $publicId === $actor['public_id'];
    // Nobody changes their own access; the form does not offer it and this ignores nothing silently.
    if ($isSelf && (isset($input['roles']) || isset($input['status']) || isset($input['member']))) {
        throw new AppError(403, 'FORBIDDEN', 'You cannot change your own roles, status or member link. Ask another administrator.');
    }
    $grants = $isSelf ? null : clean_role_grants($input, $errors);
    $setMember = !$isSelf && array_key_exists('member', $input);
    $memberId = $setMember ? clean_member_link($input, $errors) : null;
    $status = $isSelf ? 'active' : ($input['status'] ?? '');
    if (!in_array($status, ['active', 'disabled'], true)) {
        $errors['status'] = 'Choose active or disabled.';
    }
    if ($errors) {
        throw new ValidationError($errors);
    }
    try {
        transaction(function () use ($actor, $publicId, $version, $name, $login, $status, $grants, $setMember, $memberId) {
            // One lock for all access changes, so two administrators cannot remove each other at once.
            q("SELECT id FROM roles WHERE code = 'system_admin' FOR UPDATE");
            $old = row('SELECT id, member_id, name, login_identifier, status, row_version FROM users WHERE public_id = ? FOR UPDATE', [$publicId]);
            if (!$old) {
                throw new AppError(404, 'NOT_FOUND', 'This account does not exist.');
            }
            if ((int) $old['row_version'] !== $version) {
                throw new ConflictError();
            }
            $id = (int) $old['id'];
            $before = array_column(rows('SELECT r.code, ur.expires_at FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? ORDER BY r.sort_order', [$id]), 'expires_at', 'code');
            $details = [];
            foreach (['name' => $name, 'login_identifier' => $login] as $field => $value) {
                if ($old[$field] !== $value) {
                    $details['fields_changed'][] = $field;
                }
            }
            if ($old['status'] !== $status) {
                $details['status'] = ['from' => $old['status'], 'to' => $status];
            }
            $memberId = $setMember ? $memberId : $old['member_id'];
            if ($memberId !== $old['member_id']) {
                $details['fields_changed'][] = 'member link';
            }
            if ($grants !== null && $grants !== $before) {
                $details['roles'] = ['from' => $before, 'to' => $grants];
                save_role_grants($id, $grants, (int) $actor['id']);
            }
            if (!$details) {
                return;
            }
            $signOut = $status === 'disabled' && $old['status'] === 'active';
            q('UPDATE users SET member_id = ?, name = ?, login_identifier = ?, status = ?, auth_version = auth_version + ?, row_version = row_version + 1 WHERE id = ?',
                [$memberId, $name, $login, $status, $signOut ? 1 : 0, $id]);
            if ($signOut) {
                revoke_user_tokens($id);
            }
            $admins = (int) scalar("SELECT COUNT(*) FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
                WHERE r.code = 'system_admin' AND u.status = 'active' AND ur.expires_at IS NULL");
            if ($admins < 1) {
                throw new ValidationError(['roles' => 'At least one active System administrator must remain.']);
            }
            audit('user.updated', 'user', $publicId, $details, (int) $actor['id']);
        });
    } catch (PDOException $e) {
        if (is_duplicate_key($e)) {
            throw duplicate_user_error($e);
        }
        throw $e;
    }
}

/** Sets a temporary password, returned once and never stored in readable form. */
function reset_password(string $publicId, ?int $actorId): string
{
    $password = temporary_password();
    $hash = hash_password($password);
    transaction(function () use ($publicId, $hash, $actorId) {
        $user = row('SELECT id, status FROM users WHERE public_id = ? FOR UPDATE', [$publicId]);
        if (!$user) {
            throw new AppError(404, 'NOT_FOUND', 'This account does not exist.');
        }
        if ($user['status'] !== 'active') {
            throw new AppError(409, 'CONFLICT', 'Make the account active before resetting its password.');
        }
        q('UPDATE users SET password_hash = ?, must_change_password = 1, temp_password_expires_at = ?, auth_version = auth_version + 1, row_version = row_version + 1 WHERE id = ?',
            [$hash, utc_now(TEMP_PASSWORD_DAYS * 86400), $user['id']]);
        revoke_user_tokens((int) $user['id']);
        audit('user.password_reset', 'user', $publicId, $actorId === null ? ['via' => 'command line'] : [], $actorId);
    });
    return $password;
}

function admin_reset_password(array $actor, string $publicId): string
{
    require_permission($actor, 'users.manage');
    if ($publicId === $actor['public_id']) {
        throw new AppError(403, 'FORBIDDEN', 'Use "Change password" for your own account.');
    }
    return reset_password($publicId, (int) $actor['id']);
}

function role_matrix(array $actor): array
{
    require_permission($actor, 'roles.view');
    $held = [];
    foreach (rows('SELECT r.code AS role, p.code AS permission FROM role_permissions rp JOIN roles r ON r.id = rp.role_id JOIN permissions p ON p.id = rp.permission_id') as $r) {
        $held[$r['role']][$r['permission']] = true;
    }
    return ['roles' => all_roles(), 'permissions' => rows('SELECT code, module, description FROM permissions ORDER BY id'), 'held' => $held];
}

function update_role_permissions(array $actor, string $roleCode, array $input): void
{
    require_permission($actor, 'roles.manage');
    $version = clean_version($input);
    $ids = array_column(rows('SELECT id, code FROM permissions'), 'id', 'code');
    $chosen = is_array($input['permissions'] ?? null) ? array_values(array_unique(array_filter($input['permissions'], 'is_string'))) : [];
    if (array_diff($chosen, array_keys($ids))) {
        throw new ValidationError(['permissions' => 'One of the permissions does not exist.']);
    }
    transaction(function () use ($actor, $roleCode, $version, $ids, $chosen) {
        $role = row('SELECT * FROM roles WHERE code = ? FOR UPDATE', [$roleCode]);
        if (!$role) {
            throw new AppError(404, 'NOT_FOUND', 'This role does not exist.');
        }
        if ($role['is_protected']) {
            throw new AppError(403, 'FORBIDDEN', 'The System administrator role cannot be changed.');
        }
        if ((int) $role['row_version'] !== $version) {
            throw new ConflictError();
        }
        $before = q('SELECT p.code FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ?', [$role['id']])->fetchAll(PDO::FETCH_COLUMN);
        $added = array_values(array_diff($chosen, $before));
        $removed = array_values(array_diff($before, $chosen));
        if ($added && in_array($roleCode, array_column($actor['roles'], 'code'), true)) {
            throw new AppError(403, 'FORBIDDEN', 'You hold this role, so you cannot add permissions to it. Ask another administrator.');
        }
        if (!$added && !$removed) {
            return;
        }
        foreach ($added as $code) {
            q('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)', [$role['id'], $ids[$code]]);
        }
        foreach ($removed as $code) {
            q('DELETE FROM role_permissions WHERE role_id = ? AND permission_id = ?', [$role['id'], $ids[$code]]);
        }
        q('UPDATE roles SET row_version = row_version + 1 WHERE id = ?', [$role['id']]);
        audit('role.permissions_changed', 'role', $roleCode, ['added' => $added, 'removed' => $removed], (int) $actor['id']);
    });
}
