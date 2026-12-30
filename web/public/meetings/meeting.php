<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('meeting', function (array $actor, array $record): void {
    if (!can($actor, 'governance.view')) {
        return;
    }
    $id = rawurlencode($record['public_id']);
    if ($record['state'] === 'held') {
        echo card('Is everything recorded?', checklist(meeting_checklist($record)));
    }
    $links = [];
    if (can($actor, 'governance.prepare')) {
        $links += ["/meetings/minutes.php?meeting=$id" => 'Write minutes', "/meetings/resolution.php?meeting=$id" => 'Add a resolution', "/meetings/action.php?meeting=$id" => 'Add an action'];
    }
    if (can($actor, 'finance.prepare')) {
        $links += ["/cash-rounds/round.php?meeting=$id" => 'Record the cash round', "/treasury/assessment.php?from_meeting=$id" => 'Prepare treasury obligations', "/treasury/expense.php?meeting=$id" => 'Add an expense'];
    }
    $rows = [];
    foreach (['minutes', 'resolution', 'action', 'cash_round', 'assessment', 'receipt', 'expense'] as $type) {
        if (can_open_type($actor, $type)) {
            foreach (list_records($actor, $type, ['meeting_id' => $record['public_id']], 1, 50)['items'] as $r) {
                $rows[] = [e(record_type($type)['label']) . ': <a href="' . e(record_url($type, $r['public_id'])) . '">' . e(record_title($type, $r)) . '</a>', isset($r['status']) ? status_badge($r['status']) : ''];
            }
        }
    }
    echo card('Records of this meeting', ($rows ? row_list($rows) : '<p class="muted">None yet.</p>')
        . ($links ? '<div class="steps">' . implode('', array_map(fn ($url, $label) => link_button($label, $url, 'quiet', 'plus'), array_keys($links), $links)) . '</div>' : ''));
});
