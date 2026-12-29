<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('reconciliation', function (array $actor, array $record, array $actions): void {
    $s = reconciliation_state($record);
    $edit = $actions['edit'];
    echo '<div class="cards">';
    foreach (['Statement closing balance' => $s['statement']['closing_value'], 'Balance in the records' => $s['ledger_balance'], 'In the records, not on the statement' => $s['in_transit'], 'On the statement, not in the records' => $s['not_in_ledger'], 'Difference left' => $s['difference']] as $label => $amount) {
        echo '<section class="card"><h2>' . e($label) . '</h2><p class="figure">' . e(show_money($amount)) . '</p></section>';
    }
    echo '</div>';
    if ($edit) {
        echo '<section class="card"><form method="post" class="inline">' . csrf_field() . '<button class="button button-quiet" name="action" value="auto">Match the obvious pairs</button></form> <span class="muted">Same amount, dates within 5 days, and only one possible match.</span></section>';
    }
    echo '<form method="post">' . csrf_field() . '<div class="side-by-side"><section class="card"><h2>Statement lines</h2><div class="table-wrap"><table><thead><tr>' . ($edit ? '<th scope="col">Pick</th>' : '') . '<th scope="col">Date</th><th scope="col">Description</th><th scope="col" class="number">Amount</th><th scope="col" class="number">Unmatched</th></tr></thead><tbody>';
    foreach ($s['statement_lines'] as $l) {
        echo '<tr>' . ($edit ? '<td><input type="radio" name="statement_line" value="' . e($l['id']) . '" aria-label="' . e($l['description']) . '"></td>' : '') . '<td class="nowrap">' . e(show_date($l['line_date'])) . '</td><td>' . e($l['description']) . ($l['explanation'] !== null ? '<br><span class="muted">Explained: ' . e($l['explanation']) . '</span>' : '') . '</td><td class="number">' . e(show_money($l['amount'])) . '</td><td class="number">' . e(show_money($l['open'])) . '</td></tr>';
    }
    echo '</tbody></table></div></section><section class="card"><h2>Entries in the records</h2><div class="table-wrap"><table><thead><tr>' . ($edit ? '<th scope="col">Pick</th>' : '') . '<th scope="col">Date</th><th scope="col">Entry</th><th scope="col" class="number">Amount</th><th scope="col" class="number">Unmatched</th></tr></thead><tbody>';
    foreach ($s['ledger_lines'] as $l) {
        echo '<tr>' . ($edit ? '<td><input type="radio" name="ledger_line" value="' . e($l['id']) . '" aria-label="' . e($l['description']) . '"></td>' : '') . '<td class="nowrap">' . e(show_date($l['business_date'])) . '</td><td>' . e("{$l['journal_no']} {$l['description']}") . '</td><td class="number">' . e(show_money($l['amount'])) . '</td><td class="number">' . e(show_money($l['open'])) . '</td></tr>';
    }
    echo '</tbody></table></div></section></div>';
    if ($edit) {
        echo '<section class="card filters"><button class="button" name="action" value="match">Match the two picked lines</button><div class="field"><label for="explanation">or explain the picked statement line</label><input id="explanation" name="explanation" maxlength="500"></div><button class="button button-quiet" name="action" value="explain">Save explanation</button></section>';
    }
    echo '</form>';
    if ($s['matches']) {
        echo '<section class="card"><h2>Matched</h2><ul class="activity">';
        foreach ($s['matches'] as $m) {
            echo '<li><span>' . e(show_date($m['line_date']) . ' ' . $m['description'] . ' = ' . $m['journal_no'] . ', ' . show_money($m['matched_amount'])) . '</span>' . ($edit ? '<form method="post">' . csrf_field() . '<input type="hidden" name="match_id" value="' . e($m['id']) . '"><button class="button button-quiet" name="action" value="unmatch">Undo</button></form>' : '') . '</li>';
        }
        echo '</ul></section>';
    }
}, function (array $actor, array $record, string $action): ?string {
    if (!in_array($action, ['match', 'auto', 'unmatch', 'explain'], true)) {
        return null;
    }
    $done = change_reconciliation($actor, $record['public_id'], $action, $_POST);
    return $action === 'auto' ? "$done pair(s) matched." : 'Saved.';
});
