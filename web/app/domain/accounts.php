<?php
declare(strict_types=1);

const ACCOUNT_PURPOSES = ['member_receipts' => 'Money received from members', 'other_income' => 'Interest and other income', 'expenses' => 'Approved spending', 'opening' => 'Opening balances'];

/** A starting point only. Everything is created as a draft for the executive to accept or change. */
function add_suggested_accounts(array $actor): int
{
    require_permission($actor, 'finance.prepare');
    $added = 0;
    foreach ([
        ['1000', 'Cash on hand', 'asset', 'cash', null, 0], ['1100', 'Centenary Bank', 'asset', 'bank', null, 1], ['1200', 'UAP Old Mutual Balanced Fund', 'asset', 'unit_trust', null, 0],
        ['3000', 'Opening balances', 'fund', 'control', 'opening', 0], ['3100', 'Member savings and payments received', 'fund', 'control', 'member_receipts', 0],
        ['4000', 'Interest and other income', 'income', 'control', 'other_income', 0], ['5000', 'Meeting and running expenses', 'expense', 'control', 'expenses', 0],
    ] as [$code, $name, $class, $type, $purpose, $reconcile]) {
        if (!scalar('SELECT 1 FROM accounts WHERE code = ? OR (purpose IS NOT NULL AND purpose = ?)', [$code, $purpose])) {
            save_record($actor, 'account', null, ['code' => $code, 'name' => $name, 'class' => $class, 'account_type' => $type, 'purpose' => $purpose ?? '', 'reconciliation_required' => (string) $reconcile, 'notes' => 'Suggested by the system. Confirm with the executive.']);
            $added++;
        }
    }
    return $added;
}

/** Closes an approved account to new records, or opens it again. */
function set_account_active(array $actor, string $publicId, bool $active, int $version): void
{
    require_permission($actor, 'finance.approve');
    transaction(function () use ($actor, $publicId, $active, $version) {
        lock_ledger();
        $account = load_record($actor, 'account', $publicId, true);
        if ((int) $account['row_version'] !== $version) {
            throw new ConflictError();
        }
        q('UPDATE accounts SET active = ?, row_version = row_version + 1 WHERE id = ?', [$active, $account['id']]);
        audit('account.' . ($active ? 'opened' : 'closed'), 'account', $publicId, [], (int) $actor['id']);
    });
}

function statement_fingerprint(array $line, int $occurrence): string
{
    return hash('sha256', json_encode([$line['line_date'], $line['line_reference'], mb_strtolower($line['description']), $line['money_out'], $line['money_in'], $occurrence], JSON_UNESCAPED_UNICODE));
}

/** Reads "date, description, reference, money out, money in" rows. The first row holds the column names. */
function statement_csv_lines(string $csv): array
{
    $rows = read_csv($csv);
    $wanted = ['date' => 'line_date', 'description' => 'description', 'reference' => 'line_reference', 'money out' => 'money_out', 'money in' => 'money_in'];
    $lines = [];
    foreach ($rows as $r) {
        if (!isset($r['date'], $r['description'], $r['money out'], $r['money in'])) {
            throw new ValidationError(['csv' => 'The first row must be: Date, Description, Reference, Money out, Money in.']);
        }
        $line = [];
        foreach ($wanted as $column => $field) {
            $line[$field] = $r[$column] ?? '';
        }
        $line['line_date'] = flexible_date($line['line_date']);
        $lines[] = $line;
    }
    return $lines;
}

/** Accepts 2026-12-27, 27/12/2026 and 27 Dec 2026. Day comes before month. */
function flexible_date(string $text): string
{
    $text = trim($text);
    foreach (['Y-m-d', 'j/n/Y', 'j-n-Y', 'j M Y', 'j F Y'] as $format) {
        $day = DateTimeImmutable::createFromFormat("!$format", $text);
        $issues = DateTimeImmutable::getLastErrors();
        if ($day && (!$issues || $issues['warning_count'] + $issues['error_count'] === 0)) {
            return $day->format('Y-m-d');
        }
    }
    return $text;
}

/** @return list<array<string,string>> rows keyed by lower-case column name */
function read_csv(string $csv): array
{
    if (strlen($csv) > 2_000_000 || !mb_check_encoding($csv, 'UTF-8')) {
        throw new ValidationError(['csv' => 'Use a CSV file saved as UTF-8, at most 2 MB.']);
    }
    $handle = fopen('php://temp', 'r+');
    fwrite($handle, preg_replace('/^\xEF\xBB\xBF/', '', $csv));
    rewind($handle);
    $header = null;
    $rows = [];
    while (($cells = fgetcsv($handle, null, ',', '"', '')) !== false) {
        if ($cells === [null]) {
            continue;
        }
        if ($header === null) {
            $header = array_map(fn ($c) => mb_strtolower(trim((string) $c)), $cells);
            continue;
        }
        if (count(array_filter($cells, fn ($c) => trim((string) $c) !== '')) === 0) {
            continue;
        }
        $rows[] = array_combine($header, array_slice(array_pad(array_map(fn ($c) => trim((string) $c), $cells), count($header), ''), 0, count($header)));
        if (count($rows) > 500) {
            throw new ValidationError(['csv' => 'Use at most 500 rows in one file.']);
        }
    }
    if (!$rows) {
        throw new ValidationError(['csv' => 'The file has no rows.']);
    }
    return $rows;
}

function submit_statement(array $r, array &$problems): void
{
    need_evidence($r, $problems);
    $lines = $r['lines']['lines'];
    $in = money_to_cents(sum_money(array_column($lines, 'money_in')));
    $out = money_to_cents(sum_money(array_column($lines, 'money_out')));
    if (money_to_cents($r['opening_value']) + $in - $out !== money_to_cents($r['closing_value'])) {
        $problems['closing_value'] = 'Opening value plus money in less money out gives ' . show_money(cents_to_money(money_to_cents($r['opening_value']) + $in - $out)) . ', not the closing value.';
    }
    foreach ($lines as $line) {
        if ($line['line_date'] < $r['statement_from'] || $line['line_date'] > $r['statement_to']) {
            $problems['lines.lines'] = 'A line is dated outside the statement period.';
        }
    }
    if (scalar("SELECT 1 FROM statements WHERE account_id = ? AND id <> ? AND status IN ('submitted', 'approved') AND statement_from <= ? AND statement_to >= ? LIMIT 1", [$r['account_id'], $r['id'], $r['statement_to'], $r['statement_from']])) {
        $problems['statement_from'] = 'Another statement for this account already covers part of this period.';
    }
}

// ---------------------------------------------------------------- reconciliation

/**
 * Compares a statement with the journal up to the statement's end.
 * Difference = statement closing - (journal balance - unmatched journal items + unmatched statement items).
 */
function reconciliation_state(array $r): array
{
    $statement = row('SELECT s.*, a.name AS account_name FROM statements s JOIN accounts a ON a.id = s.account_id WHERE s.id = ?', [$r['statement_id']]);
    $statementLines = rows('SELECT l.*, l.money_in - l.money_out AS amount, COALESCE((SELECT SUM(m.matched_amount) FROM reconciliation_matches m WHERE m.statement_line_id = l.id AND m.reconciliation_id = ?), 0.00) AS matched,
        (SELECT e.explanation FROM reconciliation_explanations e WHERE e.statement_line_id = l.id AND e.reconciliation_id = ?) AS explanation FROM statement_lines l WHERE l.statement_id = ? ORDER BY l.line_date, l.id', [$r['id'], $r['id'], $statement['id']]);
    // Items fully matched by an earlier approved reconciliation are settled and left out.
    $ledgerLines = rows("SELECT l.id, l.debit - l.credit AS amount, e.business_date, e.journal_no, e.description, e.entry_type,
        COALESCE((SELECT SUM(m.matched_amount) FROM reconciliation_matches m WHERE m.journal_line_id = l.id AND m.reconciliation_id = ?), 0.00) AS matched,
        COALESCE((SELECT SUM(m.matched_amount) FROM reconciliation_matches m JOIN reconciliations x ON x.id = m.reconciliation_id WHERE m.journal_line_id = l.id AND x.status = 'approved' AND x.id <> ?), 0.00) AS settled
        FROM journal_lines l JOIN journal_entries e ON e.id = l.journal_entry_id WHERE l.account_id = ? AND e.business_date <= ? ORDER BY e.business_date, l.id", [$r['id'], $r['id'], $statement['account_id'], $statement['statement_to']]);
    $previous = scalar("SELECT 1 FROM reconciliations x JOIN statements s ON s.id = x.statement_id WHERE x.status = 'approved' AND x.id <> ? AND s.account_id = ? AND s.statement_to < ? LIMIT 1", [$r['id'], $statement['account_id'], $statement['statement_from']]);
    $openLedger = 0;
    $openStatement = 0;
    $unexplained = 0;
    foreach ($ledgerLines as $k => &$l) {
        $amount = money_to_cents($l['amount']);
        $left = abs($amount) - money_to_cents($l['matched']) - money_to_cents($l['settled']);
        $l['open'] = cents_to_money($left);
        // The opening balance is the starting point of the first statement, not an item on it.
        if ($l['entry_type'] === 'opening') {
            $l['open'] = '0.00';
            $left = 0;
        }
        $openLedger += $amount < 0 ? -$left : $left;
        if ($left === 0 && money_to_cents($l['matched']) === 0) {
            unset($ledgerLines[$k]);
        }
    }
    unset($l);
    foreach ($statementLines as &$s) {
        $amount = money_to_cents($s['amount']);
        $left = abs($amount) - money_to_cents($s['matched']);
        $s['open'] = cents_to_money($left);
        $openStatement += $amount < 0 ? -$left : $left;
        $unexplained += $left > 0 && $s['explanation'] === null ? 1 : 0;
    }
    unset($s);
    $balance = ledger_balance((int) $statement['account_id'], $statement['statement_to']);
    $expected = money_to_cents($balance) - $openLedger + $openStatement;
    return ['statement' => $statement, 'statement_lines' => $statementLines, 'ledger_lines' => array_values($ledgerLines), 'ledger_balance' => $balance, 'in_transit' => cents_to_money($openLedger), 'not_in_ledger' => cents_to_money($openStatement),
        'difference' => cents_to_money(money_to_cents($statement['closing_value']) - $expected), 'unexplained' => $unexplained, 'first' => !$previous,
        'matches' => rows('SELECT m.id, m.matched_amount, s.line_date, s.description, e.journal_no, e.business_date FROM reconciliation_matches m JOIN statement_lines s ON s.id = m.statement_line_id JOIN journal_lines l ON l.id = m.journal_line_id JOIN journal_entries e ON e.id = l.journal_entry_id WHERE m.reconciliation_id = ? ORDER BY m.id', [$r['id']])];
}

/** One change to a draft reconciliation: match, unmatch, explain or auto. */
function change_reconciliation(array $actor, string $publicId, string $change, array $input): int
{
    require_permission($actor, 'finance.prepare');
    return transaction(function () use ($actor, $publicId, $change, $input) {
        lock_ledger();
        $r = load_record($actor, 'reconciliation', $publicId, true);
        if (!record_actions($actor, 'reconciliation', $r)['edit']) {
            throw new AppError(409, 'CONFLICT', 'This reconciliation can no longer be changed.');
        }
        $state = reconciliation_state($r);
        $statementLines = array_column($state['statement_lines'], null, 'id');
        $ledgerLines = array_column($state['ledger_lines'], null, 'id');
        $done = 0;
        $match = function (array $s, array $l, int $cents) use ($r) {
            q('INSERT INTO reconciliation_matches (reconciliation_id, statement_line_id, journal_line_id, matched_amount) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE matched_amount = matched_amount + VALUES(matched_amount)', [$r['id'], $s['id'], $l['id'], cents_to_money($cents)]);
        };
        if ($change === 'match') {
            $s = $statementLines[(int) ($input['statement_line'] ?? 0)] ?? null;
            $l = $ledgerLines[(int) ($input['ledger_line'] ?? 0)] ?? null;
            if (!$s || !$l) {
                throw new ValidationError(['match' => 'Choose one line from each side.'], 'Choose one line from each side.');
            }
            if ((money_to_cents($s['amount']) < 0) !== (money_to_cents($l['amount']) < 0)) {
                throw new ValidationError(['match' => 'One line is money in and the other is money out.'], 'One line is money in and the other is money out.');
            }
            // The smaller remainder is matched, so one deposit can cover several receipts.
            $cents = min(money_to_cents($s['open']), money_to_cents($l['open']));
            if ($cents <= 0) {
                throw new ValidationError(['match' => 'One of these lines is already fully matched.'], 'One of these lines is already fully matched.');
            }
            $match($s, $l, $cents);
            $done = 1;
        } elseif ($change === 'auto') {
            // Only pairs that are the single candidate for each other: same amount, within 5 days.
            $pairs = [];
            foreach ($statementLines as $s) {
                foreach ($ledgerLines as $l) {
                    if (money_to_cents($s['open']) > 0 && $s['matched'] === '0.00' && $l['matched'] === '0.00' && $l['settled'] === '0.00' && $l['open'] !== '0.00' && money_to_cents($s['amount']) === money_to_cents($l['amount'])
                        && abs(strtotime($s['line_date']) - strtotime($l['business_date'])) <= 5 * 86400) {
                        $pairs[] = [$s['id'], $l['id']];
                    }
                }
            }
            foreach ($pairs as [$sid, $lid]) {
                if (count(array_keys(array_column($pairs, 0), $sid, true)) === 1 && count(array_keys(array_column($pairs, 1), $lid, true)) === 1) {
                    $match($statementLines[$sid], $ledgerLines[$lid], money_to_cents($statementLines[$sid]['open']));
                    $done++;
                }
            }
        } elseif ($change === 'unmatch') {
            $done = q('DELETE FROM reconciliation_matches WHERE id = ? AND reconciliation_id = ?', [(int) ($input['match_id'] ?? 0), $r['id']])->rowCount();
        } elseif ($change === 'explain') {
            $s = $statementLines[(int) ($input['statement_line'] ?? 0)] ?? throw new AppError(404, 'NOT_FOUND', 'This line does not exist.');
            $text = is_string($input['explanation'] ?? null) ? trim($input['explanation']) : '';
            if (mb_strlen($text) > 500) {
                throw new ValidationError(['explanation' => 'Use at most 500 characters.']);
            }
            q('DELETE FROM reconciliation_explanations WHERE reconciliation_id = ? AND statement_line_id = ?', [$r['id'], $s['id']]);
            if ($text !== '') {
                q('INSERT INTO reconciliation_explanations (reconciliation_id, statement_line_id, explanation) VALUES (?, ?, ?)', [$r['id'], $s['id'], $text]);
            }
            $done = 1;
        } else {
            throw new AppError(400, 'INVALID_REQUEST', 'Unknown change.');
        }
        q('UPDATE reconciliations SET updated_by = ?, row_version = row_version + 1 WHERE id = ?', [$actor['id'], $r['id']]);
        audit('record.updated', 'reconciliation', $publicId, ['change' => $change, 'lines' => $done], (int) $actor['id']);
        return $done;
    });
}

function submit_reconciliation(array $r, array &$problems): void
{
    $state = reconciliation_state($r);
    if ($state['statement']['status'] !== 'approved') {
        $problems['statement_id'] = 'The statement is not approved.';
    }
    if (money_to_cents($state['difference']) !== 0) {
        $problems['difference'] = 'A difference of ' . show_money($state['difference']) . ' remains.';
    }
    if ($state['unexplained']) {
        $problems['lines'] = "{$state['unexplained']} statement line(s) are neither matched nor explained.";
    }
    if (scalar("SELECT 1 FROM reconciliations x JOIN statements s ON s.id = x.statement_id WHERE x.id <> ? AND x.status IN ('submitted', 'approved') AND s.account_id = ? AND s.statement_to >= ?", [$r['id'], $state['statement']['account_id'], $state['statement']['statement_to']])) {
        $problems['statement_id'] = 'This account is already reconciled to this date or later.';
    }
}

// ---------------------------------------------------------------- position

/**
 * What the group's accounts held on a day. It adds one balance per account and nothing else:
 * no collections, no turnover and no earlier valuations.
 */
function consolidated_position(array $actor, string $day): array
{
    require_permission($actor, 'finance.view');
    $lines = [];
    foreach (rows("SELECT * FROM accounts WHERE status = 'approved' AND class = 'asset' ORDER BY code") as $a) {
        $line = ['id' => $a['public_id'], 'code' => $a['code'], 'name' => $a['name'], 'kind' => $a['account_type'], 'reference' => $a['masked_reference'], 'capital' => null, 'earnings' => null, 'note' => ''];
        $hasEntries = (bool) scalar('SELECT 1 FROM journal_lines l JOIN journal_entries e ON e.id = l.journal_entry_id WHERE l.account_id = ? AND e.business_date <= ? LIMIT 1', [$a['id'], $day]);
        if ($a['account_type'] === 'unit_trust') {
            $v = row("SELECT * FROM valuations WHERE account_id = ? AND status = 'approved' AND valuation_date <= ? ORDER BY valuation_date DESC, id DESC LIMIT 1", [$a['id'], $day]);
            if ($v) {
                $moved = scalar('SELECT SUM(l.debit - l.credit) FROM journal_lines l JOIN journal_entries e ON e.id = l.journal_entry_id WHERE l.account_id = ? AND e.business_date > ? AND e.business_date <= ?', [$a['id'], $v['valuation_date'], $day]);
                $line = ['balance' => $v['closing_value'], 'as_of' => $v['valuation_date'], 'source' => 'statement', 'source_quality' => $v['source_quality'], 'verified' => $v['source_quality'] === 'official', 'capital' => $v['capital'], 'earnings' => $v['earnings'],
                    'note' => $moved !== null && money_to_cents((string) $moved) !== 0 ? 'Recorded movements of ' . show_money((string) $moved) . ' after this statement are not included.' : ''] + $line;
                $lines[] = $line;
                continue;
            }
        }
        if (!$hasEntries) {
            continue;
        }
        $rec = row("SELECT s.statement_to, s.source_quality FROM reconciliations r JOIN statements s ON s.id = r.statement_id WHERE r.status = 'approved' AND s.account_id = ? AND s.statement_to <= ? ORDER BY s.statement_to DESC LIMIT 1", [$a['id'], $day]);
        $later = $rec && scalar('SELECT 1 FROM journal_lines l JOIN journal_entries e ON e.id = l.journal_entry_id WHERE l.account_id = ? AND e.business_date > ? AND e.business_date <= ? LIMIT 1', [$a['id'], $rec['statement_to'], $day]);
        $lines[] = ['balance' => ledger_balance((int) $a['id'], $day), 'as_of' => $rec && !$later ? $rec['statement_to'] : $day, 'source' => 'records', 'source_quality' => $rec['source_quality'] ?? 'unverified', 'verified' => $rec && !$later && $rec['source_quality'] === 'official',
            'note' => $rec ? ($later ? 'Reconciled to ' . show_date($rec['statement_to']) . '; later entries are not.' : 'Reconciled') : ($a['account_type'] === 'cash' ? 'From records; no cash count' : 'Not reconciled')] + $line;
    }
    $verified = array_filter($lines, fn ($l) => $l['verified']);
    return ['cutoff' => $day, 'currency' => group_settings()['currency'], 'accounts' => $lines, 'verified_total' => sum_money(array_column($verified, 'balance')),
        'unverified_total' => sum_money(array_column(array_diff_key($lines, $verified), 'balance')), 'identified_total' => sum_money(array_column($lines, 'balance'))];
}

function account_types(): array
{
    $f = fn (string $name, string $label, string $type, array $more = []) => ['name' => $name, 'label' => $label, 'type' => $type] + $more;
    $finance = ['view' => 'finance.view', 'prepare' => 'finance.prepare', 'approve' => 'finance.approve', 'reversible' => true, 'section' => 'accounts'];
    $evidence = fn (string $category) => $f('evidence_id', 'Evidence', 'ref:document', ['upload' => $category]);
    $quality = $f('source_quality', 'Where the figures come from', 'select', ['required' => true, 'options' => SOURCE_QUALITY]);
    $accountName = fn (array $r) => reference_label('account', $r['account_id'])['label'];
    return [
        'account' => ['table' => 'accounts', 'label' => 'Account', 'plural' => 'Accounts', 'order' => 't.code', 'search' => ['t.code', 't.name'], 'title' => fn ($r) => "{$r['code']} {$r['name']}", 'reversible' => false, 'shown' => ['active'],
            'unique' => ['uq_accounts_code' => ['code', 'This code is already used.'], 'uq_accounts_purpose' => ['purpose', 'Another account already has this use.']],
            'fields' => [$f('code', 'Code', 'text', ['required' => true, 'max' => 20]), $f('name', 'Name', 'text', ['required' => true, 'max' => 120]), $f('class', 'What it is', 'select', ['required' => true, 'options' => ['asset' => 'Money the group holds', 'liability' => 'Money owed to others', 'fund' => 'Members\' funds', 'income' => 'Income', 'expense' => 'Spending']]),
                $f('account_type', 'Kind', 'select', ['required' => true, 'options' => ['cash' => 'Cash on hand', 'bank' => 'Bank account', 'unit_trust' => 'Unit trust', 'control' => 'Bookkeeping only']]), $f('purpose', 'Used automatically for', 'select', ['options' => ACCOUNT_PURPOSES]),
                $f('masked_reference', 'Last digits of the account number', 'text', ['max' => 30, 'hint' => 'At most 4 digits. Never enter the full number.']), $f('reconciliation_required', 'Compare with statements', 'bool'), $f('notes', 'Notes', 'text', ['max' => 500])],
            'columns' => ['account_type', 'masked_reference', 'active'],
            'check' => function (&$v, &$lines, $old, &$errors) {
                if (($v['class'] === 'asset') !== ($v['account_type'] !== 'control')) {
                    $errors['account_type'] = 'Cash, bank and unit trust accounts hold money; every other account is for bookkeeping only.';
                }
                if (preg_match_all('/\d/', $v['masked_reference']) > 4) {
                    $errors['masked_reference'] = 'Enter only the last 4 digits.';
                }
                $fits = ['member_receipts' => ['fund', 'liability', 'income'], 'other_income' => ['income'], 'expenses' => ['expense'], 'opening' => ['fund']];
                if ($v['purpose'] !== null && !in_array($v['class'], $fits[$v['purpose']], true)) {
                    $errors['purpose'] = 'This use does not fit this class of account.';
                }
            }] + $finance,

        'transfer' => ['table' => 'transfers', 'label' => 'Transfer', 'plural' => 'Transfers', 'date' => 'sent_on', 'number' => ['transfer_no', 'TRF'], 'search' => ['t.transfer_no', 't.external_reference'], 'title' => fn ($r) => "{$r['transfer_no']}, UGX " . show_money($r['amount']),
            'unique' => ['uq_transfer_reference' => ['external_reference', 'This reference is already recorded.']],
            'fields' => [$f('sent_on', 'Date', 'date', ['required' => true, 'past' => true]), $f('from_account_id', 'From', 'ref:money_account', ['required' => true]), $f('to_account_id', 'To', 'ref:money_account', ['required' => true]), $f('amount', 'Amount', 'money', ['required' => true]),
                $f('external_reference', 'Reference on the slip', 'text', ['max' => 80, 'nullable' => true]), $evidence('receipt'), $f('notes', 'Notes', 'text', ['max' => 500])],
            'columns' => ['sent_on', 'from_account_id', 'to_account_id', 'amount'],
            'intro' => 'Records a move that already took place outside this system. It changes where money is held, not how much there is.',
            'check' => function (&$v, &$lines, $old, &$errors) {
                if ($v['from_account_id'] === $v['to_account_id']) {
                    $errors['to_account_id'] = 'Choose two different accounts.';
                }
            },
            'submit' => need_evidence(...),
            'approved' => fn ($r, $actor, &$problems) => post_journal($r['sent_on'], 'transfer', 'transfer', (int) $r['id'], "Transfer {$r['transfer_no']}", [[(int) $r['to_account_id'], $r['amount'], '0.00', null, ''], [(int) $r['from_account_id'], '0.00', $r['amount'], null, '']], $actor, $problems)] + $finance,

        'manual_journal' => ['table' => 'manual_journals', 'label' => 'Journal entry', 'plural' => 'Opening balances and adjustments', 'date' => 'business_date', 'search' => ['t.description'], 'title' => fn ($r) => $r['description'],
            'fields' => [$f('entry_kind', 'Kind', 'select', ['required' => true, 'options' => ['opening' => 'Opening balance', 'adjustment' => 'Adjustment']]), $f('business_date', 'Date', 'date', ['required' => true, 'past' => true, 'hint' => 'For an opening balance, the cutoff day it was agreed for.']), $f('description', 'Reason', 'text', ['required' => true, 'max' => 300]), $evidence('other')],
            'columns' => ['business_date', 'entry_kind'],
            'lines' => ['lines' => ['table' => 'manual_journal_lines', 'fk' => 'journal_id', 'label' => 'Lines', 'blank' => 'account_id', 'fields' => [$f('account_id', 'Account', 'ref:account', ['required' => true]), $f('debit', 'Debit', 'money', ['zero' => true]), $f('credit', 'Credit', 'money', ['zero' => true]), $f('description', 'Note', 'text', ['max' => 300])]]],
            'intro' => 'Debit increases cash, bank, unit trust and spending accounts. Credit increases funds, income and amounts owed. After an opening balance is approved, nothing dated on or before it can be posted to that account.',
            'check' => function (&$v, &$lines, $old, &$errors) {
                foreach ($lines['lines'] as $l) {
                    if ((money_to_cents($l['debit']) > 0) === (money_to_cents($l['credit']) > 0)) {
                        $errors['lines.lines'] = 'Each line needs either a debit or a credit.';
                    }
                }
            },
            'submit' => function ($r, &$problems) {
                need_evidence($r, $problems);
                if (count($r['lines']['lines']) < 2 || sum_money(array_column($r['lines']['lines'], 'debit')) !== sum_money(array_column($r['lines']['lines'], 'credit'))) {
                    $problems['lines.lines'] = 'Debits and credits must be equal.';
                }
            },
            'approved' => fn ($r, $actor, &$problems) => post_journal($r['business_date'], $r['entry_kind'], 'manual_journal', (int) $r['id'], $r['description'], array_map(fn ($l) => [(int) $l['account_id'], $l['debit'], $l['credit'], null, $l['description']], $r['lines']['lines']), $actor, $problems)] + $finance,

        'statement' => ['table' => 'statements', 'label' => 'Statement', 'plural' => 'Statements', 'date' => 'statement_to', 'title' => fn ($r) => $accountName($r) . ', to ' . show_date($r['statement_to']),
            'fields' => [$f('account_id', 'Account', 'ref:money_account', ['required' => true]), $f('statement_from', 'From', 'date', ['required' => true]), $f('statement_to', 'To', 'date', ['required' => true, 'past' => true]), $f('opening_value', 'Opening balance', 'money', ['required' => true, 'zero' => true, 'negative' => true]),
                $f('closing_value', 'Closing balance', 'money', ['required' => true, 'zero' => true, 'negative' => true]), $quality, $evidence('bank_statement'), $f('notes', 'Notes', 'text', ['max' => 500])],
            'columns' => ['statement_from', 'statement_to', 'closing_value', 'source_quality'],
            'lines' => ['lines' => ['table' => 'statement_lines', 'fk' => 'statement_id', 'label' => 'Statement lines', 'blank' => 'line_date',
                'fields' => [$f('line_date', 'Date', 'date', ['required' => true]), $f('description', 'Description', 'text', ['required' => true, 'max' => 300]), $f('line_reference', 'Reference', 'text', ['max' => 80]), $f('money_out', 'Money out', 'money', ['zero' => true]), $f('money_in', 'Money in', 'money', ['zero' => true])],
                'derive' => fn ($line, $position) => ['import_fingerprint' => statement_fingerprint($line, $position)]]],
            'check' => function (&$v, &$lines, $old, &$errors) {
                if ($v['statement_from'] > $v['statement_to']) {
                    $errors['statement_to'] = 'The end is before the start.';
                }
                foreach ($lines['lines'] as $l) {
                    if ((money_to_cents($l['money_in']) > 0) === (money_to_cents($l['money_out']) > 0)) {
                        $errors['lines.lines'] = 'Each line needs either money in or money out.';
                    }
                }
            },
            'submit' => submit_statement(...)] + $finance,

        'valuation' => ['table' => 'valuations', 'label' => 'Unit trust value', 'plural' => 'Unit trust values', 'date' => 'valuation_date', 'title' => fn ($r) => $accountName($r) . ', ' . show_date($r['valuation_date']),
            'fields' => [$f('account_id', 'Account', 'ref:money_account', ['required' => true]), $f('valuation_date', 'Statement date', 'date', ['required' => true, 'past' => true]), $f('capital', 'Capital deposited', 'money', ['required' => true, 'zero' => true]), $f('earnings', 'Net earnings', 'money', ['required' => true, 'zero' => true, 'negative' => true]),
                $f('closing_value', 'Closing value', 'money', ['required' => true, 'zero' => true]), $quality, $evidence('unit_trust_statement'), $f('notes', 'Notes', 'text', ['max' => 500])],
            'columns' => ['valuation_date', 'capital', 'earnings', 'closing_value', 'source_quality'],
            'intro' => 'Copy the figures from the statement. Values are never added together or forecast.',
            'check' => function (&$v, &$lines, $old, &$errors) {
                if (money_to_cents($v['capital']) + money_to_cents($v['earnings']) !== money_to_cents($v['closing_value'])) {
                    $errors['closing_value'] = 'Capital plus net earnings must equal the closing value.';
                }
                if (scalar('SELECT account_type FROM accounts WHERE id = ?', [$v['account_id']]) !== 'unit_trust') {
                    $errors['account_id'] = 'Choose a unit trust account.';
                }
            },
            'submit' => function ($r, &$problems) {
                need_evidence($r, $problems);
                if (scalar("SELECT 1 FROM valuations WHERE account_id = ? AND valuation_date = ? AND id <> ? AND status IN ('submitted', 'approved')", [$r['account_id'], $r['valuation_date'], $r['id']])) {
                    $problems['valuation_date'] = 'This date already has a value for this account.';
                }
            }] + $finance,

        'reconciliation' => ['table' => 'reconciliations', 'label' => 'Reconciliation', 'plural' => 'Reconciliations', 'shown' => ['ledger_balance', 'difference'], 'title' => fn ($r) => reference_label('statement', $r['statement_id'])['label'],
            'fields' => [$f('statement_id', 'Statement', 'ref:statement', ['required' => true]), $f('notes', 'Notes', 'text', ['max' => 1000])], 'columns' => ['difference'],
            'check' => function (&$v, &$lines, $old, &$errors) {
                if ($old && (int) $old['statement_id'] !== (int) $v['statement_id']) {
                    $errors['statement_id'] = 'Start a new reconciliation for another statement.';
                }
            },
            'submit' => submit_reconciliation(...),
            'approved' => function ($r) {
                $state = reconciliation_state($r);
                q('UPDATE reconciliations SET ledger_balance = ?, difference = ? WHERE id = ?', [$state['ledger_balance'], $state['difference'], $r['id']]);
            }] + $finance,
    ];
}
