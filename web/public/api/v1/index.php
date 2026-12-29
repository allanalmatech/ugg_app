<?php
declare(strict_types=1);

const UGG_API = true;
require __DIR__ . '/../../../app/bootstrap.php';

/** Reads a JSON object from the request body. */
function json_input(): array
{
    if (!preg_match('#^application/json\b#i', $_SERVER['CONTENT_TYPE'] ?? '')) {
        throw new AppError(400, 'INVALID_REQUEST', 'Send the request as application/json.');
    }
    $body = file_get_contents('php://input', length: 65537);
    if (strlen($body) > 65536) {
        throw new AppError(413, 'TOO_LARGE', 'The request is too large.');
    }
    $data = json_decode($body, true, 16);
    if (!is_array($data) || ($data !== [] && array_is_list($data))) {
        throw new AppError(400, 'INVALID_REQUEST', 'The request body must be a JSON object.');
    }
    return $data;
}

function api_user(array $actor): array
{
    return ['id' => $actor['public_id'], 'name' => $actor['name'], 'must_change_password' => (bool) $actor['must_change_password'],
        'roles' => array_map(fn ($r) => ['code' => $r['code'], 'name' => $r['name'], 'expires_at' => $r['expires_at'] ? iso_utc($r['expires_at']) : null], $actor['roles']),
        'permissions' => $actor['permissions']];
}

/** @return array{0:array,1:string} the actor and the token family */
function api_actor(bool $allowTemporaryPassword = false): array
{
    [$actor, $family] = token_actor();
    if ($actor['must_change_password'] && !$allowTemporaryPassword) {
        throw new AppError(403, 'PASSWORD_CHANGE_REQUIRED', 'Choose your own password first.');
    }
    return [$actor, $family];
}

function device_label(array $input): string
{
    $errors = [];
    $label = clean_text($input, 'device_label', 'a device name', 80, $errors, false);
    if ($errors) {
        throw new ValidationError($errors);
    }
    return $label;
}

// Every endpoint is listed here. The contract is in docs/openapi.yaml.
$routes = [
    'POST /auth/login' => function (): array {
        $input = json_input();
        $device = device_label($input);
        $userId = authenticate($input['login_identifier'] ?? null, $input['password'] ?? null, 'app');
        return transaction(fn () => issue_tokens($userId, uuid(), $device)) + ['user' => api_user(load_actor($userId))];
    },
    'POST /auth/refresh' => fn (): array => refresh_tokens(json_input()['refresh_token'] ?? null),
    'POST /auth/logout' => function (): array {
        [$actor, $family] = api_actor(true);
        transaction(function () use ($actor, $family) {
            revoke_family($family);
            audit('auth.logout', 'user', $actor['public_id'], ['channel' => 'app'], (int) $actor['id']);
        });
        return ['signed_out' => true];
    },
    'POST /auth/password' => function (): array {
        [$actor] = api_actor(true);
        $input = json_input();
        $device = device_label($input);
        $new = $input['new_password'] ?? null;
        change_own_password($actor, $input['current_password'] ?? null, $new, $new);
        return transaction(fn () => issue_tokens((int) $actor['id'], uuid(), $device)) + ['user' => api_user(load_actor((int) $actor['id']))];
    },
    'GET /auth/me' => fn (): array => ['user' => api_user(api_actor(true)[0])],
    'GET /dashboard' => fn (): array => dashboard_summary(api_actor()[0]),
];

$path = rtrim(substr(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '', strlen('/api/v1')), '/');
$method = $_SERVER['REQUEST_METHOD'];
if (!isset($routes["$method $path"])) {
    $allowed = array_filter(['GET', 'POST'], fn ($m) => isset($routes["$m $path"]));
    if ($allowed) {
        throw new AppError(405, 'METHOD_NOT_ALLOWED', 'This address does not support that method.', [], ['Allow' => implode(', ', $allowed)]);
    }
    throw new AppError(404, 'NOT_FOUND', 'This address does not exist.');
}
send_json(['ok' => true, 'data' => $routes["$method $path"]()]);
