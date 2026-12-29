<?php
declare(strict_types=1);

const AUDIT_ACTIONS = [
    'auth.login' => 'Signed in',
    'auth.login_failed' => 'Failed sign-in',
    'auth.login_blocked' => 'Sign-in blocked after too many attempts',
    'auth.logout' => 'Signed out',
    'auth.password_changed' => 'Changed own password',
    'auth.token_reuse' => 'Old app sign-in reused; that device was signed out',
    'user.created' => 'Created an account',
    'user.updated' => 'Changed an account',
    'user.password_reset' => 'Reset a password',
    'role.permissions_changed' => 'Changed a role',
    'settings.updated' => 'Changed the group settings',
    'record.created' => 'Added a record', 'record.updated' => 'Changed a draft', 'record.submitted' => 'Submitted for review', 'record.withdrawn' => 'Took back to draft',
    'record.approved' => 'Approved', 'record.rejected' => 'Sent back', 'record.published' => 'Published to members', 'record.unpublished' => 'Stopped publishing', 'record.reversed' => 'Reversed',
    'journal.posted' => 'Journal entry made', 'account.opened' => 'Opened an account', 'account.closed' => 'Closed an account',
    'document.uploaded' => 'Uploaded a document', 'document.version_added' => 'Added a document version', 'document.updated' => 'Changed document details', 'document.noted' => 'Commented on a document', 'document.linked' => 'Linked a document',
    'document.downloaded' => 'Downloaded an original', 'document.text_edited' => 'Edited document text', 'document.text_approved' => 'Approved document text', 'document.read_again' => 'Asked to read a document again',
    'report.exported' => 'Exported a report', 'backup.made' => 'Made a backup', 'backup.restore_tested' => 'Tested a restore',
];

function audit_hash(array $e): string
{
    $fields = ['id', 'event_time', 'actor_id', 'action', 'entity_type', 'entity_id', 'request_id', 'details', 'prev_hash'];
    $values = array_map(fn ($f) => $e[$f] === null ? null : (string) $e[$f], $fields);
    return hash_hmac('sha256', json_encode($values, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), purpose_key('audit'));
}

/** Records an event. Call it inside the transaction that makes the change. Never pass secrets or contact details. */
function audit(string $action, string $entityType, string|int|null $entityId, array $details = [], ?int $actorId = null): void
{
    transaction(function () use ($action, $entityType, $entityId, $details, $actorId) {
        $head = row('SELECT last_event_id, last_hash FROM audit_chain_head WHERE id = 1 FOR UPDATE');
        $event = [
            'id' => (int) $head['last_event_id'] + 1,
            'event_time' => (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'),
            'actor_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId === null ? null : (string) $entityId,
            'request_id' => request_id(),
            'details' => json_encode((object) $details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'prev_hash' => $head['last_hash'],
        ];
        $event['event_hash'] = audit_hash($event);
        q('INSERT INTO audit_events (id, event_time, actor_id, action, entity_type, entity_id, request_id, details, prev_hash, event_hash)
           VALUES (:id, :event_time, :actor_id, :action, :entity_type, :entity_id, :request_id, :details, :prev_hash, :event_hash)', $event);
        q('UPDATE audit_chain_head SET last_event_id = ?, last_hash = ? WHERE id = 1', [$event['id'], $event['event_hash']]);
    });
}

/** @return array{ok:bool,checked:int,problem:?string} */
function audit_verify(): array
{
    return transaction(function () {
        // Holding the head row keeps new events out while the chain is read.
        $head = row('SELECT last_event_id, last_hash FROM audit_chain_head WHERE id = 1 FOR UPDATE');
        $prev = str_repeat('0', 64);
        $expected = 1;
        do {
            $batch = rows('SELECT * FROM audit_events WHERE id >= ? ORDER BY id LIMIT 1000', [$expected]);
            foreach ($batch as $e) {
                if ((int) $e['id'] !== $expected) {
                    return ['ok' => false, 'checked' => $expected - 1, 'problem' => "Event $expected is missing."];
                }
                if ($e['prev_hash'] !== $prev || !hash_equals(audit_hash($e), $e['event_hash'])) {
                    return ['ok' => false, 'checked' => $expected - 1, 'problem' => "Event $expected was altered."];
                }
                $prev = $e['event_hash'];
                $expected++;
            }
        } while (count($batch) === 1000);
        if ((int) ($head['last_event_id'] ?? -1) !== $expected - 1 || $head['last_hash'] !== $prev) {
            return ['ok' => false, 'checked' => $expected - 1, 'problem' => 'The newest events are missing.'];
        }
        return ['ok' => true, 'checked' => $expected - 1, 'problem' => null];
    });
}

function audit_list(array $actor, array $filters, int $page, int $pageSize = 30): array
{
    require_permission($actor, 'audit.view');
    $where = ['1 = 1'];
    $params = [];
    if (isset(AUDIT_ACTIONS[$filters['action'] ?? ''])) {
        $where[] = 'e.action = ?';
        $params[] = $filters['action'];
    }
    $zone = new DateTimeZone(group_settings()['timezone']);
    $utc = new DateTimeZone('UTC');
    if ($from = valid_date($filters['from'] ?? '')) {
        $where[] = 'e.event_time >= ?';
        $params[] = (new DateTimeImmutable($from, $zone))->setTimezone($utc)->format('Y-m-d H:i:s');
    }
    if ($to = valid_date($filters['to'] ?? '')) {
        $where[] = 'e.event_time < ?';
        $params[] = (new DateTimeImmutable($to, $zone))->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
    }
    $sqlWhere = implode(' AND ', $where);
    $total = (int) scalar("SELECT COUNT(*) FROM audit_events e WHERE $sqlWhere", $params);
    $items = rows("SELECT e.id, e.event_time, e.action, e.entity_type, e.entity_id, e.details, e.request_id, a.name AS actor_name, u.name AS user_name, r.name AS role_name
        FROM audit_events e LEFT JOIN users a ON a.id = e.actor_id
        LEFT JOIN users u ON e.entity_type = 'user' AND u.public_id = e.entity_id
        LEFT JOIN roles r ON e.entity_type = 'role' AND r.code = e.entity_id
        WHERE $sqlWhere ORDER BY e.id DESC LIMIT ? OFFSET ?", [...$params, $pageSize, ($page - 1) * $pageSize]);
    return ['items' => $items, 'total' => $total, 'pages' => max(1, (int) ceil($total / $pageSize))];
}
