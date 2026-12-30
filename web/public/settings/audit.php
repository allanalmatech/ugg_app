<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('audit.view');
$filters = ['action' => query_text('action'), 'from' => query_text('from'), 'to' => query_text('to')];
$page = page_number();
$check = $_SERVER['REQUEST_METHOD'] === 'POST' ? audit_verify() : null;
$result = audit_list($actor, $filters, $page);

/** Turns stored details into short readable lines. */
function detail_lines(array $details, string $prefix = ''): array
{
    $lines = [];
    foreach ($details as $key => $value) {
        $label = $prefix . (is_int($key) ? '' : str_replace('_', ' ', $key));
        if (is_array($value) && array_key_exists('from', $value) && array_key_exists('to', $value)) {
            $lines[] = "$label: " . 'from ' . detail_value($value['from']) . ' to ' . detail_value($value['to']);
        } elseif (is_array($value) && $key === 'changes') {
            array_push($lines, ...detail_lines($value));
        } else {
            $lines[] = "$label: " . detail_value($value);
        }
    }
    return $lines;
}

function detail_value(mixed $value): string
{
    if (is_array($value)) {
        $parts = array_map(fn ($k, $v) => is_int($k) ? $v : str_replace('_', ' ', $k) . ($v ? ' until ' . local_time($v, 'j M Y', -1) : ''), array_keys($value), $value);
        return $parts ? implode(', ', $parts) : 'none';
    }
    return $value === '' || $value === null ? 'empty' : (string) $value;
}

/** What happened, with a link to the record it happened to. Returns HTML. */
function event_html(array $event): string
{
    $type = $event['entity_type'];
    $about = $event['user_name'] ?? $event['role_name'];
    $html = e(AUDIT_ACTIONS[$event['action']] ?? $event['action']) . ($about !== null && $about !== $event['actor_name'] ? ': ' . e($about) : '');
    if (isset(RECORD_PAGES[$type]) || $type === 'document') {
        return $html . ': <a href="' . e(record_url($type, $event['entity_id'])) . '">' . e($type === 'document' ? 'document' : lcfirst(record_type($type)['label'])) . '</a>';
    }
    return $html . (in_array($type, ['report', 'journal', 'backup'], true) ? ': ' . e(str_replace('_', ' ', $event['entity_id'])) : '');
}

page_start($actor, 'Audit history', 'settings', 'audit', ['intro' => 'Every change and decision, in order. Nothing here can be edited.',
    'actions' => '<form method="post">' . csrf_field() . button('Check for tampering', 'quiet', 'shield-check') . '</form>']);
if ($check) {
    echo notice($check['ok'] ? 'success' : 'error', '<p>' . ($check['ok'] ? 'All ' . e($check['checked']) . ' events are intact.' : e($check['problem']) . ' Stop entering records and tell the system administrator and Chairman.') . '</p>');
}
$filtered = implode('', $filters) !== '';
echo filter_bar(select_field('action', 'Event', ['' => 'All'] + AUDIT_ACTIONS, $filters['action']) . filter_field('from', 'From', $filters['from']) . filter_field('to', 'To', $filters['to']), $filtered, '/settings/audit.php');
$rows = array_map(fn ($event) => [e(local_time($event['event_time'])), e($event['actor_name'] ?? 'System'), event_html($event), '<span class="small">' . implode('<br>', array_map('e', detail_lines(json_decode($event['details'], true)))) . '</span>'], $result['items']);
echo card('', ($rows ? data_table([['Time', 'nowrap'], 'Who', 'Event', 'Details'], $rows, ['caption' => 'Audit history']) : empty_state('No events match', 'Change the filters or clear them.', '', 'history')) . pagination($page, $result['pages'], $filters), '', 'card-table');
page_end($actor, 'settings');
