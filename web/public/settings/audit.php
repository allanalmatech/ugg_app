<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('audit.view');
$filters = ['action' => query_text('action'), 'from' => query_text('from'), 'to' => query_text('to')];
$page = page_number();
$check = $_SERVER['REQUEST_METHOD'] === 'POST' ? audit_verify() : null;
$result = audit_list($actor, $filters, $page);
page_start($actor, 'Audit history', 'settings', 'audit');

/** Turns stored details into short readable lines. */
function detail_lines(array $details, string $prefix = ''): array
{
    $lines = [];
    foreach ($details as $key => $value) {
        $label = $prefix . (is_int($key) ? '' : str_replace('_', ' ', $key));
        if (is_array($value) && array_key_exists('from', $value) && array_key_exists('to', $value)) {
            $lines[] = "$label: " . detail_value($value['from']) . ' → ' . detail_value($value['to']);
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
?>
<?php if ($check): ?>
<div class="notice notice-<?= $check['ok'] ? 'success' : 'error' ?>" role="status"><?= $check['ok'] ? 'All ' . $check['checked'] . ' events are intact.' : e($check['problem']) . ' Stop entering records and tell the system administrator and Chairman.' ?></div>
<?php endif ?>
<div class="toolbar">
  <form method="get" class="filters">
    <div class="field"><label for="action">Event</label><select id="action" name="action"><option value="">All</option>
      <?php foreach (AUDIT_ACTIONS as $value => $label): ?><option value="<?= e($value) ?>"<?= $value === $filters['action'] ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select></div>
    <div class="field"><label for="from">From</label><input id="from" type="date" name="from" value="<?= e($filters['from']) ?>"></div>
    <div class="field"><label for="to">To</label><input id="to" type="date" name="to" value="<?= e($filters['to']) ?>"></div>
    <button class="button button-quiet">Filter</button>
  </form>
  <form method="post"><?= csrf_field() ?><button class="button button-quiet">Check for tampering</button></form>
</div>
<section class="card">
  <?php if (!$result['items']): ?><p>No events match.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th scope="col">Time</th><th scope="col">Who</th><th scope="col">Event</th><th scope="col">Details</th></tr></thead>
    <tbody><?php foreach ($result['items'] as $event): ?>
      <tr><td class="nowrap"><?= e(local_time($event['event_time'])) ?></td><td><?= e($event['actor_name'] ?? 'System') ?></td>
        <td><?= e(AUDIT_ACTIONS[$event['action']] ?? $event['action']) ?><?php $about = $event['user_name'] ?? $event['role_name']; ?><?= $about !== null && $about !== $event['actor_name'] ? ': ' . e($about) : '' ?><?php if (isset(RECORD_PAGES[$event['entity_type']]) || $event['entity_type'] === 'document'): ?>: <a href="<?= e(record_url($event['entity_type'], $event['entity_id'])) ?>"><?= e($event['entity_type'] === 'document' ? 'document' : lcfirst(record_type($event['entity_type'])['label'])) ?></a><?php elseif (in_array($event['entity_type'], ['report', 'journal', 'backup'], true)): ?>: <?= e(str_replace('_', ' ', $event['entity_id'])) ?><?php endif ?></td>
        <td class="small"><?= implode('<br>', array_map('e', detail_lines(json_decode($event['details'], true)))) ?></td></tr>
    <?php endforeach ?></tbody></table></div>
  <?php endif ?>
  <?= pagination($page, $result['pages'], $filters) ?>
</section>
<?php page_end($actor, 'settings');
