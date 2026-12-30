<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('account', function (array $actor, array $record): void {
    if ($record['status'] !== 'approved') {
        return;
    }
    $entries = rows('SELECT e.business_date, e.journal_no, e.description, l.debit, l.credit FROM journal_lines l JOIN journal_entries e ON e.id = l.journal_entry_id WHERE l.account_id = ? ORDER BY e.business_date DESC, l.id DESC LIMIT 50', [$record['id']]);
    $money = fn (string $amount) => $amount === '0.00' ? '' : e(show_money($amount));
    $switch = can($actor, 'finance.approve') ? '<form method="post" class="steps">' . csrf_field() . '<input type="hidden" name="row_version" value="' . e($record['row_version']) . '">' . button($record['active'] ? 'Close to new records' : 'Open again', 'quiet', '', ['name' => 'action', 'value' => $record['active'] ? 'close' : 'open']) . '</form>' : '';
    echo card('Balance in the records', '<p class="figure">UGX ' . e(show_money(ledger_balance((int) $record['id'], today()))) . '</p>' . $switch);
    if ($entries) {
        echo card('Latest entries', data_table([['Date', 'nowrap'], 'Entry', 'Description', ['Debit', 'number'], ['Credit', 'number']], array_map(fn ($x) => [e(show_date($x['business_date'])), e($x['journal_no']), e($x['description']), $money($x['debit']), $money($x['credit'])], $entries), ['plain' => true, 'caption' => 'Latest entries']) . '<p class="card-note">The latest 50 entries.</p>', '', 'card-table');
    }
}, function (array $actor, array $record, string $action): ?string {
    if ($action !== 'close' && $action !== 'open') {
        return null;
    }
    set_account_active($actor, $record['public_id'], $action === 'open', clean_version($_POST));
    return $action === 'open' ? 'Account open again.' : 'Account closed. Its history stays.';
});
