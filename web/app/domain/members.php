<?php
declare(strict_types=1);

/** SQL for a member's status and shares on a day, worked out from the approved history. Each takes the day once. */
const MEMBER_STATUS_SQL = "COALESCE((SELECT h.new_status FROM member_status_history h WHERE h.member_id = t.id AND h.effective_date <= ? ORDER BY h.effective_date DESC LIMIT 1), 'prospective')";
const MEMBER_SHARES_SQL = 'COALESCE((SELECT s.shares FROM share_history s WHERE s.member_id = t.id AND s.effective_from <= ? ORDER BY s.effective_from DESC LIMIT 1), 0)';

/** @return list<array> members with status and shares on the given day */
function members_on(string $day, ?string $status = null): array
{
    $all = rows('SELECT t.id, t.public_id, t.member_code, t.full_name, ' . MEMBER_STATUS_SQL . ' AS member_status, ' . MEMBER_SHARES_SQL . ' AS shares FROM members t ORDER BY t.full_name, t.id', [$day, $day]);
    return $status === null ? $all : array_values(array_filter($all, fn ($m) => $m['member_status'] === $status));
}

function member_on(int $memberId, string $day): array
{
    return row('SELECT t.id, ' . MEMBER_STATUS_SQL . ' AS member_status, ' . MEMBER_SHARES_SQL . ' AS shares FROM members t WHERE t.id = ?', [$day, $day, $memberId]);
}

/** The approved policy in force on a day, or null. */
function policy_on(string $day): ?array
{
    return row("SELECT * FROM policy_versions WHERE status = 'approved' AND effective_from <= ? ORDER BY effective_from DESC LIMIT 1", [$day]);
}

function check_membership_change(array $r, array &$problems): void
{
    $now = member_on((int) $r['member_id'], $r['effective_date']);
    $later = scalar('SELECT MAX(d) FROM (SELECT effective_date AS d FROM member_status_history WHERE member_id = ? UNION ALL SELECT effective_from FROM share_history WHERE member_id = ?) x', [$r['member_id'], $r['member_id']]);
    if ($later !== null && $later >= $r['effective_date']) {
        $problems['effective_date'] = "This member already has a change on $later. A new change must be later.";
    }
    if ($r['change_type'] === 'admit' && $now['member_status'] === 'active') {
        $problems['change_type'] = 'This person is already an active member on that date.';
    }
    if ($r['change_type'] !== 'admit' && $now['member_status'] !== 'active') {
        $problems['change_type'] = 'This person is not an active member on that date.';
    }
}

function apply_membership_change(array $r, array $actor, array &$problems): void
{
    $now = member_on((int) $r['member_id'], $r['effective_date']);
    if ($r['change_type'] !== 'shares') {
        q('INSERT INTO member_status_history (member_id, change_id, resolution_id, previous_status, new_status, effective_date) VALUES (?, ?, ?, ?, ?, ?)',
            [$r['member_id'], $r['id'], $r['resolution_id'], $now['member_status'], $r['change_type'] === 'admit' ? 'active' : 'former', $r['effective_date']]);
    }
    q('INSERT INTO share_history (member_id, change_id, resolution_id, shares, effective_from) VALUES (?, ?, ?, ?, ?)',
        [$r['member_id'], $r['id'], $r['resolution_id'], $r['change_type'] === 'leave' ? 0 : $r['shares'], $r['effective_date']]);
}

function member_history(int $memberId): array
{
    return rows("SELECT c.effective_date, c.change_type, s.shares, c.reason, r.title AS resolution FROM membership_changes c
        JOIN share_history s ON s.change_id = c.id LEFT JOIN resolutions r ON r.id = c.resolution_id WHERE c.member_id = ? AND c.status = 'approved' ORDER BY c.effective_date", [$memberId]);
}

/** Late arrivals at approved meetings with no fine recorded and no accepted exception. */
function fine_suggestions(): array
{
    $found = rows("SELECT m.public_id AS meeting, m.meeting_date, m.meeting_code, p.public_id AS member, p.full_name, a.arrival_time FROM attendance a
        JOIN meetings m ON m.id = a.meeting_id AND m.status = 'approved' AND m.state = 'held' JOIN members p ON p.id = a.member_id
        WHERE a.attendance_status = 'late' AND a.exception_reason = ''
          AND NOT EXISTS (SELECT 1 FROM fines f WHERE f.member_id = a.member_id AND f.meeting_id = a.meeting_id AND f.status <> 'reversed') ORDER BY m.meeting_date DESC, p.full_name");
    $out = [];
    foreach ($found as $f) {
        $policy = policy_on($f['meeting_date']);
        if ($policy && money_to_cents($policy['late_fine']) > 0) {
            $out[] = $f + ['amount' => $policy['late_fine'], 'policy' => $policy['public_id'], 'policy_label' => $policy['version_label']];
        }
    }
    return $out;
}

/** What is still open before a meeting is fully documented. */
function meeting_checklist(array $meeting): array
{
    $id = $meeting['id'];
    $state = fn (string $sql) => (string) scalar($sql, [$id]);
    $expected = count(members_on($meeting['meeting_date'], 'active'));
    $recorded = (int) scalar('SELECT COUNT(*) FROM attendance WHERE meeting_id = ?', [$id]);
    $best = fn (string $table) => $state("SELECT status FROM $table WHERE meeting_id = ? AND status NOT IN ('reversed', 'superseded') ORDER BY FIELD(status, 'approved', 'submitted', 'rejected', 'draft') LIMIT 1");
    $openExpenses = (int) scalar("SELECT COUNT(*) FROM expenses WHERE meeting_id = ? AND status IN ('draft', 'submitted', 'rejected')", [$id]);
    $documents = (int) scalar('SELECT COUNT(*) FROM documents WHERE meeting_id = ?', [$id]);
    $line = fn (string $label, string $status) => ['label' => $label, 'done' => $status === 'approved', 'detail' => $status === '' ? 'Not recorded' : STATUS_LABELS[$status]];
    return [
        ['label' => 'Attendance', 'done' => $recorded >= $expected && $recorded > 0, 'detail' => "$recorded of $expected active members"],
        $line('Minutes', $best('minutes')), $line('Cash round', $best('cash_rounds')), $line('Treasury obligations', $best('assessments')),
        ['label' => 'Expenses', 'done' => $openExpenses === 0, 'detail' => $openExpenses ? "$openExpenses not approved yet" : 'None waiting'],
        ['label' => 'Supporting documents', 'done' => $documents > 0, 'detail' => $documents === 1 ? '1 document' : "$documents documents"],
        $line('Meeting record', $meeting['status']),
    ];
}

function governance_types(): array
{
    $f = fn (string $name, string $label, string $type, array $more = []) => ['name' => $name, 'label' => $label, 'type' => $type] + $more;
    $governance = ['view' => 'governance.view', 'prepare' => 'governance.prepare', 'approve' => 'governance.approve', 'section' => 'meetings'];
    $name = fn (array $r) => reference_label('member', $r['member_id'])['label'];
    return [
        'member' => ['table' => 'members', 'label' => 'Member', 'plural' => 'Members', 'section' => 'members', 'view' => 'members.view', 'prepare' => 'members.prepare',
            'number' => ['member_code', 'UGG'], 'order' => 't.full_name', 'search' => ['t.full_name', 't.member_code', 't.phone', 't.email'], 'title' => fn ($r) => $r['full_name'],
            'scope' => fn ($actor) => ['t.id = ?', [$actor['member_id'] ?? 0]],
            'fields' => [$f('full_name', 'Full name', 'text', ['required' => true, 'max' => 120]), $f('phone', 'Phone', 'text', ['max' => 40]), $f('email', 'Email', 'text', ['max' => 120]),
                $f('notes', 'Notes for officers', 'textarea', ['max' => 5000, 'private' => true, 'hint' => 'Keep out anything the group does not need, such as national ID details.'])],
            'columns' => ['member_code', 'phone'],
            'intro' => 'Adding a person here does not make them a member. That needs an approved membership change.'],

        'membership_change' => ['table' => 'membership_changes', 'label' => 'Membership change', 'plural' => 'Membership changes', 'section' => 'members', 'view' => 'members.view', 'prepare' => 'members.prepare', 'approve' => 'governance.approve',
            'date' => 'effective_date', 'filters' => ['member_id' => 'member'],
            'title' => fn ($r) => ['admit' => 'Admit', 'leave' => 'Departure of', 'shares' => 'Share change for'][$r['change_type']] . ' ' . $name($r),
            'fields' => [$f('member_id', 'Person', 'ref:member', ['required' => true]), $f('change_type', 'Change', 'select', ['required' => true, 'options' => ['admit' => 'Admit as a member', 'leave' => 'Leaves the group', 'shares' => 'Change number of shares']]),
                $f('effective_date', 'Effective date', 'date', ['required' => true]), $f('shares', 'Shares from that date', 'int', ['min' => 1, 'max' => 100, 'hint' => 'Leave empty when the person leaves.']),
                $f('resolution_id', 'Supporting resolution', 'ref:resolution'), $f('reason', 'Reason and evidence', 'text', ['required' => true, 'max' => 500])],
            'columns' => ['effective_date', 'shares'],
            'check' => function (&$v, &$lines, $old, &$errors) {
                if ($v['change_type'] === 'leave') {
                    $v['shares'] = null;
                } elseif ($v['shares'] === null) {
                    $errors['shares'] = 'Enter the number of shares.';
                }
            },
            'submit' => check_membership_change(...), 'approved' => apply_membership_change(...)],

        'policy' => ['table' => 'policy_versions', 'label' => 'Policy version', 'plural' => 'Policies', 'date' => 'effective_from', 'title' => fn ($r) => $r['version_label'],
            'unique' => ['uq_policy_from' => ['effective_from', 'An approved policy already starts on this date.']],
            'fields' => [$f('version_label', 'Name', 'text', ['required' => true, 'max' => 80]), $f('effective_from', 'Applies from', 'date', ['required' => true, 'hint' => 'It applies until the next approved version starts. Earlier records keep their own rates.']),
                $f('ordinary_amount', 'Ordinary contribution per share', 'money', ['required' => true, 'zero' => true]), $f('receiver_amount', 'Treasury contribution when receiving', 'money', ['required' => true, 'zero' => true]),
                $f('nonreceiver_amount', 'Treasury contribution when not receiving', 'money', ['required' => true, 'zero' => true]), $f('membership_fee', 'Membership fee per share', 'money', ['required' => true, 'zero' => true]),
                $f('late_fine', 'Late attendance fine', 'money', ['required' => true, 'zero' => true]), $f('resolution_id', 'Resolution that approved it', 'ref:resolution'), $f('basis', 'Source', 'text', ['required' => true, 'max' => 500, 'hint' => 'For example the minutes and page.'])],
            'columns' => ['effective_from', 'ordinary_amount', 'receiver_amount', 'nonreceiver_amount', 'late_fine'],
            'submit' => function ($r, &$problems) {
                if (scalar("SELECT 1 FROM policy_versions WHERE status = 'approved' AND effective_from = ? AND id <> ?", [$r['effective_from'], $r['id']])) {
                    $problems['effective_from'] = 'An approved policy already starts on this date.';
                }
            }] + $governance,

        'meeting' => ['table' => 'meetings', 'label' => 'Meeting', 'plural' => 'Meetings', 'date' => 'meeting_date', 'number' => ['meeting_code', 'MTG'], 'search' => ['t.meeting_code', 't.venue', 't.agenda'],
            'title' => fn ($r) => 'Sitting of ' . show_date($r['meeting_date']),
            'scope' => fn ($actor) => ["t.state <> 'cancelled' OR t.status = 'approved'", []],
            'fields' => [$f('meeting_date', 'Date', 'date', ['required' => true]), $f('planned_time', 'Planned time', 'time', ['required' => true]), $f('state', 'State', 'select', ['required' => true, 'default' => 'scheduled', 'options' => ['scheduled' => 'Scheduled', 'held' => 'Held', 'cancelled' => 'Cancelled']]),
                $f('started_at', 'Actual start', 'time'), $f('venue', 'Venue', 'text', ['max' => 160]), $f('agenda', 'Agenda', 'textarea', ['max' => 10000]), $f('notes', 'Notes for officers', 'textarea', ['max' => 10000, 'private' => true]),
                $f('change_reason', 'Reason for a change of date or cancellation', 'text', ['max' => 500])],
            'columns' => ['meeting_date', 'venue', 'state'],
            'lines' => ['attendance' => ['table' => 'attendance', 'fk' => 'meeting_id', 'label' => 'Attendance', 'blank' => 'attendance_status', 'prefilled' => true, 'unique' => 'member_id', 'private' => true,
                'fields' => [$f('member_id', 'Member', 'ref:member', ['required' => true]), $f('attendance_status', 'Attendance', 'select', ['required' => true, 'options' => ['present' => 'Present', 'late' => 'Late', 'absent' => 'Absent', 'apology' => 'Apology', 'not_applicable' => 'Not applicable']]),
                    $f('arrival_time', 'Arrived', 'time'), $f('exception_reason', 'Accepted exception', 'text', ['max' => 300])]]],
            'check' => function (&$v, &$lines, $old, &$errors) {
                if ($v['state'] === 'cancelled' && $v['change_reason'] === '') {
                    $errors['change_reason'] = 'Say why the meeting was cancelled.';
                }
                if ($old && $old['meeting_date'] !== $v['meeting_date'] && $v['change_reason'] === '') {
                    $errors['change_reason'] = 'Say why the date changed.';
                }
                if ($v['state'] === 'held' && $v['meeting_date'] > today()) {
                    $errors['state'] = 'A meeting in the future cannot be marked as held.';
                }
            },
            'submit' => function ($r, &$problems) {
                if ($r['state'] === 'scheduled') {
                    $problems['state'] = 'Mark the meeting as held or cancelled first.';
                } elseif ($r['state'] === 'held') {
                    $missing = array_diff(array_column(members_on($r['meeting_date'], 'active'), 'id'), array_column($r['lines']['attendance'], 'member_id'));
                    if ($missing) {
                        $problems['lines.attendance'] = 'Attendance is missing for ' . count($missing) . ' active member' . (count($missing) === 1 ? '' : 's') . '.';
                    }
                }
            }] + $governance,

        'minutes' => ['table' => 'minutes', 'label' => 'Minutes', 'plural' => 'Minutes', 'publish' => true, 'shown' => ['revision', 'published'], 'search' => ['t.title', 't.discussion'], 'filters' => ['meeting_id' => 'meeting'],
            'title' => fn ($r) => $r['title'] . ($r['revision'] > 1 ? " (revision {$r['revision']})" : ''),
            'scope' => fn ($actor) => ["t.status = 'approved' AND t.published = 1", []],
            'fields' => [$f('meeting_id', 'Meeting', 'ref:meeting', ['required' => true]), $f('title', 'Title', 'text', ['required' => true]), $f('discussion', 'Minutes', 'textarea', ['required' => true, 'max' => 500000, 'rows' => 18]), $f('next_meeting', 'Next meeting', 'text', ['max' => 300])],
            'columns' => ['meeting_id', 'revision', 'published'],
            'check' => function (&$v, &$lines, $old, &$errors) {
                $v['revision'] = $old && (int) $old['meeting_id'] === (int) $v['meeting_id'] ? $old['revision'] : 1 + (int) scalar('SELECT COALESCE(MAX(revision), 0) FROM minutes WHERE meeting_id = ?', [$v['meeting_id']]);
            },
            'approved' => fn ($r) => q("UPDATE minutes SET status = 'superseded', row_version = row_version + 1 WHERE meeting_id = ? AND id <> ? AND status = 'approved'", [$r['meeting_id'], $r['id']]),
            'intro' => 'To correct approved minutes, add new minutes for the same meeting. The earlier version is kept and marked as superseded.'] + $governance,

        'resolution' => ['table' => 'resolutions', 'label' => 'Resolution', 'plural' => 'Resolutions', 'publish' => true, 'shown' => ['published'], 'date' => 'effective_date', 'search' => ['t.title', 't.approved_text'], 'filters' => ['meeting_id' => 'meeting'], 'title' => fn ($r) => $r['title'],
            'scope' => fn ($actor) => ["t.status = 'approved' AND t.published = 1", []],
            'fields' => [$f('meeting_id', 'Meeting', 'ref:meeting', ['required' => true]), $f('title', 'Title', 'text', ['required' => true]), $f('approved_text', 'Exact wording', 'textarea', ['required' => true, 'max' => 20000]), $f('effective_date', 'Effective date', 'date', ['required' => true]),
                $f('decision', 'Outcome', 'select', ['required' => true, 'options' => ['passed' => 'Passed', 'not_passed' => 'Not passed', 'deferred' => 'Deferred']]), $f('votes_for', 'Votes for', 'int'), $f('votes_against', 'Votes against', 'int'), $f('votes_abstained', 'Abstained', 'int')],
            'columns' => ['effective_date', 'decision', 'published']] + $governance,

        'action' => ['table' => 'action_items', 'label' => 'Action', 'plural' => 'Actions', 'date' => 'due_date', 'order' => "FIELD(t.state, 'open', 'done', 'cancelled'), t.due_date IS NULL, t.due_date", 'search' => ['t.description'], 'filters' => ['meeting_id' => 'meeting'], 'title' => fn ($r) => $r['description'],
            'scope' => fn ($actor) => ['t.assigned_user_id = ?', [$actor['id']]],
            'fields' => [$f('description', 'What must be done', 'text', ['required' => true, 'max' => 500]), $f('assigned_user_id', 'Who', 'ref:user'), $f('due_date', 'Due', 'date'), $f('meeting_id', 'Meeting', 'ref:meeting'), $f('resolution_id', 'Resolution', 'ref:resolution'),
                $f('state', 'State', 'select', ['required' => true, 'default' => 'open', 'options' => ['open' => 'Open', 'done' => 'Done', 'cancelled' => 'Cancelled']]), $f('completion_note', 'Evidence of completion', 'text', ['max' => 500])],
            'columns' => ['assigned_user_id', 'due_date', 'state'],
            'check' => function (&$v, &$lines, $old, &$errors) {
                if ($v['state'] !== 'open' && $v['completion_note'] === '') {
                    $errors['completion_note'] = 'Say how it was completed, or why it was cancelled.';
                }
            },
            'saved' => function ($r, $actor) {
                if ($r['assigned_user_id'] && $r['row_version'] === 1 && $r['assigned_user_id'] !== $actor['id']) {
                    notify_user((int) $r['assigned_user_id'], 'action', 'Action for you: ' . $r['description'], 'action', $r['public_id']);
                }
            }] + array_diff_key($governance, ['approve' => 1]),

        'activity' => ['table' => 'activities', 'label' => 'Activity', 'plural' => 'Activities', 'date' => 'activity_date', 'search' => ['t.title', 't.location', 't.notes'], 'title' => fn ($r) => $r['title'], 'view' => 'governance.view', 'prepare' => 'governance.prepare', 'section' => 'activities',
            'scope' => fn ($actor) => ["t.visibility = 'members'", []],
            'fields' => [$f('title', 'Title', 'text', ['required' => true]), $f('activity_type', 'Kind', 'select', ['required' => true, 'options' => ['visit' => 'Group visit', 'meeting' => 'Meeting', 'orientation' => 'Orientation', 'social' => 'Social', 'training' => 'Training', 'other' => 'Other']]),
                $f('activity_date', 'Date', 'date', ['required' => true]), $f('location', 'Location', 'text'), $f('responsible_user_id', 'Responsible officer', 'ref:user'), $f('notes', 'Notes', 'textarea', ['max' => 10000]),
                $f('visibility', 'Who can see it', 'select', ['required' => true, 'default' => 'officers', 'options' => ['officers' => 'Officers only', 'members' => 'All members']])],
            'columns' => ['activity_date', 'activity_type', 'visibility'],
            'lines' => ['participants' => ['table' => 'activity_participants', 'fk' => 'activity_id', 'label' => 'Participants who agreed to be listed', 'blank' => 'member_id', 'unique' => 'member_id', 'private' => true,
                'fields' => [$f('member_id', 'Member', 'ref:member', ['required' => true]), $f('participation', 'Participation', 'select', ['required' => true, 'default' => 'attended', 'options' => ['attended' => 'Attended', 'apology' => 'Apology']])]]]],
    ];
}
