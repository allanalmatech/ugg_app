<?php
declare(strict_types=1);

/** API address => kind of record. All of them share the same list, read, create, change and decision calls. */
const API_RESOURCES = [
    'members' => 'member', 'membership-changes' => 'membership_change', 'policies' => 'policy', 'meetings' => 'meeting', 'minutes' => 'minutes', 'resolutions' => 'resolution', 'actions' => 'action', 'activities' => 'activity',
    'cycles' => 'cycle', 'cash-round-records' => 'cash_round', 'assessments' => 'assessment', 'fines' => 'fine', 'waivers' => 'waiver', 'receipts' => 'receipt', 'allocations' => 'allocation', 'expenses' => 'expense', 'reversals' => 'reversal',
    'accounts' => 'account', 'transfers' => 'transfer', 'journals' => 'manual_journal', 'statements' => 'statement', 'valuations' => 'valuation', 'reconciliations' => 'reconciliation', 'imports' => 'import_batch',
];

/** Reads a JSON object from the request body. */
function json_input(int $limit = 2_500_000): array
{
    if (!preg_match('#^application/json\b#i', $_SERVER['CONTENT_TYPE'] ?? '')) {
        throw new AppError(400, 'INVALID_REQUEST', 'Send the request as application/json.');
    }
    $body = file_get_contents('php://input', length: $limit + 1);
    if (strlen($body) > $limit) {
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
        'member' => $actor['member_id'] === null ? null : reference_label('member', $actor['member_id']),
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

function text_input(array $input, string $name): string
{
    return is_string($input[$name] ?? null) ? $input[$name] : '';
}

function page_size(): int
{
    return filter_var($_GET['page_size'] ?? 25, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]) ?: throw new AppError(400, 'INVALID_REQUEST', 'page_size must be from 1 to 100.');
}

/** The common list answer. $list has items, total, page and pages. */
function api_page(array $list, callable $present): array
{
    return ['items' => array_map($present, $list['items']), 'page' => page_number(), 'page_size' => page_size(), 'total' => $list['total'], 'pages' => $list['pages']];
}

function api_record(array $actor, string $type, string $id): array
{
    $record = load_record($actor, $type, $id);
    $out = present_record($actor, $type, $record);
    if (can($actor, record_type($type)['view'])) {
        $out['history'] = array_map(fn ($h) => ['decision' => $h['decision'], 'reason' => $h['reason'], 'by' => $h['name'], 'at' => iso_utc($h['decided_at'])], record_history($type, $record));
    }
    $out['documents'] = array_map(fn ($d) => ['id' => $d['public_id'], 'label' => "{$d['doc_code']} {$d['title']}"], linked_documents($actor, $type, $record));
    return $out;
}

/** Labels and columns of every kind of record the actor may open, so the app can show records without its own copy. */
function api_definitions(array $actor): array
{
    $describe = fn (array $f) => ['name' => $f['name'], 'label' => $f['label'], 'type' => str_starts_with($f['type'], 'ref:') ? 'reference' : $f['type'], 'reference' => str_starts_with($f['type'], 'ref:') ? substr($f['type'], 4) : null, 'options' => isset($f['options']) ? (object) $f['options'] : null];
    $items = [];
    foreach (API_RESOURCES as $path => $type) {
        if (!can_open_type($actor, $type)) {
            continue;
        }
        $def = record_type($type);
        $full = can($actor, $def['view']);
        $public = fn (array $list) => array_values(array_filter($list, fn ($x) => $full || empty($x['private'])));
        $lines = [];
        foreach ($def['lines'] ?? [] as $name => $line) {
            if ($full || empty($line['private'])) {
                $lines[] = ['name' => $name, 'label' => $line['label'], 'fields' => array_map($describe, $line['fields'])];
            }
        }
        $items[] = ['type' => $type, 'path' => $path, 'label' => $def['label'], 'plural' => $def['plural'], 'section' => $def['section'], 'intro' => $full ? ($def['intro'] ?? '') : '', 'searchable' => !empty($def['search']), 'workflow' => has_workflow($def),
            'can_add' => can($actor, $def['prepare']) && empty($def['internal']), 'columns' => array_values(array_intersect($def['columns'], array_column($public($def['fields']), 'name'))), 'fields' => array_map($describe, $public($def['fields'])), 'lines' => $lines];
    }
    return ['items' => $items, 'statuses' => STATUS_LABELS, 'document_categories' => DOCUMENT_CATEGORIES, 'document_visibility' => DOCUMENT_VISIBILITY, 'document_visibility_choices' => array_keys(visibility_choices($actor)), 'ocr_states' => OCR_LABELS];
}

/** What a form for this kind of record needs, so the app never repeats the server's rules. */
function api_form(array $actor, string $type): array
{
    $def = $type === 'document' ? null : record_type($type);
    require_permission($actor, $def ? $def['prepare'] : 'documents.upload');
    if (!empty($def['internal'])) {
        throw new AppError(404, 'NOT_FOUND', 'This kind of record has no form.');
    }
    $describe = function (array $f) use ($actor): array {
        $out = ['name' => $f['name'], 'label' => $f['label'], 'type' => str_starts_with($f['type'], 'ref:') ? 'reference' : $f['type'], 'required' => !empty($f['required']), 'hint' => $f['hint'] ?? '', 'default' => $f['default'] ?? null, 'max' => $f['max'] ?? null];
        $options = str_starts_with($f['type'], 'ref:') ? reference_options($actor, substr($f['type'], 4)) : ($f['options'] ?? null);
        if ($options !== null) {
            $out['options'] = array_map(fn ($v, $l) => ['value' => (string) $v, 'label' => $l], array_keys($options), $options);
        }
        return $out;
    };
    $lines = [];
    foreach ($def['lines'] ?? [] as $name => $line) {
        $lines[] = ['name' => $name, 'label' => $line['label'], 'fields' => array_map($describe, $line['fields'])];
    }
    $form = ['type' => $type, 'label' => $def['label'] ?? 'Document', 'intro' => $def['intro'] ?? '', 'workflow' => $def !== null && has_workflow($def), 'fields' => array_map($describe, $def['fields'] ?? document_fields($actor)), 'lines' => $lines];
    if ($type === 'meeting') {
        // Members expected on the day, so the app can offer one row each.
        $settings = group_settings();
        $day = valid_date($_GET['date'] ?? '') ?? next_usual_sitting($settings)->format('Y-m-d');
        $form['expected'] = array_map(fn ($m) => reference_label('member', $m['id']), members_on($day, 'active'));
        $form['suggested'] = ['meeting_date' => $day, 'planned_time' => substr($settings['meeting_time'], 0, 5), 'venue' => $settings['default_venue']];
    }
    return $form;
}

/** Sends a file instead of JSON. */
function send_download(string $content, string $mime, string $name): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header("Content-Type: $mime");
    header("Content-Disposition: attachment; filename=\"$name\"");
    header('Content-Length: ' . strlen($content));
    echo $content;
    exit;
}

/** Every address except /auth. Each handler receives the actor and the values in the address. */
function api_routes(): array
{
    $routes = [
        'GET /dashboard' => fn ($a) => dashboard_summary($a),
        'GET /approvals' => fn ($a) => ['items' => review_queue($a)],
        'GET /notifications' => fn ($a) => ['items' => list_notifications($a, isset($_GET['unread'])), 'unread' => unread_count($a)],
        'POST /notifications/read' => function ($a) {
            mark_notifications_read($a);
            return ['unread' => 0];
        },
        'GET /search' => fn ($a) => ['items' => search_everything($a, query_text('q'))],
        'GET /definitions' => fn ($a) => api_definitions($a),
        'GET /forms/{type}' => fn ($a, $type) => api_form($a, $type),
        'GET /position' => fn ($a) => consolidated_position($a, valid_date($_GET['date'] ?? '') ?? today()),
        'GET /obligations' => fn ($a) => api_page(list_obligations($a, ['member' => query_text('member'), 'open' => query_text('open') !== ''], page_number(), page_size()), fn ($o) => $o),
        'GET /recipient-records' => function ($a) {
            require_permission($a, 'finance.view');
            $from = "FROM round_recipients p JOIN cash_rounds c ON c.id = p.round_id JOIN meetings g ON g.id = c.meeting_id WHERE c.status = 'approved'";
            $total = (int) scalar("SELECT COUNT(*) $from");
            $items = rows("SELECT p.member_id, g.meeting_date, c.public_id AS cash_round_id, p.gross_payout, p.retained_savings, p.net_payout, p.recipient_ack, p.treasurer_ack, p.chairman_ack $from ORDER BY g.meeting_date DESC, p.id LIMIT ? OFFSET ?", [page_size(), (page_number() - 1) * page_size()]);
            return api_page(['items' => $items, 'total' => $total, 'pages' => max(1, (int) ceil($total / page_size()))], fn ($r) => ['member' => reference_label('member', $r['member_id'])] + array_diff_key($r, ['member_id' => 1]));
        },
        'GET /members/me' => fn ($a) => api_record($a, 'member', reference_label('member', $a['member_id'])['id'] ?? throw new AppError(404, 'NOT_FOUND', 'Your account is not linked to a member yet. Ask the system administrator.')),
        'GET /members/{id}/statement' => fn ($a, $id) => member_statement($a, $id, valid_date($_GET['date_from'] ?? ''), valid_date($_GET['date_to'] ?? '')),
        'GET /meetings/{id}/attendance' => function ($a, $id) {
            require_permission($a, 'governance.view');
            $m = present_record($a, 'meeting', load_record($a, 'meeting', $id));
            return ['row_version' => $m['row_version'], 'attendance' => $m['lines']['attendance']];
        },
        'PATCH /meetings/{id}/attendance' => function ($a, $id) {
            $input = json_input();
            save_record($a, 'meeting', $id, ['row_version' => $input['row_version'] ?? null, 'lines' => ['attendance' => $input['attendance'] ?? null]]);
            return api_record($a, 'meeting', $id);
        },
        'POST /accounts/suggested' => fn ($a) => ['added' => add_suggested_accounts($a)],
        'POST /accounts/{id}/active' => function ($a, $id) {
            $input = json_input();
            set_account_active($a, $id, ($input['active'] ?? null) === true, clean_version($input));
            return api_record($a, 'account', $id);
        },
        'GET /reconciliations/{id}/comparison' => function ($a, $id) {
            $r = load_record($a, 'reconciliation', $id);
            $s = reconciliation_state($r);
            return ['row_version' => $r['row_version'], 'statement' => ['account' => $s['statement']['account_name'], 'from' => $s['statement']['statement_from'], 'to' => $s['statement']['statement_to'], 'closing_value' => $s['statement']['closing_value']]] + array_diff_key($s, ['statement' => 1, 'statement_lines' => 1])
                + ['statement_lines' => array_map(fn ($l) => array_intersect_key($l, array_flip(['id', 'line_date', 'description', 'line_reference', 'amount', 'matched', 'open', 'explanation'])), $s['statement_lines'])];
        },
        'POST /reconciliations/{id}/changes' => function ($a, $id) {
            $input = json_input();
            return ['lines' => change_reconciliation($a, $id, text_input($input, 'change'), $input)];
        },
        'GET /imports/{id}/rows' => function ($a, $id) {
            $b = load_record($a, 'import_batch', $id);
            return ['items' => array_map(fn ($r) => ['row' => $r['source_row'], 'page' => $r['source_page'], 'state' => $r['row_state'], 'original' => json_decode($r['raw_data'], true), 'reviewed' => json_decode($r['reviewed_data'], true), 'problems' => json_decode($r['problems'], true), 'record_id' => $r['result_public_id']],
                rows('SELECT * FROM import_rows WHERE batch_id = ? ORDER BY source_row', [$b['id']]))];
        },
        'POST /imports/{id}/rows' => fn ($a, $id) => ['rows' => import_rows_from_csv($a, $id, text_input(json_input(), 'csv'))],
        'PATCH /imports/{id}/rows/{row}' => function ($a, $id, $row) {
            $input = json_input();
            return ['problems' => review_import_row($a, $id, (int) $row, text_input($input, 'state'), is_array($input['data'] ?? null) ? $input['data'] : [])];
        },
        'GET /documents' => fn ($a) => api_page(list_documents($a, ['q' => query_text('q'), 'category' => query_text('category'), 'ocr' => query_text('ocr')], page_number(), page_size()), fn ($d) => present_document($a, $d, false)),
        'POST /documents' => fn ($a) => present_document($a, load_document($a, store_document($a, null, $_POST, uploaded_files('files')))),
        'GET /documents/{id}' => fn ($a, $id) => present_document($a, load_document($a, $id)),
        'PATCH /documents/{id}' => function ($a, $id) {
            update_document($a, $id, json_input());
            return present_document($a, load_document($a, $id));
        },
        'POST /documents/{id}/versions' => fn ($a, $id) => present_document($a, load_document($a, store_document($a, $id, $_POST, uploaded_files('files')))),
        'GET /documents/{id}/download' => function ($a, $id) {
            $number = fn (string $name, int $default) => filter_var($_GET[$name] ?? $default, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: throw new AppError(404, 'NOT_FOUND', 'This file does not exist.');
            $latest = (int) scalar('SELECT MAX(version) FROM document_versions WHERE document_id = ?', [load_document($a, $id)['id']]);
            send_document_file($a, $id, $number('version', $latest), $number('page', 1), isset($_GET['preview']));
            exit;
        },
        'POST /documents/{id}/notes' => function ($a, $id) {
            add_document_note($a, $id, json_input()['text'] ?? null);
            return present_document($a, load_document($a, $id));
        },
        'POST /documents/{id}/links' => function ($a, $id) {
            $input = json_input();
            link_document($a, $id, text_input($input, 'record_type'), text_input($input, 'record_id'));
            return ['uses' => document_uses($a, (int) load_document($a, $id)['id'])];
        },
        'GET /documents/{id}/ocr' => function ($a, $id) {
            $s = transcription_state($a, $id);
            return ['state' => $s['job']['state'], 'error' => $s['job']['error_code'], 'version' => $s['version']['version'], 'pages' => $s['pages']];
        },
        'POST /documents/{id}/ocr' => function ($a, $id) {
            retry_ocr($a, $id);
            return ['state' => transcription_state($a, $id)['job']['state']];
        },
        'GET /documents/{id}/transcriptions' => function ($a, $id) {
            $s = transcription_state($a, $id);
            return ['text' => $s['transcription']['transcription'] ?? null, 'state' => $s['transcription']['state'] ?? null, 'revision' => (int) ($s['history'][0]['revision'] ?? 0), 'history' => array_map(fn ($h) => ['created_at' => iso_utc($h['created_at'])] + $h, $s['history'])];
        },
        'POST /documents/{id}/transcriptions' => function ($a, $id) {
            $input = json_input();
            save_transcription($a, $id, $input['text'] ?? null, ($input['approve'] ?? null) === true, is_int($input['base_revision'] ?? null) ? $input['base_revision'] : throw new AppError(400, 'INVALID_REQUEST', 'Send base_revision, the revision that was edited, or 0.'));
            return present_document($a, load_document($a, $id));
        },
        'GET /reports' => fn ($a) => ['items' => array_map(fn ($k, $r) => ['key' => $k, 'title' => $r[0], 'description' => $r[3], 'inputs' => $r[2]], array_keys(reports_for($a)), array_values(reports_for($a)))],
        'GET /reports/{key}' => function ($a, $key) {
            $input = array_filter(['from' => query_text('from'), 'to' => query_text('to'), 'member' => query_text('member'), 'round' => query_text('round')]);
            $format = query_text('format');
            return $format === '' || $format === 'json' ? build_report($a, $key, $input) : send_download(...export_report($a, $key, $input, $format));
        },
        'GET /audit' => fn ($a) => api_page(audit_list($a, ['action' => query_text('action'), 'from' => query_text('date_from'), 'to' => query_text('date_to')], page_number(), page_size()),
            fn ($e) => ['id' => $e['id'], 'time' => iso_utc($e['event_time']), 'action' => $e['action'], 'description' => AUDIT_ACTIONS[$e['action']] ?? $e['action'], 'by' => $e['actor_name'], 'record_type' => $e['entity_type'], 'record_id' => $e['entity_id'], 'request_id' => $e['request_id']]),
        'GET /settings' => function ($a) {
            $s = group_settings();
            return array_intersect_key($s, array_flip(['group_name', 'timezone', 'currency', 'meeting_day', 'meeting_time', 'default_venue', 'row_version']));
        },
        'PATCH /settings' => function ($a) {
            $input = json_input();
            $s = group_settings();
            update_group_settings($a, $input + ['meeting_time' => substr($s['meeting_time'], 0, 5)] + $s);
            return array_intersect_key(group_settings(), array_flip(['group_name', 'timezone', 'currency', 'meeting_day', 'meeting_time', 'default_venue', 'row_version']));
        },
    ];
    foreach (API_RESOURCES as $path => $type) {
        $def = record_type($type);
        $routes["GET /$path"] = function ($a) use ($type, $def) {
            $filters = ['q' => query_text('q'), 'status' => query_text('status'), 'date_from' => query_text('date_from'), 'date_to' => query_text('date_to'), 'sort' => query_text('sort')];
            foreach ($def['filters'] ?? [] as $column => $_) {
                $filters[$column] = query_text(substr($column, 0, -3));
            }
            return api_page(list_records($a, $type, $filters, page_number(), page_size()), fn ($r) => present_record($a, $type, $r, false));
        };
        $routes["GET /$path/{id}"] = fn ($a, $id) => api_record($a, $type, $id);
        if (empty($def['internal'])) {
            $routes["POST /$path"] = fn ($a) => api_record($a, $type, save_record($a, $type, null, json_input()));
            $routes["PATCH /$path/{id}"] = function ($a, $id) use ($type) {
                save_record($a, $type, $id, json_input());
                return api_record($a, $type, $id);
            };
        }
        if (has_workflow($def)) {
            $routes["POST /$path/{id}/decisions"] = function ($a, $id) use ($type) {
                $input = json_input();
                act_on_record($a, $type, $id, text_input($input, 'action'), clean_version($input), text_input($input, 'reason'));
                return api_record($a, $type, $id);
            };
        }
        if (!empty($def['reversible'])) {
            $routes["POST /$path/{id}/reversal"] = fn ($a, $id) => api_record($a, 'reversal', request_reversal($a, $type, $id, json_input()));
        }
    }
    return $routes;
}

function auth_routes(): array
{
    return [
        'POST /auth/login' => function (): array {
            $input = json_input(65536);
            $device = device_label($input);
            $userId = authenticate($input['login_identifier'] ?? null, $input['password'] ?? null, 'app');
            return transaction(fn () => issue_tokens($userId, uuid(), $device)) + ['user' => api_user(load_actor($userId))];
        },
        'POST /auth/refresh' => fn (): array => refresh_tokens(json_input(65536)['refresh_token'] ?? null),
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
            $input = json_input(65536);
            $device = device_label($input);
            $new = $input['new_password'] ?? null;
            change_own_password($actor, $input['current_password'] ?? null, $new, $new);
            return transaction(fn () => issue_tokens((int) $actor['id'], uuid(), $device)) + ['user' => api_user(load_actor((int) $actor['id']))];
        },
        'GET /auth/me' => fn (): array => ['user' => api_user(api_actor(true)[0])],
    ];
}

/** Finds the handler for a method and path. Fixed addresses win over ones with {id}. */
function run_api(string $method, string $path): mixed
{
    $auth = auth_routes();
    if (isset($auth["$method $path"])) {
        return $auth["$method $path"]();
    }
    $allowed = [];
    $routes = $auth + api_routes();
    uksort($routes, fn ($a, $b) => substr_count($a, '{') <=> substr_count($b, '{'));
    foreach ($routes as $route => $handler) {
        [$routeMethod, $pattern] = explode(' ', $route);
        if (!preg_match('#^' . preg_replace('/\{\w+\}/', '([A-Za-z0-9_-]{1,64})', $pattern) . '$#D', $path, $m)) {
            continue;
        }
        if ($routeMethod === $method) {
            return $handler(api_actor()[0], ...array_slice($m, 1));
        }
        $allowed[$routeMethod] = true;
    }
    if ($allowed) {
        throw new AppError(405, 'METHOD_NOT_ALLOWED', 'This address does not support that method.', [], ['Allow' => implode(', ', array_keys($allowed))]);
    }
    throw new AppError(404, 'NOT_FOUND', 'This address does not exist.');
}
