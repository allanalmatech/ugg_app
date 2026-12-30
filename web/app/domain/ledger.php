<?php
declare(strict_types=1);

const REVERSIBLE_POSTINGS = ['receipt', 'expense', 'transfer', 'manual_journal'];

/** The approved account set up for a purpose, or a problem message. */
function purpose_account(string $purpose, array &$problems): ?int
{
    $id = scalar("SELECT id FROM accounts WHERE purpose = ? AND status = 'approved' AND active = 1", [$purpose]);
    if ($id === false) {
        $problems['account'] = 'No approved account is set for "' . ACCOUNT_PURPOSES[$purpose] . '". Add one under Accounts first.';
        return null;
    }
    return (int) $id;
}

/** Why nothing may be posted to an asset account on a day, or null. */
function posting_block(int $accountId, string $day, bool $opening): ?string
{
    $account = row('SELECT name, class FROM accounts WHERE id = ?', [$accountId]);
    if ($account['class'] !== 'asset') {
        return null;
    }
    $reconciled = scalar("SELECT MAX(s.statement_to) FROM reconciliations r JOIN statements s ON s.id = r.statement_id WHERE r.status = 'approved' AND s.account_id = ?", [$accountId]);
    if ($reconciled !== null && $day <= $reconciled) {
        return "{$account['name']} is reconciled to " . show_date($reconciled) . '. Use a later date, or reverse that reconciliation first.';
    }
    // An opening balance already contains everything before it, so nothing may be counted twice.
    $live = 'NOT EXISTS (SELECT 1 FROM journal_entries x WHERE x.reversal_of = e.id) AND e.reversal_of IS NULL';
    $openedOn = scalar("SELECT MAX(e.business_date) FROM journal_entries e JOIN journal_lines l ON l.journal_entry_id = e.id WHERE l.account_id = ? AND e.entry_type = 'opening' AND $live", [$accountId]);
    if ($openedOn !== null && ($opening || $day <= $openedOn)) {
        return $opening ? "{$account['name']} already has an opening balance." : "{$account['name']} has an opening balance dated " . show_date($openedOn) . ', which already includes earlier items.';
    }
    if ($opening && scalar("SELECT 1 FROM journal_entries e JOIN journal_lines l ON l.journal_entry_id = e.id WHERE l.account_id = ? AND e.business_date <= ? AND $live LIMIT 1", [$accountId, $day])) {
        return "{$account['name']} already has entries up to this date. An opening balance would count them twice.";
    }
    return null;
}

/**
 * Posts one balanced entry. $lines: [account id, debit, credit, member id or null, description].
 * The unique source keys mean the same record can never be posted twice.
 */
function post_journal(string $day, string $entryType, string $sourceType, int $sourceId, string $description, array $lines, array $actor, array &$problems, ?int $reversalOf = null): ?int
{
    $debits = sum_money(array_column($lines, 1));
    if (count($lines) < 2 || $debits !== sum_money(array_column($lines, 2)) || money_to_cents($debits) <= 0) {
        $problems['lines'] = 'The two sides of the entry are not equal.';
        return null;
    }
    foreach ($lines as [$account]) {
        if ($block = posting_block($account, $day, $entryType === 'opening')) {
            $problems['date'] = $block;
            return null;
        }
    }
    $number = 1 + (int) scalar('SELECT COALESCE(MAX(id), 0) FROM journal_entries');
    q('INSERT INTO journal_entries (id, journal_no, business_date, entry_type, source_type, source_id, description, total, posted_at, posted_by, reversal_of) VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?, ?)',
        [$number, sprintf('JE-%05d', $number), $day, $entryType, $sourceType, $sourceId, mb_substr($description, 0, 300), $debits, $actor['id'], $reversalOf]);
    foreach ($lines as [$account, $debit, $credit, $member, $text]) {
        q('INSERT INTO journal_lines (journal_entry_id, account_id, debit, credit, member_id, description) VALUES (?, ?, ?, ?, ?, ?)', [$number, $account, $debit, $credit, $member, $text]);
    }
    audit('journal.posted', 'journal', sprintf('JE-%05d', $number), ['date' => $day, 'kind' => $entryType, 'total' => $debits], (int) $actor['id']);
    return $number;
}

/** Posts the mirror image of a record's entry. */
function reverse_postings(string $sourceType, int $sourceId, string $day, array $actor, array &$problems): void
{
    $entry = row('SELECT * FROM journal_entries WHERE source_type = ? AND source_id = ? AND reversal_of IS NULL', [$sourceType, $sourceId]);
    if (!$entry) {
        return;
    }
    if ($day < $entry['business_date']) {
        $problems['reversal_date'] = 'The reversal cannot be dated before the original entry of ' . show_date($entry['business_date']) . '.';
        return;
    }
    $lines = array_map(fn ($l) => [$l['account_id'], $l['credit'], $l['debit'], $l['member_id'], 'Reversal'], rows('SELECT * FROM journal_lines WHERE journal_entry_id = ? ORDER BY id', [$entry['id']]));
    post_journal($day, 'reversal', $sourceType, $sourceId, "Reversal of {$entry['journal_no']}", $lines, $actor, $problems, (int) $entry['id']);
}

/** Balance on a day in the account's natural direction. */
function ledger_balance(int $accountId, string $day): string
{
    return (string) scalar("SELECT COALESCE(SUM(IF(a.class IN ('asset', 'expense'), l.debit - l.credit, l.credit - l.debit)), 0.00) FROM accounts a
        LEFT JOIN (journal_lines l JOIN journal_entries e ON e.id = l.journal_entry_id AND e.business_date <= ?) ON l.account_id = a.id WHERE a.id = ?", [$day, $accountId]);
}

/** Checks the whole journal. Returns a list of problems, empty when sound. */
function ledger_verify(): array
{
    $problems = [];
    foreach (rows('SELECT e.journal_no FROM journal_entries e LEFT JOIN journal_lines l ON l.journal_entry_id = e.id GROUP BY e.id, e.journal_no, e.total HAVING COALESCE(SUM(l.debit), 0) <> e.total OR COALESCE(SUM(l.credit), 0) <> e.total') as $e) {
        $problems[] = "Entry {$e['journal_no']} does not balance.";
    }
    foreach (['receipt' => 'receipts', 'expense' => 'expenses', 'transfer' => 'transfers', 'manual_journal' => 'manual_journals'] as $source => $table) {
        $count = (int) scalar("SELECT COUNT(*) FROM $table t WHERE t.status = 'approved' AND NOT EXISTS (SELECT 1 FROM journal_entries e WHERE e.source_type = '$source' AND e.source_id = t.id AND e.reversal_of IS NULL)");
        if ($count) {
            $problems[] = "$count approved records in $table have no journal entry.";
        }
    }
    foreach (['obligations' => 'SELECT COUNT(*) FROM obligation_balances WHERE open_amount < 0', 'receipts' => "SELECT COUNT(*) FROM receipts r WHERE r.status = 'approved' AND r.amount < (SELECT COALESCE(SUM(a.amount), 0) FROM receipt_allocations a WHERE a.receipt_id = r.id AND a.status = 'approved')"] as $what => $sql) {
        if ($count = (int) scalar($sql)) {
            $problems[] = "$count $what have more applied to them than their amount.";
        }
    }
    return $problems;
}
