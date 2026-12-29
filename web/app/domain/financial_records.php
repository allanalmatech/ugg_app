<?php
declare(strict_types=1);

const OBLIGATION_CATEGORIES = ['treasury_receiving' => 'Treasury, receiving', 'treasury_nonreceiving' => 'Treasury, not receiving', 'membership_fee' => 'Membership fee', 'catch_up' => 'Catch-up contribution',
    'fine' => 'Fine', 'ordinary_arrears' => 'Cash-round arrears', 'other' => 'Other'];

function show_date(?string $day): string
{
    return $day === null ? '' : (new DateTimeImmutable($day))->format('j M Y');
}

function open_amount(int $obligationId): string
{
    return (string) (scalar('SELECT open_amount FROM obligation_balances WHERE obligation_id = ?', [$obligationId]) ?: '0.00');
}

/** What an approved receipt still holds that is not applied to an obligation. */
function unapplied_amount(int $receiptId): string
{
    return (string) scalar("SELECT r.amount - COALESCE((SELECT SUM(a.amount) FROM receipt_allocations a WHERE a.receipt_id = r.id AND a.status = 'approved'), 0) FROM receipts r WHERE r.id = ?", [$receiptId]);
}

function need_evidence(array $r, array &$problems): void
{
    if ($r['evidence_id'] === null) {
        $problems['evidence_id'] = 'Attach the receipt, slip or signed sheet that proves this.';
    }
}

/** Creates the single obligation behind an assessment line or fine. */
function create_obligation(array $values): void
{
    $values += ['public_id' => uuid()];
    q('INSERT INTO obligations (' . implode(', ', array_keys($values)) . ', created_at) VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ', UTC_TIMESTAMP())', array_values($values));
}

function check_allocation_rows(?int $memberId, string $amount, array $rows, array &$problems): void
{
    if (money_to_cents(sum_money(array_column($rows, 'amount'))) > money_to_cents($amount)) {
        $problems['lines.allocations'] = 'More is applied to obligations than was received.';
    }
    foreach ($rows as $a) {
        $o = row('SELECT member_id, description, cancelled FROM obligations WHERE id = ?', [$a['obligation_id']]);
        if ($o['member_id'] !== $memberId) {
            $problems['lines.allocations'] = "\"{$o['description']}\" belongs to another member.";
        } elseif ($o['cancelled'] || money_to_cents($a['amount']) > money_to_cents(open_amount((int) $a['obligation_id']))) {
            $problems['lines.allocations'] = "\"{$o['description']}\" has only " . show_money(open_amount((int) $a['obligation_id'])) . ' outstanding.';
        }
    }
}

function post_receipt(array $r, array $actor, array &$problems): void
{
    $credit = purpose_account($r['category'] === 'member_payment' ? 'member_receipts' : 'other_income', $problems);
    if ($credit === null) {
        return;
    }
    post_journal($r['received_on'], 'receipt', 'receipt', (int) $r['id'], "Receipt {$r['receipt_no']}", [[(int) $r['account_id'], $r['amount'], '0.00', $r['member_id'], ''], [$credit, '0.00', $r['amount'], $r['member_id'], '']], $actor, $problems);
}

function approve_receipt(array $r, array $actor, array &$problems): void
{
    check_allocation_rows($r['member_id'], $r['amount'], $r['lines']['allocations'], $problems);
    if (!$problems) {
        post_receipt($r, $actor, $problems);
        q("UPDATE receipt_allocations SET status = 'approved', submitted_by = ?, submitted_at = ?, approved_by = ?, approved_at = UTC_TIMESTAMP() WHERE receipt_id = ? AND status = 'draft'", [$r['submitted_by'], $r['submitted_at'], $actor['id'], $r['id']]);
    }
}

/** Things about a cash round that need an explanation. They are shown, never corrected automatically. */
function round_flags(array $round, array $lines, ?int $exceptId): array
{
    $flags = [];
    $paid = sum_money(array_column($lines['contributions'], 'paid_amount'));
    $expected = sum_money(array_column($lines['contributions'], 'expected_amount'));
    $gross = sum_money(array_column($lines['recipients'], 'gross_payout'));
    if ($paid !== $expected) {
        $flags[] = 'Contributions of ' . show_money($paid) . ' differ from the expected ' . show_money($expected) . '.';
    }
    if ($paid !== $gross) {
        $flags[] = 'Contributions of ' . show_money($paid) . ' differ from the gross payout of ' . show_money($gross) . '.';
    }
    $count = count($lines['recipients']);
    if ($count !== 2) {
        $flags[] = $count === 1 ? 'One recipient instead of two.' : "$count recipients instead of two.";
    }
    foreach ($lines['recipients'] as $recipient) {
        $entitled = (int) scalar('SELECT shares FROM cycle_members WHERE cycle_id = ? AND member_id = ?', [$round['cycle_id'], $recipient['member_id']]);
        $name = reference_label('member', $recipient['member_id'])['label'];
        $before = (int) scalar("SELECT COUNT(*) FROM round_recipients p JOIN cash_rounds c ON c.id = p.round_id WHERE c.cycle_id = ? AND p.member_id = ? AND c.status IN ('submitted', 'approved') AND c.id <> ?", [$round['cycle_id'], $recipient['member_id'], $exceptId ?? 0]);
        if ($entitled === 0) {
            $flags[] = "$name is not on this cycle's member list.";
        } elseif ($before >= $entitled) {
            $flags[] = "$name has already received in this cycle.";
        }
    }
    return $flags;
}

function submit_round(array $r, array &$problems): void
{
    need_evidence($r, $problems);
    $flags = round_flags($r, $r['lines'], (int) $r['id']);
    if ($flags && $r['explanation'] === '') {
        $problems['explanation'] = 'Explain: ' . implode(' ', $flags);
    }
    if (!$r['lines']['recipients'] || !$r['lines']['contributions']) {
        $problems['lines.recipients'] = 'Record both the contributions and the recipients.';
    }
    if (scalar("SELECT 1 FROM cash_rounds WHERE meeting_id = ? AND id <> ? AND status IN ('submitted', 'approved')", [$r['meeting_id'], $r['id']])) {
        $problems['meeting_id'] = 'This meeting already has a cash round.';
    }
    if ((string) scalar('SELECT state FROM meetings WHERE id = ?', [$r['meeting_id']]) !== 'held') {
        $problems['meeting_id'] = 'Mark the meeting as held first.';
    }
}

/**
 * The payouts themselves went from hand to hand and are not group money, so only the retained savings
 * are posted. Each becomes exactly one receipt, tied to its payout, and is applied to that member's
 * treasury obligation for the meeting when one is approved.
 */
function approve_round(array $r, array $actor, array &$problems): void
{
    $day = (string) scalar('SELECT meeting_date FROM meetings WHERE id = ?', [$r['meeting_id']]);
    foreach ($r['lines']['recipients'] as $p) {
        if (money_to_cents($p['retained_savings']) === 0 || $problems) {
            continue;
        }
        q("INSERT INTO receipts (public_id, member_id, meeting_id, account_id, round_recipient_id, evidence_id, receipt_no, received_on, amount, category, method, notes, status, created_by, updated_by, submitted_by, submitted_at, approved_by, approved_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'member_payment', 'retained', 'Kept from the payout at this sitting', 'approved', ?, ?, ?, ?, ?, UTC_TIMESTAMP())",
            [uuid(), $p['member_id'], $r['meeting_id'], $r['retained_account_id'], $p['id'], $r['evidence_id'], bin2hex(random_bytes(8)), $day, $p['retained_savings'], $r['submitted_by'], $r['submitted_by'], $r['submitted_by'], $r['submitted_at'], $actor['id']]);
        $id = (int) db()->lastInsertId();
        q('UPDATE receipts SET receipt_no = ? WHERE id = ?', [sprintf('RCT-%04d', $id), $id]);
        post_receipt(row('SELECT * FROM receipts WHERE id = ?', [$id]), $actor, $problems);
        $left = money_to_cents($p['retained_savings']);
        foreach (rows("SELECT id FROM obligations WHERE member_id = ? AND meeting_id = ? AND category = 'treasury_receiving' AND cancelled = 0 ORDER BY id", [$p['member_id'], $r['meeting_id']]) as $o) {
            $apply = min($left, money_to_cents(open_amount((int) $o['id'])));
            if ($apply > 0) {
                q("INSERT INTO receipt_allocations (public_id, receipt_id, obligation_id, amount, status, created_by, updated_by, submitted_by, submitted_at, approved_by, approved_at) VALUES (?, ?, ?, ?, 'approved', ?, ?, ?, ?, ?, UTC_TIMESTAMP())",
                    [uuid(), $id, $o['id'], cents_to_money($apply), $r['submitted_by'], $r['submitted_by'], $r['submitted_by'], $r['submitted_at'], $actor['id']]);
                $left -= $apply;
            }
        }
    }
}

function submit_assessment(array $r, array &$problems): void
{
    if (!$r['lines']['lines']) {
        $problems['lines.lines'] = 'Add at least one line.';
    }
    if ($r['assessment_type'] !== 'meeting' && $r['evidence_id'] === null && $r['resolution_id'] === null) {
        $problems['resolution_id'] = 'Link the resolution or document that approved this.';
    }
    $seen = [];
    foreach ($r['lines']['lines'] as $line) {
        $name = reference_label('member', $line['member_id'])['label'];
        $key = $line['member_id'] . $line['category'];
        if (in_array($line['category'], ['treasury_receiving', 'treasury_nonreceiving'], true) && $r['meeting_id'] !== null
            && scalar("SELECT 1 FROM obligations WHERE member_id = ? AND meeting_id = ? AND category IN ('treasury_receiving', 'treasury_nonreceiving') AND cancelled = 0", [$line['member_id'], $r['meeting_id']])) {
            $problems['lines.lines'] = "$name already has a treasury obligation for this meeting.";
        }
        if ($line['category'] === 'membership_fee' && (isset($seen[$key]) || scalar("SELECT 1 FROM obligations WHERE member_id = ? AND category = 'membership_fee' AND cancelled = 0", [$line['member_id']])) && $r['resolution_id'] === null) {
            $problems['lines.lines'] = "$name was already assessed a membership fee. A second one needs a resolution.";
        }
        $seen[$key] = true;
    }
}

function approve_assessment(array $r, array $actor): void
{
    foreach ($r['lines']['lines'] as $line) {
        create_obligation(['member_id' => $line['member_id'], 'meeting_id' => $r['meeting_id'], 'assessment_line_id' => $line['id'], 'policy_version_id' => $r['policy_version_id'], 'category' => $line['category'], 'description' => $line['description'],
            'assessed_amount' => cents_to_money(money_to_cents($line['unit_amount']) * (int) $line['quantity']), 'due_date' => $r['due_date'], 'source_rule' => $r['source_rule']]);
    }
}

/** Starting lines for a meeting's treasury obligations, from the policy, active members and recorded recipients. */
function meeting_assessment_lines(int $meetingId): array
{
    $meeting = row('SELECT * FROM meetings WHERE id = ?', [$meetingId]);
    $policy = policy_on($meeting['meeting_date']);
    if (!$policy) {
        throw new AppError(409, 'CONFLICT', 'There is no approved policy for ' . show_date($meeting['meeting_date']) . '.');
    }
    $receiving = q("SELECT p.member_id FROM round_recipients p JOIN cash_rounds c ON c.id = p.round_id WHERE c.meeting_id = ? AND c.status NOT IN ('reversed', 'superseded')", [$meetingId])->fetchAll(PDO::FETCH_COLUMN);
    $lines = [];
    foreach (members_on($meeting['meeting_date'], 'active') as $m) {
        $isReceiving = in_array($m['id'], $receiving, true);
        $amount = $policy[$isReceiving ? 'receiver_amount' : 'nonreceiver_amount'];
        if (money_to_cents($amount) > 0) {
            $lines[] = ['member_id' => $m['id'], 'category' => $isReceiving ? 'treasury_receiving' : 'treasury_nonreceiving', 'description' => ($isReceiving ? 'Treasury when receiving, ' : 'Treasury, ') . show_date($meeting['meeting_date']), 'quantity' => 1, 'unit_amount' => $amount];
        }
    }
    return ['title' => 'Treasury obligations for ' . show_date($meeting['meeting_date']), 'assessment_type' => 'meeting', 'meeting_id' => $meetingId, 'policy_version_id' => $policy['id'], 'due_date' => $meeting['meeting_date'],
        'source_rule' => $policy['version_label'] . ', applied to active members on the day', 'lines' => ['lines' => $lines]];
}

/** Asks for an approved record to be reversed. Someone else must approve the request. */
function request_reversal(array $actor, string $type, string $publicId, array $input): string
{
    require_permission($actor, 'finance.prepare');
    if (empty(record_type($type)['reversible'])) {
        throw new AppError(404, 'NOT_FOUND', 'This kind of record cannot be reversed.');
    }
    $errors = [];
    $day = clean_field($actor, ['name' => 'reversal_date', 'label' => 'Reversal date', 'type' => 'date', 'required' => true, 'past' => true], $input['reversal_date'] ?? null, null, $errors, 'reversal_date');
    $reason = clean_field($actor, ['name' => 'reason', 'label' => 'Reason', 'type' => 'text', 'required' => true, 'max' => 500], $input['reason'] ?? null, null, $errors, 'reason');
    if ($errors) {
        throw new ValidationError($errors);
    }
    return transaction(function () use ($actor, $type, $publicId, $day, $reason) {
        lock_ledger();
        $record = load_record($actor, $type, $publicId, true);
        if ($record['status'] !== 'approved' || (record_type($type)['automatic'] ?? fn () => false)($record)) {
            throw new AppError(409, 'CONFLICT', 'Only an approved record can be reversed. Savings kept from a payout are reversed together with their cash round.');
        }
        if (scalar("SELECT 1 FROM reversals WHERE entity_type = ? AND entity_id = ? AND status IN ('draft', 'submitted')", [$type, $record['id']])) {
            throw new AppError(409, 'CONFLICT', 'A reversal of this record is already waiting for a decision.');
        }
        $values = ['entity_type' => $type, 'entity_id' => $record['id'], 'entity_label' => mb_substr(record_type($type)['label'] . ': ' . record_title($type, $record), 0, 200), 'reversal_date' => $day, 'reason' => $reason];
        $id = write_record($actor, 'reversal', null, $values, [], null, '');
        q("UPDATE reversals SET status = 'submitted', submitted_by = ?, submitted_at = UTC_TIMESTAMP(), row_version = row_version + 1 WHERE public_id = ?", [$actor['id'], $id]);
        notify_holders('finance.approve', (int) $actor['id'], 'review', 'Ready for review. Reversal of ' . $values['entity_label'], 'reversal', $id);
        return $id;
    });
}

function approve_reversal(array $r, array $actor, array &$problems): void
{
    $def = record_type($r['entity_type']);
    $target = row("SELECT * FROM {$def['table']} WHERE id = ? FOR UPDATE", [$r['entity_id']]);
    if ($target['status'] !== 'approved') {
        $problems['entity'] = 'The record is no longer approved.';
        return;
    }
    $id = (int) $target['id'];
    $mark = fn (string $table, int $rowId) => q("UPDATE $table SET status = 'reversed', row_version = row_version + 1 WHERE id = ?", [$rowId]);
    $undoReceipt = function (int $receiptId) use ($r, $actor, &$problems, $mark) {
        reverse_postings('receipt', $receiptId, $r['reversal_date'], $actor, $problems);
        q("UPDATE receipt_allocations SET status = 'reversed', row_version = row_version + 1 WHERE receipt_id = ? AND status <> 'reversed'", [$receiptId]);
        $mark('receipts', $receiptId);
    };
    switch ($r['entity_type']) {
        case 'receipt':
            $undoReceipt($id);
            break;
        case 'expense':
        case 'transfer':
        case 'manual_journal':
            reverse_postings($r['entity_type'], $id, $r['reversal_date'], $actor, $problems);
            break;
        case 'cash_round':
            foreach (q("SELECT c.id FROM receipts c JOIN round_recipients p ON p.id = c.round_recipient_id WHERE p.round_id = ? AND c.status = 'approved'", [$id])->fetchAll(PDO::FETCH_COLUMN) as $receiptId) {
                $undoReceipt((int) $receiptId);
            }
            break;
        case 'assessment':
        case 'fine':
            $source = $r['entity_type'] === 'fine' ? 'o.fine_id = ?' : 'o.assessment_line_id IN (SELECT id FROM assessment_lines WHERE assessment_id = ?)';
            if (scalar("SELECT 1 FROM obligations o JOIN obligation_balances b ON b.obligation_id = o.id WHERE $source AND b.paid_amount > 0 LIMIT 1", [$id])) {
                $problems['entity'] = 'Payments are applied to this. Reverse those allocations first.';
                return;
            }
            q("UPDATE obligations o SET o.cancelled = 1 WHERE $source", [$id]);
            break;
        case 'statement':
            if (scalar("SELECT 1 FROM reconciliations WHERE statement_id = ? AND status IN ('submitted', 'approved')", [$id])) {
                $problems['entity'] = 'Reverse the reconciliation of this statement first.';
                return;
            }
            break;
        case 'reconciliation':
            $later = scalar("SELECT 1 FROM reconciliations x JOIN statements s ON s.id = x.statement_id JOIN statements mine ON mine.id = ? WHERE x.status = 'approved' AND s.account_id = mine.account_id AND s.statement_to > mine.statement_to LIMIT 1", [$target['statement_id']]);
            if ($later) {
                $problems['entity'] = 'Reverse the later reconciliation of this account first.';
                return;
            }
            break;
    }
    $mark($def['table'], $id);
    // Frees the reference so the corrected record can use it.
    if (isset($target['external_reference'])) {
        q("UPDATE {$def['table']} SET external_reference = CONCAT(LEFT(external_reference, 60), ' (reversed ', id, ')') WHERE id = ?", [$id]);
    }
    audit('record.reversed', $r['entity_type'], $target['public_id'], ['date' => $r['reversal_date'], 'reason' => $r['reason']], (int) $actor['id']);
}

function finance_types(): array
{
    $f = fn (string $name, string $label, string $type, array $more = []) => ['name' => $name, 'label' => $label, 'type' => $type] + $more;
    $finance = ['view' => 'finance.view', 'prepare' => 'finance.prepare', 'approve' => 'finance.approve', 'reversible' => true];
    $evidence = $f('evidence_id', 'Evidence', 'ref:document', ['upload' => 'receipt']);
    $member = fn (array $r) => reference_label('member', $r['member_id'])['label'] ?? '';
    $own = fn (string $sql) => fn ($actor) => [$sql, [$actor['member_id'] ?? 0]];
    $reference = $f('external_reference', 'Reference on the slip', 'text', ['max' => 80, 'nullable' => true]);
    $duplicate = ['external_reference', 'This reference is already recorded. Open the earlier record instead.'];
    return [
        'cycle' => ['table' => 'cycles', 'label' => 'Cycle', 'plural' => 'Cycles', 'section' => 'rounds', 'date' => 'starts_on', 'title' => fn ($r) => $r['name'],
            'fields' => [$f('name', 'Name', 'text', ['required' => true, 'max' => 120]), $f('starts_on', 'First sitting', 'date', ['required' => true]), $f('ends_on', 'Last sitting', 'date'), $f('policy_version_id', 'Policy', 'ref:policy'),
                $f('schedule_reference', 'Where the agreed order is recorded', 'text', ['required' => true, 'max' => 300, 'hint' => 'The paper draw happens at the meeting. Only its result is recorded here.']), $evidence, $f('notes', 'Notes', 'textarea', ['max' => 5000])],
            'columns' => ['starts_on', 'ends_on'],
            'lines' => ['members' => ['table' => 'cycle_members', 'fk' => 'cycle_id', 'label' => 'Members and shares in this cycle', 'blank' => 'member_id', 'unique' => 'member_id',
                'fields' => [$f('member_id', 'Member', 'ref:member', ['required' => true]), $f('shares', 'Shares', 'int', ['required' => true, 'min' => 1, 'max' => 100]), $f('share_value', 'Contribution per share', 'money', ['required' => true]), $f('recipient_order', 'Agreed order', 'int', ['min' => 1])]]],
            'submit' => function ($r, &$problems) {
                if (!$r['lines']['members']) {
                    $problems['lines.members'] = 'Add the members of this cycle.';
                }
            }, 'reversible' => false] + $finance,

        'cash_round' => ['table' => 'cash_rounds', 'label' => 'Cash round', 'plural' => 'Cash rounds', 'section' => 'rounds', 'shown' => ['review_flags'], 'filters' => ['cycle_id' => 'cycle', 'meeting_id' => 'meeting'],
            'title' => fn ($r) => "Sitting {$r['sitting_number']}, " . reference_label('meeting', $r['meeting_id'])['label'],
            'fields' => [$f('cycle_id', 'Cycle', 'ref:cycle', ['required' => true]), $f('meeting_id', 'Meeting', 'ref:meeting', ['required' => true]), $f('sitting_number', 'Sitting number in the cycle', 'int', ['required' => true, 'min' => 1]),
                $f('retained_account_id', 'Account holding the savings kept back', 'ref:money_account'), $evidence, $f('explanation', 'Explanation of anything unusual', 'textarea', ['max' => 1000, 'hint' => 'Needed for a single recipient, a repeated recipient, or amounts that differ. Give the resolution that allowed it.'])],
            'columns' => ['cycle_id', 'sitting_number'],
            'lines' => [
                'contributions' => ['table' => 'round_contributions', 'fk' => 'round_id', 'label' => 'Ordinary contributions', 'blank' => 'member_id', 'unique' => 'member_id',
                    'fields' => [$f('member_id', 'Member', 'ref:member', ['required' => true]), $f('expected_amount', 'Expected', 'money', ['required' => true, 'zero' => true]), $f('paid_amount', 'Actually paid', 'money', ['required' => true, 'zero' => true])]],
                'recipients' => ['table' => 'round_recipients', 'fk' => 'round_id', 'label' => 'Recipients', 'blank' => 'member_id', 'unique' => 'member_id',
                    'fields' => [$f('member_id', 'Member', 'ref:member', ['required' => true]), $f('gross_payout', 'Gross payout', 'money', ['required' => true]), $f('retained_savings', 'Savings kept back', 'money', ['zero' => true]), $f('net_payout', 'Net paid', 'money', ['zero' => true]),
                        $f('recipient_ack', 'Recipient signed', 'date', ['past' => true]), $f('treasurer_ack', 'Treasurer signed', 'date', ['past' => true]), $f('chairman_ack', 'Chairman signed', 'date', ['past' => true])]]],
            'check' => function (&$v, &$lines, $old, &$errors) {
                foreach ($lines['recipients'] as $i => &$p) {
                    $net = money_to_cents($p['gross_payout']) - money_to_cents($p['retained_savings']);
                    if ($net < 0 || ($p['net_payout'] !== '0.00' && money_to_cents($p['net_payout']) !== $net)) {
                        $errors['lines.recipients'] = 'Row ' . ($i + 1) . ': gross payout less savings kept back must equal the net paid.';
                    }
                    $p['net_payout'] = cents_to_money(max(0, $net));
                }
                unset($p);
                if ($v['retained_account_id'] === null && money_to_cents(sum_money(array_column($lines['recipients'], 'retained_savings'))) > 0) {
                    $errors['retained_account_id'] = 'Choose where the savings kept back were put.';
                }
                $v['review_flags'] = $errors ? null : json_encode(round_flags($v, $lines, $old ? (int) $old['id'] : null), JSON_UNESCAPED_UNICODE);
            },
            'submit' => submit_round(...), 'approved' => approve_round(...)] + $finance,

        'assessment' => ['table' => 'assessments', 'label' => 'Assessment', 'plural' => 'Assessments', 'section' => 'treasury', 'date' => 'due_date', 'search' => ['t.title'], 'filters' => ['meeting_id' => 'meeting'], 'title' => fn ($r) => $r['title'],
            'fields' => [$f('title', 'Title', 'text', ['required' => true]), $f('assessment_type', 'Kind', 'select', ['required' => true, 'options' => ['meeting' => 'Monthly meeting', 'catch_up' => 'Joining or catch-up', 'other' => 'Other approved obligation']]), $f('meeting_id', 'Meeting', 'ref:meeting'),
                $f('due_date', 'Due', 'date', ['required' => true]), $f('policy_version_id', 'Policy', 'ref:policy'), $f('resolution_id', 'Resolution', 'ref:resolution'), $f('source_rule', 'How the amounts were worked out', 'text', ['required' => true, 'max' => 500]), $evidence],
            'columns' => ['due_date', 'assessment_type'],
            'lines' => ['lines' => ['table' => 'assessment_lines', 'fk' => 'assessment_id', 'label' => 'What each member owes', 'blank' => 'member_id',
                'fields' => [$f('member_id', 'Member', 'ref:member', ['required' => true]), $f('category', 'Category', 'select', ['required' => true, 'options' => array_diff_key(OBLIGATION_CATEGORIES, ['fine' => 1])]), $f('description', 'Description', 'text', ['required' => true]),
                    $f('quantity', 'Times', 'int', ['required' => true, 'min' => 1, 'max' => 500, 'default' => '1']), $f('unit_amount', 'Amount each', 'money', ['required' => true])]]],
            'intro' => 'An assessment says what is owed. It never means that anyone has paid.',
            'submit' => submit_assessment(...), 'approved' => approve_assessment(...)] + $finance,

        'fine' => ['table' => 'fines', 'label' => 'Fine', 'plural' => 'Fines', 'section' => 'treasury', 'filters' => ['member_id' => 'member'], 'title' => fn ($r) => $member($r) . ', UGX ' . show_money($r['amount']), 'scope' => $own("t.member_id = ? AND t.status = 'approved'"),
            'fields' => [$f('member_id', 'Member', 'ref:member', ['required' => true]), $f('meeting_id', 'Meeting', 'ref:meeting', ['required' => true]), $f('amount', 'Amount', 'money', ['required' => true]), $f('reason', 'Reason', 'text', ['required' => true, 'max' => 500]),
                $f('policy_version_id', 'Policy', 'ref:policy'), $f('rate_source', 'Rule that sets the amount', 'text', ['required' => true, 'max' => 300])],
            'columns' => ['meeting_id', 'amount'],
            'intro' => 'A fine is something owed. Record the payment separately as a receipt.',
            'submit' => function ($r, &$problems) {
                if (scalar("SELECT 1 FROM fines WHERE member_id = ? AND meeting_id = ? AND reason = ? AND id <> ? AND status IN ('submitted', 'approved')", [$r['member_id'], $r['meeting_id'], $r['reason'], $r['id']])) {
                    $problems['reason'] = 'This member already has the same fine for this meeting.';
                }
            },
            'approved' => fn ($r) => create_obligation(['member_id' => $r['member_id'], 'meeting_id' => $r['meeting_id'], 'fine_id' => $r['id'], 'policy_version_id' => $r['policy_version_id'], 'category' => 'fine', 'description' => mb_substr('Fine: ' . $r['reason'], 0, 200), 'assessed_amount' => $r['amount'],
                'due_date' => (string) scalar('SELECT meeting_date FROM meetings WHERE id = ?', [$r['meeting_id']]), 'source_rule' => $r['rate_source']])] + $finance,

        'waiver' => ['table' => 'waivers', 'label' => 'Waiver', 'plural' => 'Waivers', 'section' => 'treasury', 'date' => 'effective_date', 'title' => fn ($r) => 'UGX ' . show_money($r['amount']) . ' for ' . reference_label('obligation', $r['obligation_id'])['label'],
            'scope' => $own("t.status = 'approved' AND t.obligation_id IN (SELECT id FROM obligations WHERE member_id = ?)"),
            'fields' => [$f('obligation_id', 'Obligation', 'ref:obligation', ['required' => true]), $f('amount', 'Amount waived', 'money', ['required' => true]), $f('effective_date', 'Date', 'date', ['required' => true]), $f('resolution_id', 'Resolution', 'ref:resolution'), $f('reason', 'Reason', 'text', ['required' => true, 'max' => 500])],
            'columns' => ['effective_date', 'amount'],
            'submit' => function ($r, &$problems) {
                if (money_to_cents($r['amount']) > money_to_cents(open_amount((int) $r['obligation_id']))) {
                    $problems['amount'] = 'Only ' . show_money(open_amount((int) $r['obligation_id'])) . ' is outstanding.';
                }
            }] + $finance,

        'receipt' => ['table' => 'receipts', 'label' => 'Receipt', 'plural' => 'Receipts', 'section' => 'treasury', 'date' => 'received_on', 'number' => ['receipt_no', 'RCT'], 'search' => ['t.receipt_no', 't.external_reference', 't.notes'], 'filters' => ['member_id' => 'member', 'meeting_id' => 'meeting'],
            'title' => fn ($r) => "{$r['receipt_no']}, " . ($member($r) ?: 'the group') . ', UGX ' . show_money($r['amount']),
            'scope' => $own("t.member_id = ? AND t.status IN ('submitted', 'approved', 'reversed')"), 'automatic' => fn ($r) => $r['method'] === 'retained', 'unique' => ['uq_receipt_reference' => $duplicate],
            'fields' => [$f('received_on', 'Date received', 'date', ['required' => true, 'past' => true]), $f('category', 'Kind', 'select', ['required' => true, 'default' => 'member_payment', 'options' => ['member_payment' => 'Payment by a member', 'bank_interest' => 'Bank interest', 'other_income' => 'Other income']]),
                $f('member_id', 'Member', 'ref:member'), $f('amount', 'Amount', 'money', ['required' => true]), $f('method', 'How it was paid', 'select', ['required' => true, 'options' => ['cash' => 'Cash', 'mobile_money' => 'Mobile money', 'bank' => 'Bank deposit', 'retained' => 'Kept from a payout']]),
                $f('account_id', 'Account it went into', 'ref:money_account', ['required' => true]), $reference, $f('meeting_id', 'Meeting', 'ref:meeting'), $evidence, $f('notes', 'Notes', 'text', ['max' => 500])],
            'columns' => ['received_on', 'member_id', 'amount', 'method'],
            'lines' => ['allocations' => ['table' => 'receipt_allocations', 'fk' => 'receipt_id', 'label' => 'What this payment settles', 'blank' => 'obligation_id', 'unique' => 'obligation_id', 'stamp' => true,
                'where' => "status = 'approved' OR (SELECT r.status FROM receipts r WHERE r.id = receipt_id) <> 'approved'",
                'fields' => [$f('obligation_id', 'Obligation', 'ref:obligation', ['required' => true]), $f('amount', 'Amount', 'money', ['required' => true])]]],
            'intro' => 'Record only money that has already been received. Anything not applied to an obligation stays visible as the member\'s credit.',
            'check' => function (&$v, &$lines, $old, &$errors) {
                if ($v['method'] === 'retained') {
                    $errors['method'] = 'Savings kept from a payout are recorded by the cash round, so they are not counted twice.';
                }
                if ($v['category'] === 'member_payment' && $v['member_id'] === null) {
                    $errors['member_id'] = 'Choose the member who paid.';
                }
                if ($v['category'] !== 'member_payment' && $lines['allocations']) {
                    $errors['lines.allocations'] = 'Only member payments settle obligations.';
                }
                check_allocation_rows($v['member_id'], $v['amount'], $lines['allocations'], $errors);
            },
            'submit' => need_evidence(...), 'approved' => approve_receipt(...)] + $finance,

        'allocation' => ['table' => 'receipt_allocations', 'label' => 'Use of credit', 'plural' => 'Use of credit', 'section' => 'treasury', 'base' => "(SELECT r.status FROM receipts r WHERE r.id = t.receipt_id) = 'approved'",
            'title' => fn ($r) => 'UGX ' . show_money($r['amount']) . ' to ' . reference_label('obligation', $r['obligation_id'])['label'], 'unique' => ['uq_allocation' => ['obligation_id', 'This receipt is already applied to this obligation.']],
            'fields' => [$f('receipt_id', 'Receipt with money left', 'ref:receipt', ['required' => true]), $f('obligation_id', 'Obligation', 'ref:obligation', ['required' => true]), $f('amount', 'Amount', 'money', ['required' => true])],
            'columns' => ['receipt_id', 'amount'],
            'intro' => 'Applies money already received to something owed. It is not a new receipt and changes no account balance.',
            'submit' => function ($r, &$problems) {
                $receipt = row('SELECT member_id, status FROM receipts WHERE id = ?', [$r['receipt_id']]);
                if ($receipt['status'] !== 'approved') {
                    $problems['receipt_id'] = 'The receipt is no longer approved.';
                }
                if (money_to_cents($r['amount']) > money_to_cents(unapplied_amount((int) $r['receipt_id']))) {
                    $problems['amount'] = 'Only ' . show_money(unapplied_amount((int) $r['receipt_id'])) . ' of this receipt is left.';
                }
                check_allocation_rows($receipt['member_id'], $r['amount'], [$r], $problems);
            }] + $finance,

        'expense' => ['table' => 'expenses', 'label' => 'Expense', 'plural' => 'Expenses', 'section' => 'treasury', 'date' => 'paid_on', 'number' => ['expense_no', 'EXP'], 'search' => ['t.expense_no', 't.description', 't.payee', 't.external_reference'], 'filters' => ['meeting_id' => 'meeting'],
            'title' => fn ($r) => "{$r['expense_no']}, {$r['description']}, UGX " . show_money($r['amount']), 'unique' => ['uq_expense_reference' => $duplicate],
            'fields' => [$f('paid_on', 'Date paid', 'date', ['required' => true, 'past' => true]), $f('category', 'Category', 'select', ['required' => true, 'options' => ['refreshments' => 'Refreshments', 'bank_charges' => 'Bank charges', 'administration' => 'Administration', 'transport' => 'Transport', 'other' => 'Other']]),
                $f('description', 'Purpose', 'text', ['required' => true, 'max' => 300]), $f('payee', 'Paid to', 'text', ['max' => 120]), $f('amount', 'Amount', 'money', ['required' => true]), $f('account_id', 'Paid from', 'ref:money_account', ['required' => true]), $reference, $f('meeting_id', 'Meeting', 'ref:meeting'), $evidence],
            'columns' => ['paid_on', 'category', 'amount'], 'submit' => need_evidence(...),
            'approved' => function ($r, $actor, &$problems) {
                $debit = purpose_account('expenses', $problems);
                if ($debit !== null) {
                    post_journal($r['paid_on'], 'expense', 'expense', (int) $r['id'], "Expense {$r['expense_no']}", [[$debit, $r['amount'], '0.00', null, $r['category']], [(int) $r['account_id'], '0.00', $r['amount'], null, '']], $actor, $problems);
                }
            }] + $finance,

        'reversal' => ['table' => 'reversals', 'label' => 'Reversal', 'plural' => 'Reversals', 'section' => 'treasury', 'date' => 'reversal_date', 'title' => fn ($r) => $r['entity_label'], 'automatic' => fn () => true, 'reversible' => false, 'internal' => true,
            'fields' => [$f('entity_label', 'Record', 'text'), $f('reversal_date', 'Date', 'date'), $f('reason', 'Reason', 'text')], 'columns' => ['reversal_date', 'reason'],
            'intro' => 'Open an approved record and choose Reverse to ask for one.', 'approved' => approve_reversal(...)] + $finance,
    ];
}

/** Everything about one member's money up to a day. Pending items are kept apart from approved ones. */
function member_statement(array $actor, string $memberPublicId, ?string $from = null, ?string $to = null): array
{
    $member = row('SELECT id, public_id, member_code, full_name FROM members WHERE public_id = ?', [$memberPublicId]);
    if (!$member || (!can($actor, 'finance.view') && (!can($actor, 'own.view') || $member['id'] !== $actor['member_id']))) {
        throw new AppError(404, 'NOT_FOUND', 'This statement does not exist, or you may not see it.');
    }
    $from ??= '1900-01-01';
    $to ??= today();
    $id = $member['id'];
    $obligations = rows("SELECT o.due_date, o.category, o.description, o.source_rule, o.assessed_amount, b.waived_amount, b.paid_amount, b.open_amount FROM obligations o JOIN obligation_balances b ON b.obligation_id = o.id
        WHERE o.member_id = ? AND o.due_date BETWEEN ? AND ? ORDER BY o.due_date, o.id", [$id, $from, $to]);
    $receipts = rows("SELECT r.receipt_no, r.received_on, r.method, r.amount, r.status, IF(r.status = 'approved', r.amount - COALESCE((SELECT SUM(a.amount) FROM receipt_allocations a WHERE a.receipt_id = r.id AND a.status = 'approved'), 0), 0.00) AS unapplied
        FROM receipts r WHERE r.member_id = ? AND r.received_on BETWEEN ? AND ? AND r.status IN ('submitted', 'approved') ORDER BY r.received_on, r.id", [$id, $from, $to]);
    $rounds = rows("SELECT m.meeting_date, c.expected_amount, c.paid_amount, p.gross_payout, p.retained_savings, p.net_payout FROM cash_rounds x JOIN meetings m ON m.id = x.meeting_id
        LEFT JOIN round_contributions c ON c.round_id = x.id AND c.member_id = ? LEFT JOIN round_recipients p ON p.round_id = x.id AND p.member_id = ?
        WHERE x.status = 'approved' AND (c.id IS NOT NULL OR p.id IS NOT NULL) AND m.meeting_date BETWEEN ? AND ? ORDER BY m.meeting_date", [$id, $id, $from, $to]);
    $approved = array_filter($receipts, fn ($r) => $r['status'] === 'approved');
    $categories = [];
    foreach ($obligations as $o) {
        foreach (['assessed_amount', 'waived_amount', 'paid_amount', 'open_amount'] as $k) {
            $categories[$o['category']][$k][] = $o[$k];
        }
    }
    return ['member' => ['id' => $member['public_id'], 'code' => $member['member_code'], 'name' => $member['full_name']], 'from' => $from, 'to' => $to, 'currency' => group_settings()['currency'],
        'obligations' => $obligations, 'receipts' => $receipts, 'cash_rounds' => $rounds,
        'by_category' => array_map(fn ($c) => array_map('sum_money', $c), $categories),
        'totals' => ['assessed' => sum_money(array_column($obligations, 'assessed_amount')), 'waived' => sum_money(array_column($obligations, 'waived_amount')), 'applied' => sum_money(array_column($obligations, 'paid_amount')), 'outstanding' => sum_money(array_column($obligations, 'open_amount')),
            'received' => sum_money(array_column($approved, 'amount')), 'credit' => sum_money(array_column($approved, 'unapplied')), 'waiting_for_approval' => sum_money(array_column(array_diff_key($receipts, $approved), 'amount'))]];
}

/** Obligations for finance officers, or the caller's own. */
function list_obligations(array $actor, array $filters, int $page, int $pageSize = 25): array
{
    $where = 'o.cancelled = 0';
    $params = [];
    if (!can($actor, 'finance.view')) {
        require_permission($actor, 'own.view');
        $where .= ' AND o.member_id = ?';
        $params[] = $actor['member_id'] ?? 0;
    } elseif (($filters['member'] ?? '') !== '') {
        $where .= ' AND o.member_id = ?';
        $params[] = reference_any_id('member', $filters['member']) ?? 0;
    }
    if (!empty($filters['open'])) {
        $where .= ' AND b.open_amount > 0';
    }
    $from = 'FROM obligations o JOIN obligation_balances b ON b.obligation_id = o.id';
    $total = (int) scalar("SELECT COUNT(*) $from WHERE $where", $params);
    $items = array_map(fn ($o) => ['member' => reference_label('member', $o['member_id'])] + array_diff_key($o, ['member_id' => 1]), rows("SELECT o.public_id AS id, o.member_id, o.category, o.description, o.due_date, o.source_rule, o.assessed_amount, b.waived_amount, b.paid_amount, b.open_amount $from WHERE $where ORDER BY o.due_date DESC, o.id DESC LIMIT ? OFFSET ?", [...$params, $pageSize, ($page - 1) * $pageSize]));
    return ['items' => $items, 'total' => $total, 'page' => $page, 'pages' => max(1, (int) ceil($total / $pageSize))];
}
