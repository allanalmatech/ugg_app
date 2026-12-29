<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('account', function (array $actor, array $record): void {
    if ($record['status'] !== 'approved') {
        return;
    }
    echo '<section class="card"><h2>Balance in the records</h2><p class="figure">UGX ' . e(show_money(ledger_balance((int) $record['id'], today()))) . '</p>';
    $entries = rows('SELECT e.business_date, e.journal_no, e.description, l.debit, l.credit FROM journal_lines l JOIN journal_entries e ON e.id = l.journal_entry_id WHERE l.account_id = ? ORDER BY e.business_date DESC, l.id DESC LIMIT 50', [$record['id']]);
    if ($entries) {
        echo '<div class="table-wrap"><table><thead><tr><th scope="col">Date</th><th scope="col">Entry</th><th scope="col">Description</th><th scope="col" class="number">Debit</th><th scope="col" class="number">Credit</th></tr></thead><tbody>';
        foreach ($entries as $x) {
            echo '<tr><td class="nowrap">' . e(show_date($x['business_date'])) . '</td><td>' . e($x['journal_no']) . '</td><td>' . e($x['description']) . '</td><td class="number">' . e($x['debit'] === '0.00' ? '' : show_money($x['debit'])) . '</td><td class="number">' . e($x['credit'] === '0.00' ? '' : show_money($x['credit'])) . '</td></tr>';
        }
        echo '</tbody></table></div><p class="muted">The latest 50 entries.</p>';
    }
    if (can($actor, 'finance.approve')) {
        echo '<form method="post">' . csrf_field() . '<input type="hidden" name="row_version" value="' . e($record['row_version']) . '"><button class="button button-quiet" name="action" value="' . ($record['active'] ? 'close' : 'open') . '">' . ($record['active'] ? 'Close to new records' : 'Open again') . '</button></form>';
    }
    echo '</section>';
}, function (array $actor, array $record, string $action): ?string {
    if ($action !== 'close' && $action !== 'open') {
        return null;
    }
    set_account_active($actor, $record['public_id'], $action === 'open', clean_version($_POST));
    return $action === 'open' ? 'Account open again.' : 'Account closed. Its history stays.';
});
