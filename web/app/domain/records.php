<?php
declare(strict_types=1);

/*
 * Every kind of record (receipt, meeting, minutes and so on) is described once in types_*.php:
 * its table, fields, permissions and rules. The functions here give all of them the same
 * validation, conflict detection, approval steps and audit trail, for pages and API alike.
 */

const STATUS_LABELS = ['draft' => 'Draft', 'submitted' => 'Submitted', 'approved' => 'Approved', 'rejected' => 'Needs changes', 'reversed' => 'Reversed', 'superseded' => 'Superseded'];
const SOURCE_QUALITY = ['official' => 'Official', 'member_supplied' => 'Supplied by a member', 'reconstructed' => 'Reconstructed', 'unverified' => 'Unverified'];

function record_types(): array
{
    static $types = null;
    return $types ??= governance_types() + finance_types() + account_types() + import_types();
}

function record_type(string $type): array
{
    return record_types()[$type] ?? throw new AppError(404, 'NOT_FOUND', 'This kind of record does not exist.');
}

function has_workflow(array $def): bool
{
    return isset($def['approve']);
}

/** Only one approval or posting runs at a time. This must be the first statement of its transaction, so later reads are current. */
function lock_ledger(): void
{
    q('SELECT id FROM audit_chain_head WHERE id = 1 FOR UPDATE');
}

/** Which rows the actor may see: full access, a limited scope, or none (403). */
function record_scope(array $actor, string $type): array
{
    $def = record_type($type);
    if (can($actor, $def['view'])) {
        return [$def['base'] ?? '1 = 1', []];
    }
    if (isset($def['scope']) && can($actor, 'own.view')) {
        return $def['scope']($actor);
    }
    throw new AppError(403, 'FORBIDDEN', 'Your role does not allow this.');
}

function can_open_type(array $actor, string $type): bool
{
    $def = record_type($type);
    return can($actor, $def['view']) || (isset($def['scope']) && can($actor, 'own.view'));
}

// ---------------------------------------------------------------- references

/** SQL for the things a field can point to: id, public id and a readable label. */
function reference_sources(): array
{
    return [
        'member' => ['members', "CONCAT(t.full_name, ' (', t.member_code, ')')", 't.full_name', '1 = 1'],
        'user' => ['users', 't.name', 't.name', "t.status = 'active'"],
        'meeting' => ['meetings', "CONCAT(DATE_FORMAT(t.meeting_date, '%e %b %Y'), ' (', t.meeting_code, ')')", 't.meeting_date DESC', "t.state <> 'cancelled'"],
        'resolution' => ['resolutions', "CONCAT(t.title, ', ', DATE_FORMAT(t.effective_date, '%e %b %Y'))", 't.effective_date DESC', "t.status IN ('draft', 'submitted', 'approved')"],
        'policy' => ['policy_versions', "CONCAT(t.version_label, ', from ', DATE_FORMAT(t.effective_from, '%e %b %Y'))", 't.effective_from DESC', "t.status = 'approved'"],
        'document' => ['documents', "CONCAT(t.doc_code, ' ', t.title)", 't.id DESC', '1 = 1'],
        'account' => ['accounts', "CONCAT(t.code, ' ', t.name)", 't.code', "t.status = 'approved' AND t.active = 1"],
        'money_account' => ['accounts', "CONCAT(t.code, ' ', t.name)", 't.code', "t.status = 'approved' AND t.active = 1 AND t.class = 'asset'"],
        'cycle' => ['cycles', 't.name', 't.starts_on DESC', "t.status = 'approved'"],
        'statement' => ['statements', "CONCAT((SELECT a.name FROM accounts a WHERE a.id = t.account_id), ', to ', DATE_FORMAT(t.statement_to, '%e %b %Y'))", 't.statement_to DESC', "t.status = 'approved'"],
        'receipt' => ['receipts', "CONCAT(t.receipt_no, ', ', (SELECT m.full_name FROM members m WHERE m.id = t.member_id), ', UGX ', FORMAT(t.amount, 0))", 't.id DESC', "t.status = 'approved' AND t.member_id IS NOT NULL"],
        'obligation' => ['obligations', "CONCAT((SELECT m.full_name FROM members m WHERE m.id = t.member_id), ': ', t.description, ', due ', DATE_FORMAT(t.due_date, '%e %b %Y'))", 't.member_id, t.due_date', 't.cancelled = 0'],
    ];
}

/** @return array<string,string> public id => label, for choosing */
function reference_options(array $actor, string $kind): array
{
    [$table, $label, $order, $where] = reference_sources()[$kind];
    $params = [];
    if ($kind === 'document') {
        [$where, $params] = document_scope($actor);
    } elseif ($kind === 'obligation') {
        $where .= ' AND (SELECT b.open_amount FROM obligation_balances b WHERE b.obligation_id = t.id) > 0';
    }
    return array_column(rows("SELECT t.public_id, $label AS label FROM $table t WHERE $where ORDER BY $order LIMIT 500", $params), 'label', 'public_id');
}

function reference_id(array $actor, string $kind, string $publicId): ?int
{
    [$table, , , $where] = reference_sources()[$kind];
    $params = [$publicId];
    if ($kind === 'document') {
        [$where, $extra] = document_scope($actor);
        $params = [$publicId, ...$extra];
    }
    $id = scalar("SELECT t.id FROM $table t WHERE t.public_id = ? AND ($where)", $params);
    return $id === false ? null : (int) $id;
}

/** @return ?array{id:string,label:string} */
function reference_label(string $kind, mixed $id): ?array
{
    if ($id === null) {
        return null;
    }
    [$table, $label] = reference_sources()[$kind];
    return row("SELECT t.public_id AS id, $label AS label FROM $table t WHERE t.id = ?", [$id]);
}

// ---------------------------------------------------------------- reading

function record_columns(array $def): array
{
    $columns = array_column($def['fields'], 'name');
    if (isset($def['number'])) {
        $columns[] = $def['number'][0];
    }
    return array_merge($columns, $def['shown'] ?? []);
}

function load_lines(array $def, int $id): array
{
    $lines = [];
    foreach ($def['lines'] ?? [] as $name => $line) {
        $lines[$name] = rows("SELECT * FROM {$line['table']} WHERE {$line['fk']} = ? AND (" . ($line['where'] ?? '1 = 1') . ') ORDER BY id', [$id]);
    }
    return $lines;
}

/** The stored row with its lines. $actor null skips the access check, for internal use after one was made. */
function load_record(?array $actor, string $type, string $publicId, bool $forUpdate = false): array
{
    $def = record_type($type);
    [$where, $params] = $actor ? record_scope($actor, $type) : ['1 = 1', []];
    $record = row("SELECT t.* FROM {$def['table']} t WHERE t.public_id = ? AND ($where)" . ($forUpdate ? ' FOR UPDATE' : ''), [$publicId, ...$params]);
    if (!$record) {
        throw new AppError(404, 'NOT_FOUND', 'This record does not exist, or you may not see it.');
    }
    $record['lines'] = load_lines($def, (int) $record['id']);
    return $record;
}

function record_title(string $type, array $record): string
{
    return (string) record_type($type)['title']($record);
}

function present_value(array $field, mixed $value): mixed
{
    return match (true) {
        str_starts_with($field['type'], 'ref:') => reference_label(substr($field['type'], 4), $value),
        $field['type'] === 'bool' => (bool) $value,
        $field['type'] === 'time' => $value === null ? null : substr($value, 0, 5),
        default => $value,
    };
}

/** A linked document's name can be private too. */
function visible_document(array $actor, ?int $id): ?array
{
    $document = reference_label('document', $id);
    return $document === null || reference_id($actor, 'document', $document['id']) !== null ? $document : ['id' => null, 'label' => 'A document you may not open'];
}

/** The shape sent by the API. Internal ids never leave the server. */
function present_record(array $actor, string $type, array $record, bool $full = true): array
{
    $def = record_type($type);
    $out = ['id' => $record['public_id'], 'type' => $type, 'title' => record_title($type, $record), 'row_version' => $record['row_version']];
    if (has_workflow($def)) {
        $out['status'] = $record['status'];
    }
    if (isset($def['number'])) {
        $out[$def['number'][0]] = $record[$def['number'][0]];
    }
    foreach ($def['fields'] as $field) {
        if (!empty($field['private']) && !can($actor, $def['view'])) {
            continue;
        }
        $out[$field['name']] = $field['type'] === 'ref:document' ? visible_document($actor, $record[$field['name']]) : present_value($field, $record[$field['name']]);
    }
    foreach ($def['shown'] ?? [] as $column) {
        $out[$column] = $record[$column];
    }
    if ($full) {
        foreach ($def['lines'] ?? [] as $name => $line) {
            if (!empty($line['private']) && !can($actor, $def['view'])) {
                continue;
            }
            $out['lines'][$name] = array_map(fn ($r) => array_combine(array_column($line['fields'], 'name'), array_map(fn ($f) => present_value($f, $r[$f['name']]), $line['fields'])), $record['lines'][$name]);
        }
        $out['actions'] = array_keys(array_filter(record_actions($actor, $type, $record)));
    }
    return $out;
}

/** What this person may do with this record now. */
function record_actions(array $actor, string $type, array $record): array
{
    $def = record_type($type);
    $prepare = can($actor, $def['prepare']);
    if (!has_workflow($def)) {
        return ['edit' => $prepare];
    }
    $open = in_array($record['status'], ['draft', 'rejected'], true) && !($def['automatic'] ?? fn () => false)($record);
    $decide = $record['status'] === 'submitted' && can($actor, $def['approve']) && !took_part($actor, $type, $record);
    return ['edit' => $prepare && $open, 'submit' => $prepare && $open, 'withdraw' => $prepare && $record['status'] === 'submitted',
        'approve' => $decide, 'reject' => $decide,
        'publish' => !empty($def['publish']) && $record['status'] === 'approved' && !$record['published'] && can($actor, 'governance.publish'),
        'unpublish' => !empty($def['publish']) && $record['status'] === 'approved' && $record['published'] && can($actor, 'governance.publish'),
        'reverse' => !empty($def['reversible']) && $record['status'] === 'approved' && can($actor, 'finance.prepare')];
}

/** True when the actor created, edited or submitted the record at any time. */
function took_part(array $actor, string $type, array $record): bool
{
    $id = (int) $actor['id'];
    return in_array($id, [(int) $record['created_by'], (int) $record['updated_by'], (int) $record['submitted_by']], true)
        || (bool) scalar("SELECT 1 FROM audit_events WHERE entity_type = ? AND entity_id = ? AND actor_id = ? AND action IN ('record.created', 'record.updated', 'record.submitted') LIMIT 1", [$type, $record['public_id'], $id]);
}

/** @return array{items:array,total:int,page:int,pages:int} */
function list_records(array $actor, string $type, array $filters = [], int $page = 1, int $pageSize = 25): array
{
    $def = record_type($type);
    [$scope, $params] = record_scope($actor, $type);
    $where = ["($scope)"];
    if (($filters['q'] ?? '') !== '' && !empty($def['search'])) {
        $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
        $where[] = '(' . implode(' OR ', array_map(fn ($c) => "$c LIKE ?", $def['search'])) . ')';
        array_push($params, ...array_fill(0, count($def['search']), $like));
    }
    if (has_workflow($def) && isset(STATUS_LABELS[$filters['status'] ?? ''])) {
        $where[] = 't.status = ?';
        $params[] = $filters['status'];
    }
    foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $operator) {
        if (isset($def['date']) && ($day = valid_date($filters[$key] ?? ''))) {
            $where[] = "t.{$def['date']} $operator ?";
            $params[] = $day;
        }
    }
    foreach ($def['filters'] ?? [] as $column => $kind) {
        if (is_string($filters[$column] ?? null) && $filters[$column] !== '') {
            $where[] = "t.$column = ?";
            $params[] = reference_any_id($kind, $filters[$column]) ?? 0;
        }
    }
    $sqlWhere = implode(' AND ', $where);
    $total = (int) scalar("SELECT COUNT(*) FROM {$def['table']} t WHERE $sqlWhere", $params);
    $order = $def['order'] ?? (isset($def['date']) ? "t.{$def['date']} DESC, t.id DESC" : 't.id DESC');
    // "column" or "-column", only for columns shown in the list.
    $sort = ltrim($filters['sort'] ?? '', '-');
    if ($sort !== '') {
        if (!in_array($sort, $def['columns'], true)) {
            throw new AppError(400, 'INVALID_REQUEST', 'The list cannot be sorted by that. Use one of: ' . implode(', ', $def['columns']) . '.');
        }
        $order = "t.$sort " . ($filters['sort'][0] === '-' ? 'DESC' : 'ASC') . ', t.id DESC';
    }
    $items = rows("SELECT t.* FROM {$def['table']} t WHERE $sqlWhere ORDER BY $order LIMIT ? OFFSET ?", [...$params, $pageSize, ($page - 1) * $pageSize]);
    return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $pageSize))];
}

function reference_any_id(string $kind, string $publicId): ?int
{
    $id = scalar('SELECT id FROM ' . reference_sources()[$kind][0] . ' WHERE public_id = ?', [$publicId]);
    return $id === false ? null : (int) $id;
}

// ---------------------------------------------------------------- validating

function clean_field(array $actor, array $field, mixed $raw, mixed $stored, array &$errors, string $key): mixed
{
    $label = $field['label'];
    $raw = is_int($raw) || is_bool($raw) ? (string) (int) $raw : $raw;
    $blank = $raw === null || (is_string($raw) && trim($raw) === '');
    if ($field['type'] === 'bool') {
        return in_array($raw, ['1', 'on', 'true'], true) ? 1 : 0;
    }
    if ($blank) {
        if (!empty($field['required'])) {
            $errors[$key] = "$label is needed.";
        }
        return in_array($field['type'], ['text', 'textarea'], true) && empty($field['nullable']) ? '' : ($field['type'] === 'money' && !empty($field['zero']) ? '0.00' : null);
    }
    if (!is_string($raw) || !mb_check_encoding($raw, 'UTF-8')) {
        $errors[$key] = "$label is not valid.";
        return null;
    }
    $raw = trim($raw);
    if (str_starts_with($field['type'], 'ref:')) {
        $kind = substr($field['type'], 4);
        $id = reference_id($actor, $kind, $raw);
        // A value already on the record stays valid even if it is no longer offered for new ones.
        if ($id === null && $stored !== null && (reference_label($kind, $stored)['id'] ?? null) === $raw) {
            $id = (int) $stored;
        }
        if ($id === null) {
            $errors[$key] = "Choose $label from the list.";
        }
        return $id;
    }
    switch ($field['type']) {
        case 'text':
        case 'textarea':
            $max = $field['max'] ?? ($field['type'] === 'text' ? 200 : 50000);
            $raw = $field['type'] === 'text' ? preg_replace('/\s+/u', ' ', $raw) : str_replace("\r\n", "\n", $raw);
            if (mb_strlen($raw) > $max) {
                $errors[$key] = "$label can have at most " . number_format($max) . ' characters.';
            } elseif (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|[\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', $raw)) {
                $errors[$key] = "$label contains hidden characters.";
            }
            return $raw;
        case 'date':
            $day = valid_date($raw);
            if (!$day) {
                $errors[$key] = "$label is not a valid date.";
            } elseif (!empty($field['past']) && $day > today()) {
                $errors[$key] = "$label cannot be in the future.";
            }
            return $day;
        case 'time':
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $raw)) {
                $errors[$key] = "$label is not a valid time.";
                return null;
            }
            return substr($raw, 0, 5) . ':00';
        case 'money':
            $money = parse_money($raw);
            if ($money === null) {
                $errors[$key] = "$label is not an amount. Example: 50,000.";
            } elseif (empty($field['negative']) && $money[0] === '-') {
                $errors[$key] = "$label cannot be below zero.";
            } elseif (empty($field['zero']) && money_to_cents($money) === 0) {
                $errors[$key] = "$label must be more than zero.";
            }
            return $money;
        case 'int':
            $number = filter_var($raw, FILTER_VALIDATE_INT, ['options' => ['min_range' => $field['min'] ?? 0, 'max_range' => $field['max'] ?? 60000]]);
            if ($number === false) {
                $errors[$key] = "$label must be a whole number" . (isset($field['min']) ? " of at least {$field['min']}" : '') . '.';
                return null;
            }
            return $number;
        case 'select':
            if (!isset($field['options'][$raw])) {
                $errors[$key] = "Choose $label from the list.";
                return null;
            }
            return $raw;
    }
    throw new LogicException('Unknown field type.');
}

function clean_lines(array $actor, array $line, mixed $raw, array $stored, array &$errors, string $name): array
{
    $clean = [];
    $rowErrors = [];
    if (!is_array($raw) || count($raw) > 500) {
        $errors["lines.$name"] = 'The rows could not be read.';
        return [];
    }
    $position = 0;
    foreach ($raw as $input) {
        $position++;
        $input = is_array($input) ? $input : [];
        if (trim(is_scalar($input[$line['blank']] ?? '') ? (string) ($input[$line['blank']] ?? '') : 'x') === '') {
            $typed = array_filter($line['fields'], fn ($f) => !in_array($f['type'], ['bool', 'select'], true) && !str_starts_with($f['type'], 'ref:') && !isset($f['default']) && is_string($input[$f['name']] ?? null) && !in_array(trim($input[$f['name']]), ['', '0', '0.00'], true));
            if (!$typed || !empty($line['prefilled'])) {
                continue;
            }
        }
        $values = [];
        $problems = [];
        foreach ($line['fields'] as $field) {
            $old = null;
            if (str_starts_with($field['type'], 'ref:')) {
                foreach ($stored as $s) {
                    if ((reference_label(substr($field['type'], 4), $s[$field['name']])['id'] ?? null) === ($input[$field['name']] ?? null)) {
                        $old = $s[$field['name']];
                    }
                }
            }
            $values[$field['name']] = clean_field($actor, $field, $input[$field['name']] ?? null, $old, $problems, $field['name']);
        }
        if ($problems) {
            $rowErrors[] = "Row $position: " . implode(' ', $problems);
        }
        if (isset($line['unique'])) {
            $key = $values[$line['unique']];
            if ($key !== null && in_array($key, array_column($clean, $line['unique']), true)) {
                $rowErrors[] = "Row $position repeats an earlier row.";
            }
        }
        $clean[] = $values;
    }
    if ($rowErrors) {
        $errors["lines.$name"] = implode(' ', array_slice($rowErrors, 0, 5));
    }
    return $clean;
}

// ---------------------------------------------------------------- writing

/**
 * Creates or changes a record. Fields left out of $input keep their stored value.
 * An idempotency_key makes a repeated create return the first result.
 */
function save_record(array $actor, string $type, ?string $publicId, array $input): string
{
    $def = record_type($type);
    require_permission($actor, $def['prepare']);
    if (!empty($def['internal'])) {
        throw new AppError(404, 'NOT_FOUND', 'This kind of record cannot be entered directly.');
    }
    $key = $publicId === null ? idempotency_key($input) : null;
    $hash = hash('sha256', json_encode([$type, array_diff_key($input, ['csrf' => 1, 'idempotency_key' => 1])], JSON_INVALID_UTF8_SUBSTITUTE));
    try {
        return transaction(function () use ($actor, $type, $def, $publicId, $input, $key, $hash) {
            lock_ledger();
            if ($key !== null && ($done = idempotent_result($actor, $key, $type, $hash))) {
                return $done;
            }
            $old = $publicId === null ? null : load_record($actor, $type, $publicId, true);
            if ($old) {
                if ((int) $old['row_version'] !== clean_version($input)) {
                    throw new ConflictError();
                }
                if (!record_actions($actor, $type, $old)['edit']) {
                    throw new AppError(409, 'CONFLICT', 'This record can no longer be changed. Approved records are corrected by a reversal or a new record.');
                }
            }
            $errors = [];
            $values = [];
            foreach ($def['fields'] as $field) {
                $name = $field['name'];
                $values[$name] = $old && !array_key_exists($name, $input) ? $old[$name]
                    : clean_field($actor, $field, array_key_exists($name, $input) ? $input[$name] : ($field['default'] ?? null), $old[$name] ?? null, $errors, $name);
            }
            $lines = [];
            foreach ($def['lines'] ?? [] as $name => $line) {
                $given = is_array($input['lines'] ?? null) && array_key_exists($name, $input['lines']);
                $lines[$name] = $given ? clean_lines($actor, $line, $input['lines'][$name], $old['lines'][$name] ?? [], $errors, $name)
                    : array_map(fn ($r) => array_intersect_key($r, array_flip(array_column($line['fields'], 'name'))), $old['lines'][$name] ?? []);
            }
            if (!$errors && isset($def['check'])) {
                $def['check']($values, $lines, $old, $errors);
            }
            if ($errors) {
                throw new ValidationError($errors);
            }
            return write_record($actor, $type, $old, $values, $lines, $key, $hash);
        });
    } catch (PDOException $e) {
        if (is_duplicate_key($e)) {
            throw new ValidationError(duplicate_field($def, $e), 'This is already recorded.');
        }
        throw $e;
    }
}

function duplicate_field(array $def, PDOException $e): array
{
    foreach ($def['unique'] ?? [] as $index => [$field, $message]) {
        if (str_contains($e->getMessage(), $index)) {
            return [$field => $message];
        }
    }
    return ['record' => 'Another record already has these details.'];
}

function write_record(array $actor, string $type, ?array $old, array $values, array $lines, ?string $key, string $hash): string
{
    $def = record_type($type);
    $actorId = (int) $actor['id'];
    if ($old) {
        $changed = array_keys(array_filter($values, fn ($v, $k) => (string) $old[$k] !== (string) $v, ARRAY_FILTER_USE_BOTH));
        $sets = implode(', ', array_map(fn ($c) => "$c = ?", array_keys($values)));
        q("UPDATE {$def['table']} SET $sets, updated_by = ?, row_version = row_version + 1 WHERE id = ?", [...array_values($values), $actorId, $old['id']]);
        [$id, $publicId] = [(int) $old['id'], $old['public_id']];
        $details = ['changed' => $changed] + audit_amounts($def, $values, $old);
        audit('record.updated', $type, $publicId, $details, $actorId);
    } else {
        $publicId = uuid();
        $columns = $values + ['public_id' => $publicId, 'created_by' => $actorId, 'updated_by' => $actorId];
        if (isset($def['number'])) {
            $columns[$def['number'][0]] = bin2hex(random_bytes(8));
        }
        q("INSERT INTO {$def['table']} (" . implode(', ', array_keys($columns)) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')', array_values($columns));
        $id = (int) db()->lastInsertId();
        if (isset($def['number'])) {
            [$column, $prefix] = $def['number'];
            q("UPDATE {$def['table']} SET $column = ? WHERE id = ?", [sprintf('%s-%04d', $prefix, $id), $id]);
        }
        audit('record.created', $type, $publicId, audit_amounts($def, $values), $actorId);
        if ($key !== null) {
            save_idempotent_result($actor, $key, $type, $hash, $publicId);
        }
    }
    foreach ($def['lines'] ?? [] as $name => $line) {
        q("DELETE FROM {$line['table']} WHERE {$line['fk']} = ?", [$id]);
        foreach ($lines[$name] as $position => $values2) {
            $columns = [$line['fk'] => $id] + $values2 + (isset($line['derive']) ? $line['derive']($values2, $position) : []) + (isset($line['stamp']) ? ['public_id' => uuid(), 'created_by' => $actorId, 'updated_by' => $actorId] : []);
            q("INSERT INTO {$line['table']} (" . implode(', ', array_keys($columns)) . ') VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')', array_values($columns));
        }
    }
    if (isset($def['saved'])) {
        $def['saved'](load_record(null, $type, $publicId), $actor);
    }
    return $publicId;
}

/** Money and dates are worth keeping in the history; free text and names are not. */
function audit_amounts(array $def, array $values, ?array $old = null): array
{
    $details = [];
    foreach ($def['fields'] as $f) {
        if (in_array($f['type'], ['money', 'date', 'select', 'int'], true) && $values[$f['name']] !== null && (!$old || (string) $old[$f['name']] !== (string) $values[$f['name']])) {
            $details[$f['name']] = $old ? ['from' => $old[$f['name']], 'to' => $values[$f['name']]] : $values[$f['name']];
        }
    }
    return $details;
}

function idempotency_key(array $input): ?string
{
    $key = $input['idempotency_key'] ?? null;
    if ($key === null || $key === '') {
        return null;
    }
    if (!is_string($key) || !preg_match('/^[A-Za-z0-9_-]{8,80}$/', $key)) {
        throw new AppError(400, 'INVALID_REQUEST', 'The idempotency key is not valid.');
    }
    return $key;
}

function idempotent_result(array $actor, string $key, string $operation, string $hash): ?string
{
    $done = row('SELECT operation, request_hash, result_public_id FROM idempotency_keys WHERE user_id = ? AND idempotency_key = ?', [$actor['id'], $key]);
    if (!$done) {
        return null;
    }
    if ($done['operation'] !== $operation || !hash_equals($done['request_hash'], $hash)) {
        throw new AppError(409, 'CONFLICT', 'This was already sent with different details. Open the saved record to check it.');
    }
    return $done['result_public_id'];
}

function save_idempotent_result(array $actor, string $key, string $operation, string $hash, string $publicId): void
{
    q('INSERT INTO idempotency_keys (user_id, idempotency_key, operation, request_hash, result_public_id) VALUES (?, ?, ?, ?, ?)', [$actor['id'], $key, $operation, $hash, $publicId]);
}

/** Runs submit, withdraw, approve, reject, publish or unpublish. */
function act_on_record(array $actor, string $type, string $publicId, string $action, int $version, string $reason = ''): void
{
    $def = record_type($type);
    if (!has_workflow($def)) {
        throw new AppError(404, 'NOT_FOUND', 'This record has no approval steps.');
    }
    $reason = trim($reason);
    if (mb_strlen($reason) > 500 || !mb_check_encoding($reason, 'UTF-8')) {
        throw new ValidationError(['reason' => 'Use at most 500 characters.']);
    }
    transaction(function () use ($actor, $type, $def, $publicId, $action, $version, $reason) {
        lock_ledger();
        $record = load_record($actor, $type, $publicId, true);
        if (in_array($action, ['approve', 'reject'], true)) {
            require_permission($actor, $def['approve']);
            if ($record['status'] === 'submitted' && took_part($actor, $type, $record)) {
                throw new AppError(403, 'SELF_APPROVAL', 'You helped prepare this record, so someone else must decide on it.');
            }
        } elseif (in_array($action, ['submit', 'withdraw'], true)) {
            require_permission($actor, $def['prepare']);
        } else {
            require_permission($actor, 'governance.publish');
        }
        if ((int) $record['row_version'] !== $version) {
            throw new ConflictError();
        }
        if (!(record_actions($actor, $type, $record)[$action] ?? false)) {
            throw new AppError(409, 'CONFLICT', 'This cannot be done while the record is ' . strtolower(STATUS_LABELS[$record['status']]) . '.');
        }
        $id = (int) $record['id'];
        $actorId = (int) $actor['id'];
        if (in_array($action, ['submit', 'approve'], true) && isset($def['submit'])) {
            // Checked again at approval, because other records may have changed since.
            $problems = [];
            $def['submit']($record, $problems);
            if ($problems) {
                throw new ValidationError($problems, ($action === 'submit' ? 'This is not ready to submit. ' : 'This cannot be approved. ') . implode(' ', $problems));
            }
        }
        if ($action === 'reject' && $reason === '') {
            throw new ValidationError(['reason' => 'Say what needs to change.']);
        }
        match ($action) {
            'submit' => q("UPDATE {$def['table']} SET status = 'submitted', submitted_by = ?, submitted_at = UTC_TIMESTAMP(), row_version = row_version + 1 WHERE id = ?", [$actorId, $id]),
            'withdraw' => q("UPDATE {$def['table']} SET status = 'draft', row_version = row_version + 1 WHERE id = ?", [$id]),
            'approve' => q("UPDATE {$def['table']} SET status = 'approved', approved_by = ?, approved_at = UTC_TIMESTAMP(), row_version = row_version + 1 WHERE id = ?", [$actorId, $id]),
            'reject' => q("UPDATE {$def['table']} SET status = 'rejected', row_version = row_version + 1 WHERE id = ?", [$id]),
            'publish' => q("UPDATE {$def['table']} SET published = 1, row_version = row_version + 1 WHERE id = ?", [$id]),
            'unpublish' => q("UPDATE {$def['table']} SET published = 0, row_version = row_version + 1 WHERE id = ?", [$id]),
        };
        if ($action === 'approve' && isset($def['approved'])) {
            $problems = [];
            $def['approved']($record, $actor, $problems);
            if ($problems) {
                throw new ValidationError($problems, 'This cannot be approved. ' . implode(' ', $problems));
            }
        }
        $words = ['submit' => 'submitted', 'withdraw' => 'withdrawn', 'approve' => 'approved', 'reject' => 'rejected', 'publish' => 'published', 'unpublish' => 'unpublished'];
        if (!in_array($action, ['publish', 'unpublish'], true)) {
            q('INSERT INTO approvals (actor_id, entity_type, entity_id, decision, reason, entity_version, decided_at) VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())', [$actorId, $type, $id, $words[$action], $reason, $version]);
        }
        audit("record.{$words[$action]}", $type, $publicId, $reason !== '' ? ['reason' => $reason] : [], $actorId);
        $title = $def['label'] . ': ' . record_title($type, $record);
        if ($action === 'submit') {
            notify_holders($def['approve'], $actorId, 'review', "Ready for review. $title", $type, $publicId);
        } elseif ($action === 'approve' || $action === 'reject') {
            notify_user((int) $record['submitted_by'], 'decision', ($action === 'approve' ? 'Approved. ' : 'Needs changes. ') . $title, $type, $publicId);
        }
    });
}

function record_history(string $type, array $record): array
{
    return rows('SELECT a.decision, a.reason, a.decided_at, u.name FROM approvals a JOIN users u ON u.id = a.actor_id WHERE a.entity_type = ? AND a.entity_id = ? ORDER BY a.id', [$type, $record['id']]);
}

/** Submitted records this person may decide on, oldest first. */
function review_queue(array $actor, int $limit = 100): array
{
    $queue = [];
    foreach (record_types() as $type => $def) {
        if (!has_workflow($def) || !can($actor, $def['approve'])) {
            continue;
        }
        foreach (rows("SELECT * FROM {$def['table']} WHERE status = 'submitted' ORDER BY submitted_at LIMIT 100") as $record) {
            if (!took_part($actor, $type, $record)) {
                $queue[] = ['type' => $type, 'type_label' => $def['label'], 'id' => $record['public_id'], 'title' => record_title($type, $record), 'submitted_at' => iso_utc($record['submitted_at'])];
            }
        }
    }
    usort($queue, fn ($a, $b) => $a['submitted_at'] <=> $b['submitted_at']);
    return array_slice($queue, 0, $limit);
}

// ---------------------------------------------------------------- notifications

function notify_user(int $userId, string $kind, string $message, string $type, string $publicId): void
{
    q('INSERT INTO notifications (user_id, notification_type, message, entity_type, entity_public_id, created_at) VALUES (?, ?, ?, ?, ?, UTC_TIMESTAMP())', [$userId, $kind, mb_substr($message, 0, 300), $type, $publicId]);
}

function notify_holders(string $permission, int $exceptUserId, string $kind, string $message, string $type, string $publicId): void
{
    $ids = q("SELECT DISTINCT u.id FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id
        WHERE p.code = ? AND u.status = 'active' AND u.id <> ? AND (ur.expires_at IS NULL OR ur.expires_at > UTC_TIMESTAMP())", [$permission, $exceptUserId])->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        notify_user((int) $id, $kind, $message, $type, $publicId);
    }
}

function list_notifications(array $actor, bool $unreadOnly = false): array
{
    return array_map(fn ($n) => ['id' => $n['id'], 'kind' => $n['notification_type'], 'message' => $n['message'], 'record_type' => $n['entity_type'], 'record_id' => $n['entity_public_id'], 'created_at' => iso_utc($n['created_at']), 'read' => $n['read_at'] !== null],
        rows('SELECT * FROM notifications WHERE user_id = ?' . ($unreadOnly ? ' AND read_at IS NULL' : '') . ' ORDER BY id DESC LIMIT 100', [$actor['id']]));
}

function unread_count(array $actor): int
{
    return (int) scalar('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND read_at IS NULL', [$actor['id']]);
}

function mark_notifications_read(array $actor): void
{
    q('UPDATE notifications SET read_at = UTC_TIMESTAMP() WHERE user_id = ? AND read_at IS NULL', [$actor['id']]);
}

/** Today in the group's time zone. */
function today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone(group_settings()['timezone'])))->format('Y-m-d');
}
