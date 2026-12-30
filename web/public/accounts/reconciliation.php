<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('reconciliation', function (array $actor, array $record, array $actions): void {
    $s = reconciliation_state($record);
    $edit = $actions['edit'];
    echo '<div class="stats">';
    foreach (['Statement closing balance' => $s['statement']['closing_value'], 'Balance in the records' => $s['ledger_balance'], 'In the records, not on the statement' => $s['in_transit'], 'On the statement, not in the records' => $s['not_in_ledger'], 'Difference left' => $s['difference']] as $label => $amount) {
        echo stat_card($label, show_money($amount));
    }
    echo '</div>';
    if ($edit) {
        echo card('Match by computer', '<p class="muted">Same amount, dates within 5 days, and only one possible match.</p><form method="post" class="steps">' . csrf_field() . button('Match the obvious pairs', 'quiet', 'list-checks', ['name' => 'action', 'value' => 'auto']) . '</form>');
    }
    $pick = fn (string $name, array $l) => $edit ? ['<input type="radio" name="' . $name . '" value="' . e($l['id']) . '" aria-label="' . e($l['description'] . ', ' . show_money($l['amount'])) . '">'] : [];
    $columns = fn (string $second) => [...($edit ? ['Pick'] : []), ['Date', 'nowrap'], $second, ['Amount', 'number'], ['Unmatched', 'number']];
    echo '<form method="post">' . csrf_field() . '<div class="columns">'
        . card('Statement lines', data_table($columns('Description'), array_map(fn ($l) => [...$pick('statement_line', $l), e(show_date($l['line_date'])), e($l['description']) . ($l['explanation'] !== null ? '<br><span class="muted">Explained: ' . e($l['explanation']) . '</span>' : ''), e(show_money($l['amount'])), e(show_money($l['open']))], $s['statement_lines']), ['plain' => true, 'caption' => 'Statement lines']), '', 'card-table')
        . card('Entries in the records', data_table($columns('Entry'), array_map(fn ($l) => [...$pick('ledger_line', $l), e(show_date($l['business_date'])), e("{$l['journal_no']} {$l['description']}"), e(show_money($l['amount'])), e(show_money($l['open']))], $s['ledger_lines']), ['plain' => true, 'caption' => 'Entries in the records']), '', 'card-table')
        . '</div>';
    if ($edit) {
        echo card('With the lines you picked', '<div class="inline-form">' . button('Match the two picked lines', '', 'link', ['name' => 'action', 'value' => 'match'])
            . '<div class="field"><label for="explanation">or explain the picked statement line</label><input id="explanation" name="explanation" maxlength="500"></div>' . button('Save explanation', 'quiet', '', ['name' => 'action', 'value' => 'explain']) . '</div>');
    }
    echo '</form>';
    if ($s['matches']) {
        echo card('Matched', row_list(array_map(fn ($m) => [e(show_date($m['line_date']) . ' ' . $m['description'] . ' = ' . $m['journal_no'] . ', ' . show_money($m['matched_amount'])),
            $edit ? '<form method="post">' . csrf_field() . '<input type="hidden" name="match_id" value="' . e($m['id']) . '">' . button('Undo', 'quiet', 'undo-2', ['name' => 'action', 'value' => 'unmatch']) . '</form>' : ''], $s['matches'])));
    }
}, function (array $actor, array $record, string $action): ?string {
    if (!in_array($action, ['match', 'auto', 'unmatch', 'explain'], true)) {
        return null;
    }
    $done = change_reconciliation($actor, $record['public_id'], $action, $_POST);
    return $action === 'auto' ? "$done pair(s) matched." : 'Saved.';
});
