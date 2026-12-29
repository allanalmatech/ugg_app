<?php
declare(strict_types=1);

/** Column => what it holds. Every kind also accepts "page" and "estimated". */
const IMPORT_COLUMNS = [
    'members' => ['name' => 'Full name', 'phone' => 'Phone', 'email' => 'Email', 'admitted' => 'Date admitted', 'shares' => 'Shares', 'reason' => 'Where this is recorded'],
    'meetings' => ['date' => 'Meeting date', 'time' => 'Planned time', 'started' => 'Actual start', 'venue' => 'Venue', 'present' => 'Members present, separated by ;', 'late' => 'Members late', 'absent' => 'Members absent', 'apology' => 'Members with an apology'],
    'receipts' => ['date' => 'Date received', 'member' => 'Member code or full name', 'amount' => 'Amount', 'method' => 'cash, mobile_money or bank', 'account' => 'Account code', 'reference' => 'Slip reference', 'notes' => 'Notes'],
    'expenses' => ['date' => 'Date paid', 'category' => 'refreshments, bank_charges, administration, transport or other', 'purpose' => 'Purpose', 'payee' => 'Paid to', 'amount' => 'Amount', 'account' => 'Account code', 'reference' => 'Slip reference'],
];
const IMPORT_RECORD = ['members' => 'member', 'meetings' => 'meeting', 'receipts' => 'receipt', 'expenses' => 'expense'];

function import_types(): array
{
    $f = fn (string $name, string $label, string $type, array $more = []) => ['name' => $name, 'label' => $label, 'type' => $type] + $more;
    return ['import_batch' => ['table' => 'import_batches', 'label' => 'Import', 'plural' => 'Imports', 'section' => 'settings', 'view' => 'imports.view', 'prepare' => 'imports.prepare', 'approve' => 'imports.approve', 'title' => fn ($r) => $r['title'],
        'fields' => [$f('title', 'Title', 'text', ['required' => true]), $f('import_type', 'What the rows are', 'select', ['required' => true, 'options' => ['members' => 'Members', 'meetings' => 'Meetings and attendance', 'receipts' => 'Receipts', 'expenses' => 'Expenses']]),
            $f('source_document_id', 'Original source, already uploaded', 'ref:document', ['required' => true])],
        'columns' => ['import_type'],
        'check' => function (&$v, &$lines, $old, &$errors) {
            if ($old && $old['import_type'] !== $v['import_type'] && scalar('SELECT 1 FROM import_rows WHERE batch_id = ? LIMIT 1', [$old['id']])) {
                $errors['import_type'] = 'This import already has rows. Start another one.';
            }
        },
        'submit' => function ($r, &$problems) {
            $states = array_column(rows('SELECT row_state, COUNT(*) AS n FROM import_rows WHERE batch_id = ? GROUP BY row_state', [$r['id']]), 'n', 'row_state');
            if ($states['needs_review'] ?? 0) {
                $problems['rows'] = "{$states['needs_review']} row(s) still need checking.";
            } elseif (!($states['verified'] ?? 0)) {
                $problems['rows'] = 'There are no checked rows.';
            }
        },
        'approved' => apply_import(...)]];
}

function import_member(string $text): ?string
{
    $found = q('SELECT public_id FROM members WHERE member_code = ? OR full_name = ? LIMIT 2', [$text, $text])->fetchAll(PDO::FETCH_COLUMN);
    return count($found) === 1 ? $found[0] : null;
}

/** Turns one row into the same input a person would enter on the form. */
function import_input(string $kind, array $d, string $evidence, array &$problems): array
{
    $member = function (string $text) use (&$problems): string {
        $id = import_member($text);
        if ($id === null) {
            $problems[] = "No single member is called \"$text\".";
        }
        return $id ?? '';
    };
    $account = (string) scalar('SELECT public_id FROM accounts WHERE code = ?', [$d['account'] ?? '']);
    if ($kind === 'members') {
        return ['full_name' => $d['name'], 'phone' => $d['phone'], 'email' => $d['email'], 'notes' => ''];
    }
    if ($kind === 'meetings') {
        $attendance = [];
        foreach (['present', 'late', 'absent', 'apology'] as $status) {
            foreach (array_filter(array_map('trim', explode(';', $d[$status]))) as $name) {
                $attendance[] = ['member_id' => $member($name), 'attendance_status' => $status];
            }
        }
        return ['meeting_date' => flexible_date($d['date']), 'planned_time' => $d['time'] ?: substr(group_settings()['meeting_time'], 0, 5), 'started_at' => $d['started'], 'venue' => $d['venue'], 'state' => 'held', 'lines' => ['attendance' => $attendance]];
    }
    if ($kind === 'receipts') {
        return ['received_on' => flexible_date($d['date']), 'category' => 'member_payment', 'member_id' => $member($d['member']), 'amount' => $d['amount'], 'method' => strtolower($d['method']), 'account_id' => $account, 'external_reference' => $d['reference'], 'evidence_id' => $evidence, 'notes' => $d['notes']];
    }
    return ['paid_on' => flexible_date($d['date']), 'category' => strtolower($d['category']), 'description' => $d['purpose'], 'payee' => $d['payee'], 'amount' => $d['amount'], 'account_id' => $account, 'external_reference' => $d['reference'], 'evidence_id' => $evidence];
}

/** Creates and submits the record for one row, as the person who prepared the import. Returns [type, public id] pairs. */
function import_one(array $preparer, string $kind, array $data, string $evidence): array
{
    $problems = [];
    $input = import_input($kind, $data, $evidence, $problems);
    if ($problems) {
        throw new ValidationError(['row' => implode(' ', $problems)]);
    }
    $type = IMPORT_RECORD[$kind];
    $id = save_record($preparer, $type, null, $input);
    $made = [];
    if ($kind === 'members') {
        $change = save_record($preparer, 'membership_change', null, ['member_id' => $id, 'change_type' => 'admit', 'effective_date' => flexible_date($data['admitted']), 'shares' => $data['shares'], 'reason' => $data['reason']]);
        $made[] = ['membership_change', $change];
    } else {
        $made[] = [$type, $id];
    }
    foreach ($made as [$madeType, $madeId]) {
        act_on_record($preparer, $madeType, $madeId, 'submit', (int) load_record(null, $madeType, $madeId)['row_version']);
    }
    return [$id, $made];
}

/** Tries a row for real and always undoes it, so every rule of the form applies. */
function import_row_problems(array $actor, string $kind, array $data, string $evidence): array
{
    $problems = [];
    if (in_array(strtolower($data['estimated'] ?? ''), ['yes', 'y', '1', 'true'], true)) {
        $problems[] = 'Marked as an estimate. Correct it from the evidence and clear the mark, or leave it out.';
    }
    if (db()->inTransaction()) {
        throw new LogicException('Rows are checked outside a transaction.');
    }
    db()->beginTransaction();
    try {
        lock_ledger();
        import_one($actor, $kind, $data, $evidence);
    } catch (AppError $e) {
        array_push($problems, ...($e->fields ? array_values($e->fields) : [$e->getMessage()]));
    } finally {
        db()->rollBack();
    }
    return $problems;
}

/** Checked again under the lock, so a row cannot change once the import was submitted. */
function require_open_import(array $actor, string $publicId): void
{
    if (!record_actions($actor, 'import_batch', load_record($actor, 'import_batch', $publicId, true))['edit']) {
        throw new AppError(409, 'CONFLICT', 'This import can no longer be changed.');
    }
}

function import_rows_from_csv(array $actor, string $publicId, string $csv): int
{
    require_permission($actor, 'imports.prepare');
    $batch = load_record($actor, 'import_batch', $publicId);
    if (!record_actions($actor, 'import_batch', $batch)['edit']) {
        throw new AppError(409, 'CONFLICT', 'This import can no longer be changed.');
    }
    $kind = $batch['import_type'];
    require_permission($actor, record_type(IMPORT_RECORD[$kind])['prepare']);
    if (scalar('SELECT 1 FROM import_rows WHERE batch_id = ? LIMIT 1', [$batch['id']])) {
        throw new AppError(409, 'CONFLICT', 'This import already has rows. Start another import for another file.');
    }
    $rows = read_csv($csv);
    $columns = array_fill_keys([...array_keys(IMPORT_COLUMNS[$kind]), 'page', 'estimated'], '');
    $missing = array_diff(array_slice(array_keys(IMPORT_COLUMNS[$kind]), 0, 1), array_keys($rows[0]));
    $unknown = array_diff(array_keys($rows[0]), array_keys($columns));
    if ($missing || $unknown) {
        throw new ValidationError(['csv' => 'The column names must be: ' . implode(', ', array_keys($columns)) . '.' . ($unknown ? ' Not known: ' . implode(', ', $unknown) . '.' : '')], 'The file was not read.');
    }
    $evidence = reference_label('document', $batch['source_document_id'])['id'];
    $prepared = [];
    $seen = [];
    foreach ($rows as $i => $r) {
        $data = array_merge($columns, $r);
        $problems = import_row_problems($actor, $kind, $data, $evidence);
        $fingerprint = json_encode(array_diff_key($data, ['page' => 1]));
        if (isset($seen[$fingerprint])) {
            $problems[] = "Same as row {$seen[$fingerprint]}.";
        }
        $seen[$fingerprint] ??= $i + 2;
        $prepared[] = [$i + 2, $data, $problems];
    }
    transaction(function () use ($actor, $batch, $prepared) {
        lock_ledger();
        require_open_import($actor, $batch['public_id']);
        foreach ($prepared as [$number, $data, $problems]) {
            $json = json_encode($data, JSON_UNESCAPED_UNICODE);
            q('INSERT INTO import_rows (batch_id, source_row, source_page, raw_data, reviewed_data, problems) VALUES (?, ?, ?, ?, ?, ?)', [$batch['id'], $number, mb_substr($data['page'], 0, 40), $json, $json, json_encode($problems, JSON_UNESCAPED_UNICODE)]);
        }
        audit('record.updated', 'import_batch', $batch['public_id'], ['rows' => count($prepared)], (int) $actor['id']);
    });
    return count($prepared);
}

/** A person confirms, corrects or leaves out one row. The original text is kept beside the correction. */
function review_import_row(array $actor, string $publicId, int $rowNumber, string $decision, array $data): array
{
    require_permission($actor, 'imports.prepare');
    $batch = load_record($actor, 'import_batch', $publicId);
    $row = row('SELECT * FROM import_rows WHERE batch_id = ? AND source_row = ?', [$batch['id'], $rowNumber]);
    if (!$row || !record_actions($actor, 'import_batch', $batch)['edit'] || !in_array($decision, ['verified', 'excluded', 'needs_review'], true)) {
        throw new AppError(409, 'CONFLICT', 'This row can no longer be changed.');
    }
    $clean = json_decode($row['reviewed_data'], true);
    foreach ($clean as $column => $_) {
        if (is_string($data[$column] ?? null) && mb_check_encoding($data[$column], 'UTF-8')) {
            $clean[$column] = mb_substr(trim($data[$column]), 0, 5000);
        }
    }
    $problems = $decision === 'excluded' ? [] : import_row_problems($actor, $batch['import_type'], $clean, reference_label('document', $batch['source_document_id'])['id']);
    if ($decision === 'verified' && $problems) {
        $decision = 'needs_review';
    }
    transaction(function () use ($actor, $batch, $row, $clean, $problems, $decision, $rowNumber) {
        lock_ledger();
        require_open_import($actor, $batch['public_id']);
        q('UPDATE import_rows SET reviewed_data = ?, problems = ?, row_state = ?, reviewed_by = ? WHERE id = ?', [json_encode($clean, JSON_UNESCAPED_UNICODE), json_encode($problems, JSON_UNESCAPED_UNICODE), $decision, $actor['id'], $row['id']]);
        audit('record.updated', 'import_batch', $batch['public_id'], ['row' => $rowNumber, 'state' => $decision], (int) $actor['id']);
    });
    return $problems;
}

/** All rows or none: one failure undoes the whole approval. */
function apply_import(array $batch, array $actor, array &$problems): void
{
    $preparer = load_actor((int) $batch['submitted_by']) ?? throw new AppError(409, 'CONFLICT', 'The person who prepared this import no longer has an account.');
    $evidence = reference_label('document', $batch['source_document_id'])['id'];
    foreach (rows("SELECT * FROM import_rows WHERE batch_id = ? AND row_state = 'verified' ORDER BY source_row", [$batch['id']]) as $row) {
        try {
            [$id, $made] = import_one($preparer, $batch['import_type'], json_decode($row['reviewed_data'], true), $evidence);
            foreach ($made as [$type, $madeId]) {
                act_on_record($actor, $type, $madeId, 'approve', (int) load_record(null, $type, $madeId)['row_version']);
            }
        } catch (AppError $e) {
            $problems["row{$row['source_row']}"] = "Row {$row['source_row']}: " . ($e->fields ? implode(' ', $e->fields) : $e->getMessage());
            return;
        }
        q('UPDATE import_rows SET result_public_id = ? WHERE id = ?', [$id, $row['id']]);
    }
}
