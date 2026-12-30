<?php
declare(strict_types=1);

/*
 * A report is data: a title, a period and sections of columns and rows. The same data becomes
 * the page, the PDF, the CSV and the Word file, so the figures cannot differ between them.
 */

/** key => [title, permission, inputs, one-line description] */
function report_list(): array
{
    return [
        'member_statement' => ['Member statement', 'own', ['member', 'from', 'to'], 'What one member was assessed, paid and still owes'],
        'member_register' => ['Member register', 'members.view', ['to'], 'Members, status and shares on a day'],
        'membership_history' => ['Membership history', 'members.view', ['from', 'to'], 'Admissions, departures and share changes'],
        'attendance' => ['Attendance', 'governance.view', ['from', 'to'], 'Attendance at approved meetings'],
        'meetings' => ['Meeting history', 'governance.view', ['from', 'to'], 'Meetings and their documents'],
        'actions' => ['Action tracker', 'governance.view', [], 'Open and finished actions'],
        'activities' => ['Activity archive', 'governance.view', ['from', 'to'], 'Visits, orientation and other activities'],
        'cash_rounds' => ['Cash-round register', 'finance.view', ['from', 'to'], 'Contributions and payouts at each sitting'],
        'acknowledgment' => ['Payout acknowledgment sheet', 'finance.view', ['round'], 'A sheet to print and sign for one sitting'],
        'receipts_expenses' => ['Receipts and expenses', 'finance.view', ['from', 'to'], 'Money received and spent, by category'],
        'fines' => ['Fine register', 'finance.view', ['from', 'to'], 'Fines, waivers and payments'],
        'outstanding' => ['Outstanding obligations', 'finance.view', ['to'], 'What members still owe'],
        'treasury' => ['Treasury movements', 'finance.view', ['from', 'to'], 'Opening, movement and closing for each account'],
        'reconciliations' => ['Account reconciliation', 'finance.view', ['to'], 'Which statements agree with the records'],
        'unit_trust' => ['Unit trust history', 'finance.view', ['to'], 'Capital, earnings and value at each statement'],
        'position' => ['Consolidated position', 'finance.view', ['to'], 'What each account held on a day'],
        'executive' => ['Executive summary', 'finance.view', ['from', 'to'], 'One page for review by the executive'],
    ];
}

function reports_for(array $actor): array
{
    return array_filter(report_list(), fn ($r) => $r[1] === 'own' ? can($actor, 'finance.view') || ($actor['member_id'] !== null && can($actor, 'own.view')) : can($actor, $r[1]));
}

function report_section(string $heading, array $columns, array $rows, ?array $totals = null): array
{
    return ['heading' => $heading, 'columns' => array_map(fn ($label, $type) => ['label' => $label, 'type' => $type], array_keys($columns), $columns), 'rows' => array_map('array_values', $rows), 'totals' => $totals === null ? null : array_values($totals)];
}

/** Adds a totals row for the money columns. */
function totalled_section(string $heading, array $columns, array $rows): array
{
    $rows = array_map('array_values', $rows);
    $totals = [];
    foreach (array_values($columns) as $i => $type) {
        $totals[] = $type === 'money' ? sum_money(array_map(fn ($r) => $r[$i] ?? '0', $rows)) : ($i === 0 ? 'Total' : '');
    }
    return report_section($heading, $columns, $rows, $rows ? $totals : null);
}

function build_report(array $actor, string $key, array $input): array
{
    $definition = reports_for($actor)[$key] ?? throw new AppError(403, 'FORBIDDEN', 'Your role does not allow this report.');
    $to = valid_date($input['to'] ?? '') ?? today();
    $from = valid_date($input['from'] ?? '') ?? substr($to, 0, 4) . '-01-01';
    if ($from > $to) {
        throw new ValidationError(['from' => 'The start is after the end.'], 'The start is after the end.');
    }
    $text = fn (string $name) => is_string($input[$name] ?? null) ? $input[$name] : '';
    $period = in_array('from', $definition[2], true) ? show_date($from) . ' to ' . show_date($to) : (in_array('to', $definition[2], true) ? 'As at ' . show_date($to) : 'As at ' . show_date(today()));
    $notes = [];
    switch ($key) {
        case 'member_statement':
            $memberId = can($actor, 'finance.view') && $text('member') !== '' ? $text('member') : (string) scalar('SELECT public_id FROM members WHERE id = ?', [$actor['member_id']]);
            if ($memberId === '') {
                throw new ValidationError(['member' => 'Choose a member.'], 'Choose a member.');
            }
            $s = member_statement($actor, $memberId, $from, $to);
            $title = "Statement for {$s['member']['name']} ({$s['member']['code']})";
            $sections = [
                totalled_section('Obligations due in this period', ['Due' => 'date', 'Category' => 'text', 'Description' => 'text', 'Assessed' => 'money', 'Waived' => 'money', 'Paid' => 'money', 'Outstanding' => 'money'],
                    array_map(fn ($o) => [$o['due_date'], OBLIGATION_CATEGORIES[$o['category']], $o['description'], $o['assessed_amount'], $o['waived_amount'], $o['paid_amount'], $o['open_amount']], $s['obligations'])),
                report_section('Money received', ['Date' => 'date', 'Receipt' => 'text', 'State' => 'text', 'Amount' => 'money', 'Not yet applied' => 'money'], array_map(fn ($r) => [$r['received_on'], $r['receipt_no'], $r['status'] === 'approved' ? 'Approved' : 'Waiting for approval', $r['amount'], $r['unapplied']], $s['receipts']),
                    ['Approved total', '', '', $s['totals']['received'], $s['totals']['credit']]),
                report_section('Cash rounds (not savings)', ['Meeting' => 'date', 'Expected' => 'money', 'Contributed' => 'money', 'Gross payout' => 'money', 'Kept as savings' => 'money', 'Net received' => 'money'], array_map(fn ($r) => array_values($r), $s['cash_rounds'])),
            ];
            $notes[] = 'Payments are shown as applied up to today.';
            break;
        case 'member_register':
            $title = 'Member register';
            $sections = [report_section('Members', ['Code' => 'text', 'Name' => 'text', 'Status' => 'text', 'Shares' => 'number'], array_map(fn ($m) => [$m['member_code'], $m['full_name'], ['prospective' => 'Not a member', 'active' => 'Active', 'former' => 'Former'][$m['member_status']], $m['shares']], members_on($to)),
                ['Active', count(members_on($to, 'active')) . ' members', '', array_sum(array_column(members_on($to, 'active'), 'shares'))])];
            break;
        case 'membership_history':
            $title = 'Membership history';
            $sections = [report_section('Changes', ['Date' => 'date', 'Member' => 'text', 'Change' => 'text', 'Shares' => 'number', 'Resolution' => 'text', 'Reason' => 'text'], rows("SELECT c.effective_date, m.full_name, CASE c.change_type WHEN 'admit' THEN 'Admitted' WHEN 'leave' THEN 'Left' ELSE 'Shares changed' END, s.shares, COALESCE(r.title, ''), c.reason
                FROM membership_changes c JOIN members m ON m.id = c.member_id JOIN share_history s ON s.change_id = c.id LEFT JOIN resolutions r ON r.id = c.resolution_id WHERE c.status = 'approved' AND c.effective_date BETWEEN ? AND ? ORDER BY c.effective_date, m.full_name", [$from, $to]))];
            break;
        case 'attendance':
            $title = 'Attendance';
            $sections = [report_section('By member', ['Member' => 'text', 'Present' => 'number', 'Late' => 'number', 'Absent' => 'number', 'Apology' => 'number'], rows("SELECT m.full_name, SUM(a.attendance_status = 'present'), SUM(a.attendance_status = 'late'), SUM(a.attendance_status = 'absent'), SUM(a.attendance_status = 'apology')
                FROM attendance a JOIN members m ON m.id = a.member_id JOIN meetings g ON g.id = a.meeting_id WHERE g.status = 'approved' AND g.meeting_date BETWEEN ? AND ? GROUP BY m.id, m.full_name ORDER BY m.full_name", [$from, $to])),
                report_section('Late, absent and apologies', ['Meeting' => 'date', 'Member' => 'text', 'Attendance' => 'text', 'Arrived' => 'text', 'Accepted exception' => 'text'], rows("SELECT g.meeting_date, m.full_name, CONCAT(UPPER(LEFT(a.attendance_status, 1)), SUBSTRING(a.attendance_status, 2)), COALESCE(TIME_FORMAT(a.arrival_time, '%H:%i'), ''), a.exception_reason
                FROM attendance a JOIN members m ON m.id = a.member_id JOIN meetings g ON g.id = a.meeting_id WHERE g.status = 'approved' AND a.attendance_status IN ('late', 'absent', 'apology') AND g.meeting_date BETWEEN ? AND ? ORDER BY g.meeting_date, m.full_name", [$from, $to]))];
            break;
        case 'meetings':
            $title = 'Meeting history';
            $sections = [report_section('Meetings', ['Date' => 'date', 'Code' => 'text', 'State' => 'text', 'Venue' => 'text', 'Record' => 'text', 'Minutes' => 'text', 'Resolutions' => 'number'], rows("SELECT g.meeting_date, g.meeting_code, CONCAT(UPPER(LEFT(g.state, 1)), SUBSTRING(g.state, 2)), g.venue, CONCAT(UPPER(LEFT(g.status, 1)), SUBSTRING(g.status, 2)),
                IF(EXISTS (SELECT 1 FROM minutes x WHERE x.meeting_id = g.id AND x.status = 'approved'), 'Approved', 'Not approved'), (SELECT COUNT(*) FROM resolutions r WHERE r.meeting_id = g.id AND r.status = 'approved') FROM meetings g WHERE g.meeting_date BETWEEN ? AND ? ORDER BY g.meeting_date", [$from, $to])),
                report_section('Approved resolutions', ['Effective' => 'date', 'Title' => 'text', 'Outcome' => 'text', 'Wording' => 'text'], rows("SELECT effective_date, title, IF(decision = 'passed', 'Passed', IF(decision = 'deferred', 'Deferred', 'Not passed')), approved_text FROM resolutions WHERE status = 'approved' AND effective_date BETWEEN ? AND ? ORDER BY effective_date", [$from, $to]))];
            break;
        case 'actions':
            $title = 'Action tracker';
            $sections = [report_section('Actions', ['Due' => 'date', 'Action' => 'text', 'Who' => 'text', 'State' => 'text', 'Completion' => 'text'], rows("SELECT a.due_date, a.description, COALESCE(u.name, ''), IF(a.state = 'open' AND a.due_date < ?, 'Overdue', CONCAT(UPPER(LEFT(a.state, 1)), SUBSTRING(a.state, 2))), a.completion_note FROM action_items a LEFT JOIN users u ON u.id = a.assigned_user_id ORDER BY FIELD(a.state, 'open', 'done', 'cancelled'), a.due_date IS NULL, a.due_date", [today()]))];
            break;
        case 'activities':
            $title = 'Activity archive';
            $sections = [report_section('Activities', ['Date' => 'date', 'Title' => 'text', 'Kind' => 'text', 'Location' => 'text', 'Participants' => 'number'], rows("SELECT t.activity_date, t.title, t.activity_type, t.location, (SELECT COUNT(*) FROM activity_participants p WHERE p.activity_id = t.id) FROM activities t WHERE t.activity_date BETWEEN ? AND ? ORDER BY t.activity_date", [$from, $to]))];
            break;
        case 'cash_rounds':
            $title = 'Cash-round register';
            $where = "x.status = 'approved' AND g.meeting_date BETWEEN ? AND ?";
            $sections = [totalled_section('Sittings', ['Meeting' => 'date', 'Cycle' => 'text', 'Sitting' => 'number', 'Contributed' => 'money', 'Gross payout' => 'money', 'Kept as savings' => 'money', 'Net paid' => 'money'], rows("SELECT g.meeting_date, c.name, x.sitting_number, (SELECT COALESCE(SUM(paid_amount), 0.00) FROM round_contributions WHERE round_id = x.id),
                (SELECT COALESCE(SUM(gross_payout), 0.00) FROM round_recipients WHERE round_id = x.id), (SELECT COALESCE(SUM(retained_savings), 0.00) FROM round_recipients WHERE round_id = x.id), (SELECT COALESCE(SUM(net_payout), 0.00) FROM round_recipients WHERE round_id = x.id)
                FROM cash_rounds x JOIN meetings g ON g.id = x.meeting_id JOIN cycles c ON c.id = x.cycle_id WHERE $where ORDER BY g.meeting_date", [$from, $to])),
                totalled_section('Recipients', ['Meeting' => 'date', 'Member' => 'text', 'Gross payout' => 'money', 'Kept as savings' => 'money', 'Net paid' => 'money', 'Signed' => 'text'], rows("SELECT g.meeting_date, m.full_name, p.gross_payout, p.retained_savings, p.net_payout, IF(p.recipient_ack IS NULL OR p.treasurer_ack IS NULL OR p.chairman_ack IS NULL, 'Incomplete', 'All three')
                FROM round_recipients p JOIN cash_rounds x ON x.id = p.round_id JOIN meetings g ON g.id = x.meeting_id JOIN members m ON m.id = p.member_id WHERE $where ORDER BY g.meeting_date, p.id", [$from, $to])),
                report_section('Sittings with an explanation', ['Meeting' => 'date', 'What was unusual' => 'text', 'Explanation' => 'text'], array_map(fn ($r) => [$r['meeting_date'], implode(' ', json_decode($r['review_flags'] ?? '[]', true)), $r['explanation']], rows("SELECT g.meeting_date, x.review_flags, x.explanation FROM cash_rounds x JOIN meetings g ON g.id = x.meeting_id WHERE $where AND x.explanation <> '' ORDER BY g.meeting_date", [$from, $to])))];
            $notes[] = 'Cash-round amounts pass between members. They are turnover, not savings, income or money held by the group. Only the "kept as savings" column became group money.';
            break;
        case 'acknowledgment':
            if ($text('round') === '') {
                throw new ValidationError(['round' => 'Choose a cash round.'], 'Choose a cash round.');
            }
            $round = load_record($actor, 'cash_round', $text('round'));
            $title = 'Payout acknowledgment: ' . record_title('cash_round', $round);
            $sections = [totalled_section('I confirm that I received the net amount shown', ['Recipient' => 'text', 'Gross payout' => 'money', 'Kept as savings' => 'money', 'Net paid' => 'money', 'Signature and date' => 'text'], array_map(fn ($p) => [reference_label('member', $p['member_id'])['label'], $p['gross_payout'], $p['retained_savings'], $p['net_payout'], ''], $round['lines']['recipients'])),
                report_section('Officers', ['Office' => 'text', 'Name' => 'text', 'Signature and date' => 'text'], [['Treasurer', '', ''], ['Chairman', '', '']])];
            $notes[] = 'Record state: ' . STATUS_LABELS[$round['status']] . '. Scan the signed sheet and attach it as evidence.';
            break;
        case 'receipts_expenses':
            $title = 'Receipts and expenses';
            $applied = rows("SELECT o.category, SUM(a.amount) FROM receipt_allocations a JOIN receipts r ON r.id = a.receipt_id AND r.status = 'approved' JOIN obligations o ON o.id = a.obligation_id WHERE a.status = 'approved' AND r.received_on BETWEEN ? AND ? GROUP BY o.category", [$from, $to]);
            $received = array_map(fn ($r) => [OBLIGATION_CATEGORIES[$r['category']], $r['SUM(a.amount)']], $applied);
            $member = (string) scalar("SELECT COALESCE(SUM(amount), 0.00) FROM receipts WHERE status = 'approved' AND category = 'member_payment' AND received_on BETWEEN ? AND ?", [$from, $to]);
            $received[] = ['Member payments not yet applied', cents_to_money(money_to_cents($member) - money_to_cents(sum_money(array_column($received, 1))))];
            foreach (['bank_interest' => 'Bank interest', 'other_income' => 'Other income'] as $category => $label) {
                $received[] = [$label, (string) scalar("SELECT COALESCE(SUM(amount), 0.00) FROM receipts WHERE status = 'approved' AND category = ? AND received_on BETWEEN ? AND ?", [$category, $from, $to])];
            }
            $spent = rows("SELECT category, SUM(amount) AS total FROM expenses WHERE status = 'approved' AND paid_on BETWEEN ? AND ? GROUP BY category", [$from, $to]);
            $labels = array_column(record_type('expense')['fields'], null, 'name')['category']['options'];
            $sections = [totalled_section('Received, by what it settled', ['Category' => 'text', 'Amount' => 'money'], $received), totalled_section('Spent', ['Category' => 'text', 'Amount' => 'money'], array_map(fn ($r) => [$labels[$r['category']], $r['total']], $spent)),
                totalled_section('Receipts', ['Date' => 'date', 'Receipt' => 'text', 'From' => 'text', 'Account' => 'text', 'Amount' => 'money'], rows("SELECT r.received_on, r.receipt_no, COALESCE(m.full_name, 'The group'), a.name, r.amount FROM receipts r LEFT JOIN members m ON m.id = r.member_id JOIN accounts a ON a.id = r.account_id WHERE r.status = 'approved' AND r.received_on BETWEEN ? AND ? ORDER BY r.received_on, r.id", [$from, $to])),
                totalled_section('Expenses', ['Date' => 'date', 'Number' => 'text', 'Purpose' => 'text', 'Paid from' => 'text', 'Amount' => 'money'], rows("SELECT e.paid_on, e.expense_no, e.description, a.name, e.amount FROM expenses e JOIN accounts a ON a.id = e.account_id WHERE e.status = 'approved' AND e.paid_on BETWEEN ? AND ? ORDER BY e.paid_on, e.id", [$from, $to]))];
            $notes[] = 'These are flows during the period, not balances. Transfers between accounts and cash-round turnover are not included.';
            break;
        case 'fines':
            $title = 'Fine register';
            $sections = [totalled_section('Fines', ['Meeting' => 'date', 'Member' => 'text', 'Reason' => 'text', 'Assessed' => 'money', 'Waived' => 'money', 'Paid' => 'money', 'Outstanding' => 'money'], rows("SELECT g.meeting_date, m.full_name, f.reason, b.assessed_amount, b.waived_amount, b.paid_amount, b.open_amount FROM fines f JOIN obligations o ON o.fine_id = f.id JOIN obligation_balances b ON b.obligation_id = o.id
                JOIN members m ON m.id = f.member_id JOIN meetings g ON g.id = f.meeting_id WHERE f.status = 'approved' AND g.meeting_date BETWEEN ? AND ? ORDER BY g.meeting_date, m.full_name", [$from, $to]))];
            break;
        case 'outstanding':
            $title = 'Outstanding obligations';
            $sections = [totalled_section('Still owed', ['Member' => 'text', 'Due' => 'date', 'Category' => 'text', 'Description' => 'text', 'Outstanding' => 'money'], array_map(fn ($r) => [$r['full_name'], $r['due_date'], OBLIGATION_CATEGORIES[$r['category']], $r['description'], $r['open_amount']],
                rows('SELECT m.full_name, o.due_date, o.category, o.description, b.open_amount FROM obligations o JOIN obligation_balances b ON b.obligation_id = o.id JOIN members m ON m.id = o.member_id WHERE b.open_amount > 0 AND o.due_date <= ? ORDER BY m.full_name, o.due_date', [$to]))),
                totalled_section('Credit held for members', ['Member' => 'text', 'Not yet applied' => 'money'], rows("SELECT m.full_name, SUM(r.amount - COALESCE((SELECT SUM(a.amount) FROM receipt_allocations a WHERE a.receipt_id = r.id AND a.status = 'approved'), 0)) AS credit FROM receipts r JOIN members m ON m.id = r.member_id WHERE r.status = 'approved' AND r.received_on <= ? GROUP BY m.id, m.full_name HAVING credit > 0 ORDER BY m.full_name", [$to]))];
            $notes[] = 'Obligations are amounts owed. They are never counted as money held. Payments are shown as applied up to today.';
            break;
        case 'treasury':
            $title = 'Treasury movements';
            $before = (new DateTimeImmutable($from))->modify('-1 day')->format('Y-m-d');
            $movement = [];
            foreach (rows("SELECT id, name FROM accounts WHERE status = 'approved' AND class = 'asset' ORDER BY code") as $a) {
                $sum = fn (string $side, string $kinds) => (string) scalar("SELECT COALESCE(SUM(l.$side), 0.00) FROM journal_lines l JOIN journal_entries e ON e.id = l.journal_entry_id WHERE l.account_id = ? AND e.business_date BETWEEN ? AND ? AND e.source_type $kinds 'transfer'", [$a['id'], $from, $to]);
                $movement[] = [$a['name'], ledger_balance($a['id'], $before), $sum('debit', '<>'), $sum('credit', '<>'), $sum('debit', '='), $sum('credit', '='), ledger_balance($a['id'], $to)];
            }
            $sections = [totalled_section('Accounts', ['Account' => 'text', 'Opening' => 'money', 'In' => 'money', 'Out' => 'money', 'Transfers in' => 'money', 'Transfers out' => 'money', 'Closing' => 'money'], $movement),
                report_section('Journal', ['Date' => 'date', 'Entry' => 'text', 'Description' => 'text', 'Amount' => 'money'], rows('SELECT business_date, journal_no, description, total FROM journal_entries WHERE business_date BETWEEN ? AND ? ORDER BY business_date, id', [$from, $to]))];
            $notes[] = 'From posted records. Unit trust growth appears only in the unit trust history and the consolidated position, because it is a valuation and not a deposit.';
            break;
        case 'reconciliations':
            $title = 'Account reconciliation';
            $sections = [report_section('Statements', ['Account' => 'text', 'From' => 'date', 'To' => 'date', 'Closing' => 'money', 'Source' => 'text', 'Records at that date' => 'money', 'State' => 'text'], array_map(fn ($r) => [$r['name'], $r['statement_from'], $r['statement_to'], $r['closing_value'], SOURCE_QUALITY[$r['source_quality']], ledger_balance($r['account_id'], $r['statement_to']), $r['reconciled'] ? 'Reconciled' : 'Not reconciled'],
                rows("SELECT a.name, s.*, EXISTS (SELECT 1 FROM reconciliations r WHERE r.statement_id = s.id AND r.status = 'approved') AS reconciled FROM statements s JOIN accounts a ON a.id = s.account_id WHERE s.status = 'approved' AND s.statement_to <= ? ORDER BY a.code, s.statement_to", [$to])))];
            $notes[] = 'A reconciled account can still differ from its statement by items in transit, which are listed in the reconciliation itself.';
            break;
        case 'unit_trust':
            $title = 'Unit trust history';
            $sections = [report_section('Statements', ['Account' => 'text', 'Date' => 'date', 'Capital' => 'money', 'Net earnings' => 'money', 'Closing value' => 'money', 'Source' => 'text'], array_map(fn ($r) => [$r['name'], $r['valuation_date'], $r['capital'], $r['earnings'], $r['closing_value'], SOURCE_QUALITY[$r['source_quality']]],
                rows("SELECT a.name, v.* FROM valuations v JOIN accounts a ON a.id = v.account_id WHERE v.status = 'approved' AND v.valuation_date <= ? ORDER BY a.code, v.valuation_date", [$to])))];
            $notes[] = 'Each row is a separate snapshot. Rows are never added together. Past earnings say nothing about the future.';
            break;
        case 'position':
            $title = 'Consolidated position';
            $sections = position_sections(consolidated_position($actor, $to));
            $notes[] = 'One balance per account. Collections, cash-round turnover and earlier valuations are not added.';
            break;
        case 'executive':
            $title = 'Executive summary';
            $position = consolidated_position($actor, $to);
            $active = members_on($to, 'active');
            $value = fn (string $sql) => (string) scalar($sql, [$from, $to]);
            $sections = [
                report_section('Group', ['Item' => 'text', 'Value' => 'text'], [['Active members', (string) count($active)], ['Shares', (string) array_sum(array_column($active, 'shares'))], ['Approved meetings held', $value("SELECT COUNT(*) FROM meetings WHERE status = 'approved' AND state = 'held' AND meeting_date BETWEEN ? AND ?")],
                    ['Open actions', (string) scalar("SELECT COUNT(*) FROM action_items WHERE state = 'open'")]]),
                report_section('Money during the period', ['Item' => 'text', 'Amount' => 'money'], [['Received from members', $value("SELECT COALESCE(SUM(amount), 0.00) FROM receipts WHERE status = 'approved' AND category = 'member_payment' AND received_on BETWEEN ? AND ?")], ['Interest and other income', $value("SELECT COALESCE(SUM(amount), 0.00) FROM receipts WHERE status = 'approved' AND category <> 'member_payment' AND received_on BETWEEN ? AND ?")],
                    ['Spent', $value("SELECT COALESCE(SUM(amount), 0.00) FROM expenses WHERE status = 'approved' AND paid_on BETWEEN ? AND ?")], ['Cash-round turnover (not group money)', $value("SELECT COALESCE(SUM(p.gross_payout), 0.00) FROM round_recipients p JOIN cash_rounds x ON x.id = p.round_id JOIN meetings g ON g.id = x.meeting_id WHERE x.status = 'approved' AND g.meeting_date BETWEEN ? AND ?")]]),
                ...position_sections($position),
                report_section('Owed', ['Item' => 'text', 'Amount' => 'money'], [['Owed by members', (string) scalar('SELECT COALESCE(SUM(b.open_amount), 0.00) FROM obligations o JOIN obligation_balances b ON b.obligation_id = o.id WHERE o.due_date <= ?', [$to])]]),
                report_section('Approval', ['Office' => 'text', 'Name' => 'text', 'Signature and date' => 'text'], [['Chairman', '', ''], ['Treasurer', '', ''], ['Secretary', '', '']])];
            break;
    }
    $notes = array_merge($notes, report_warnings($actor, $definition[1], $from, $to));
    return ['key' => $key, 'title' => $title, 'group' => group_settings()['group_name'], 'period' => $period, 'currency' => group_settings()['currency'], 'sections' => $sections, 'notes' => $notes, 'generated_at' => iso_utc(utc_now()), 'generated_by' => $actor['name']];
}

function position_sections(array $p): array
{
    return [report_section('Money held, account by account', ['Account' => 'text', 'As at' => 'date', 'Balance' => 'money', 'Source' => 'text', 'Checked' => 'text', 'Note' => 'text'],
        array_map(fn ($a) => [$a['name'], $a['as_of'], $a['balance'], $a['source'] === 'statement' ? SOURCE_QUALITY[$a['source_quality']] . ' statement' : 'Group records', $a['verified'] ? 'Verified' : 'Not verified', $a['note']], $p['accounts'])),
        report_section('Totals', ['Item' => 'text', 'Amount' => 'money'], [['Verified against official statements', $p['verified_total']], ['Identified but not verified', $p['unverified_total']]], ['Identified funds', $p['identified_total']])];
}

function report_warnings(array $actor, string $permission, string $from, string $to): array
{
    $notes = ['Approved records only, except where a state is shown.'];
    if ($permission === 'finance.view') {
        $waiting = 0;
        foreach (['receipts' => 'received_on', 'expenses' => 'paid_on', 'transfers' => 'sent_on', 'manual_journals' => 'business_date'] as $table => $date) {
            $waiting += (int) scalar("SELECT COUNT(*) FROM $table WHERE status IN ('draft', 'submitted', 'rejected') AND $date <= ?", [$to]);
        }
        if ($waiting) {
            $notes[] = "$waiting financial record" . ($waiting === 1 ? ' is' : 's are') . ' not approved yet and not included.';
        }
        $open = array_filter(consolidated_position($actor, $to)['accounts'], fn ($a) => !$a['verified']);
        if ($open) {
            $notes[] = 'Not verified against an official statement: ' . implode(', ', array_column($open, 'name')) . '.';
        }
    }
    return $notes;
}

// ---------------------------------------------------------------- output

function report_cell(mixed $value, string $type): string
{
    return match (true) {
        $value === null, $value === '' => '', $type === 'money' && preg_match('/^-?\d+(\.\d+)?$/', (string) $value) === 1 => show_money((string) $value), $type === 'date' && valid_date($value) !== null => show_date($value), default => (string) $value,
    };
}

function report_tables_html(array $report): string
{
    $html = '';
    foreach ($report['sections'] as $s) {
        $html .= '<h2>' . e($s['heading']) . '</h2>';
        if (!$s['rows']) {
            $html .= '<p>Nothing recorded for this period.</p>';
            continue;
        }
        $cell = fn (string $tag, mixed $value, string $type) => "<$tag" . (in_array($type, ['money', 'number'], true) ? ' class="number"' : '') . '>' . e(report_cell($value, $type)) . "</$tag>";
        $html .= '<div class="table-wrap"><table><thead><tr>';
        foreach ($s['columns'] as $c) {
            $html .= '<th scope="col"' . (in_array($c['type'], ['money', 'number'], true) ? ' class="number"' : '') . '>' . e($c['label'] . ($c['type'] === 'money' ? " ({$report['currency']})" : '')) . '</th>';
        }
        $html .= '</tr></thead><tbody>';
        foreach ($s['rows'] as $r) {
            $html .= '<tr>';
            foreach ($s['columns'] as $i => $c) {
                $html .= $cell('td', $r[$i], $c['type']);
            }
            $html .= '</tr>';
        }
        if ($s['totals']) {
            $html .= '<tr class="total">';
            foreach ($s['columns'] as $i => $c) {
                $html .= $cell('td', $s['totals'][$i], $c['type']);
            }
            $html .= '</tr>';
        }
        $html .= '</tbody></table></div>';
    }
    return $html;
}

function report_csv(array $report): string
{
    $out = fopen('php://temp', 'r+');
    // A leading apostrophe stops spreadsheet programs from running text as a formula.
    $safe = fn (mixed $v, string $type) => in_array($type, ['money', 'number', 'date'], true) || !preg_match('/^[=+\-@\t\r]/', (string) $v) ? (string) $v : "'$v";
    $put = fn (array $cells) => fputcsv($out, $cells, ',', '"', '', "\r\n");
    $put([$safe($report['group'], 'text'), $safe($report['title'], 'text'), $report['period'], $report['currency']]);
    foreach ($report['sections'] as $s) {
        $put([]);
        $put([$s['heading']]);
        $put(array_column($s['columns'], 'label'));
        foreach ([...$s['rows'], ...($s['totals'] ? [$s['totals']] : [])] as $r) {
            $put(array_map(fn ($c, $i) => $safe($r[$i], preg_match('/^-?[\d.]*$/', (string) $r[$i]) || $c['type'] === 'date' ? $c['type'] : 'text'), $s['columns'], array_keys($s['columns'])));
        }
    }
    $put([]);
    foreach ([...$report['notes'], 'Generated ' . local_time(utc_now()) . " by {$report['generated_by']}"] as $note) {
        $put([$safe($note, 'text')]);
    }
    rewind($out);
    return "\xEF\xBB\xBF" . stream_get_contents($out);
}

function report_pdf(array $report): string
{
    require_once UGG_ROOT . '/vendor/autoload.php';
    ini_set('memory_limit', '512M');
    $temp = realpath(UGG_STORAGE) . '/temp';
    $options = new Dompdf\Options(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isJavascriptEnabled' => false, 'defaultFont' => 'DejaVu Sans', 'tempDir' => $temp, 'fontCache' => $temp, 'fontDir' => $temp, 'chroot' => $temp, 'defaultPaperSize' => 'a4']);
    $pdf = new Dompdf\Dompdf($options);
    $wide = max(array_map(fn ($s) => count($s['columns']), $report['sections'])) > 6;
    $css = '@page{margin:16mm 12mm 18mm}body{font-size:8.5pt;color:#1c2621}h1{font-size:15pt;margin:0;color:#12402b}h2{font-size:10.5pt;margin:12pt 0 4pt;color:#12402b}.mark{background:#12402b;color:#d9b55b;font-weight:bold;font-size:12pt;padding:5pt 7pt}'
        . 'table{width:100%;border-collapse:collapse}th,td{border:.5pt solid #7d8a82;padding:3pt 4pt;text-align:left;vertical-align:top}thead{display:table-header-group}tr{page-break-inside:avoid}th{background:#e8f1ec}.number{text-align:right;white-space:nowrap}.total td{font-weight:bold;background:#fbf3dd}.head td{border:0;padding:0 8pt 6pt 0}.notes{font-size:8pt;color:#444;margin-top:10pt;border-top:1pt solid #d9b55b;padding-top:4pt}';
    $html = "<html><head><meta charset=\"utf-8\"><style>$css</style></head><body><table class=\"head\"><tr><td style=\"width:40pt\"><span class=\"mark\">UGG</span></td><td><h1>" . e($report['title']) . '</h1>' . e("{$report['group']}. {$report['period']}. Amounts in {$report['currency']}.") . '</td></tr></table>'
        . str_replace(['<div class="table-wrap">', '</div>'], '', report_tables_html($report)) . '<div class="notes">' . implode('<br>', array_map('e', $report['notes'])) . '</div></body></html>';
    $pdf->setPaper('a4', $wide ? 'landscape' : 'portrait');
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->render();
    $canvas = $pdf->getCanvas();
    $font = $pdf->getFontMetrics()->getFont('DejaVu Sans');
    $canvas->page_text(34, $canvas->get_height() - 32, 'Private to the group. Generated ' . local_time(utc_now()) . ' by ' . str_replace(['{', '}'], '', $report['generated_by']) . '.   Page {PAGE_NUM} of {PAGE_COUNT}', $font, 7, [0.3, 0.3, 0.3]);
    return (string) $pdf->output();
}

function report_docx(array $report): string
{
    require_once UGG_ROOT . '/vendor/autoload.php';
    PhpOffice\PhpWord\Settings::setOutputEscapingEnabled(true);
    PhpOffice\PhpWord\Settings::setTempDir(UGG_STORAGE . '/temp');
    $word = new PhpOffice\PhpWord\PhpWord();
    $word->setDefaultFontName('Arial');
    $word->setDefaultFontSize(9);
    $wide = max(array_map(fn ($s) => count($s['columns']), $report['sections'])) > 6;
    $section = $word->addSection(['paperSize' => 'A4', 'orientation' => $wide ? 'landscape' : 'portrait', 'marginLeft' => 800, 'marginRight' => 800]);
    $section->addFooter()->addPreserveText('Private to the group. Page {PAGE} of {NUMPAGES}', ['size' => 8]);
    $section->addText('UGG  ' . $report['title'], ['bold' => true, 'size' => 15, 'color' => '12402B']);
    $section->addText("{$report['group']}. {$report['period']}. Amounts in {$report['currency']}.");
    foreach ($report['sections'] as $s) {
        $section->addText($s['heading'], ['bold' => true, 'size' => 11, 'color' => '12402B'], ['spaceBefore' => 200, 'keepNext' => true]);
        if (!$s['rows']) {
            $section->addText('Nothing recorded for this period.');
            continue;
        }
        $table = $section->addTable(['borderSize' => 4, 'borderColor' => '7D8A82', 'cellMargin' => 70, 'unit' => 'pct', 'width' => 5000]);
        $write = function (array $cells, array $font, ?string $fill, bool $header = false) use ($table, $s, $wide) {
            $table->addRow(null, ['tblHeader' => $header, 'cantSplit' => true]);
            foreach ($cells as $i => $cell) {
                $table->addCell((int) (($wide ? 15200 : 10300) / count($cells)), $fill ? ['bgColor' => $fill] : [])->addText($cell, $font, in_array($s['columns'][$i]['type'], ['money', 'number'], true) ? ['alignment' => 'right'] : []);
            }
        };
        $format = fn (array $r) => array_map(fn ($c, $i) => report_cell($r[$i], $c['type']), $s['columns'], array_keys($s['columns']));
        $write(array_column($s['columns'], 'label'), ['bold' => true], 'E8F1EC', true);
        foreach ($s['rows'] as $r) {
            $write($format($r), [], null);
        }
        if ($s['totals']) {
            $write($format($s['totals']), ['bold' => true], 'FBF3DD');
        }
    }
    foreach ([...$report['notes'], 'Generated ' . local_time(utc_now()) . " by {$report['generated_by']}."] as $note) {
        $section->addText($note, ['size' => 8, 'color' => '444444']);
    }
    $path = tempnam(UGG_STORAGE . '/temp', 'docx');
    try {
        PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save($path);
        return (string) file_get_contents($path);
    } finally {
        @unlink($path);
    }
}

/** @return array{0:string,1:string,2:string} content, MIME type, file name */
function export_report(array $actor, string $key, array $input, string $format): array
{
    $report = build_report($actor, $key, $input);
    [$content, $mime] = match ($format) {
        'csv' => [report_csv($report), 'text/csv; charset=utf-8'], 'pdf' => [report_pdf($report), 'application/pdf'], 'docx' => [report_docx($report), STORED_MIME['docx']],
        default => throw new AppError(400, 'INVALID_REQUEST', 'Choose PDF, CSV or DOCX.'),
    };
    audit('report.exported', 'report', $key, ['format' => $format, 'period' => $report['period']], (int) $actor['id']);
    return [$content, $mime, 'ugg-' . str_replace('_', '-', $key) . '-' . today() . ".$format"];
}
