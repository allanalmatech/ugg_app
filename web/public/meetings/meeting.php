<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('meeting', function (array $actor, array $record): void {
    if (!can($actor, 'governance.view')) {
        return;
    }
    $id = e($record['public_id']);
    if ($record['state'] === 'held') {
        echo '<section class="card"><h2>Is everything recorded?</h2><ul class="plain-list checklist">';
        foreach (meeting_checklist($record) as $c) {
            echo '<li>' . badge($c['done'] ? 'Done' : 'Open', $c['done'] ? 'good' : 'warn') . ' <strong>' . e($c['label']) . '</strong> <span class="muted">' . e($c['detail']) . '</span></li>';
        }
        echo '</ul></section>';
    }
    $links = [];
    if (can($actor, 'governance.prepare')) {
        $links += ["/meetings/minutes.php?meeting=$id" => 'Write minutes', "/meetings/resolution.php?meeting=$id" => 'Add a resolution', "/meetings/action.php?meeting=$id" => 'Add an action'];
    }
    if (can($actor, 'finance.prepare')) {
        $links += ["/cash-rounds/round.php?meeting=$id" => 'Record the cash round', "/treasury/assessment.php?from_meeting=$id" => 'Prepare treasury obligations', "/treasury/expense.php?meeting=$id" => 'Add an expense'];
    }
    echo '<section class="card"><h2>Records of this meeting</h2><ul class="plain-list">';
    foreach (['minutes', 'resolution', 'action', 'cash_round', 'assessment', 'receipt', 'expense'] as $type) {
        if (can_open_type($actor, $type)) {
            foreach (list_records($actor, $type, ['meeting_id' => $record['public_id']], 1, 50)['items'] as $r) {
                echo '<li><a href="' . e(record_url($type, $r['public_id'])) . '">' . e(record_type($type)['label'] . ': ' . record_title($type, $r)) . '</a> ' . (isset($r['status']) ? status_badge($r['status']) : '') . '</li>';
            }
        }
    }
    echo '</ul><p>' . implode(' ', array_map(fn ($url, $label) => "<a class=\"button button-quiet\" href=\"$url\">$label</a>", array_keys($links), $links)) . '</p></section>';
});
