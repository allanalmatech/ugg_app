<?php
declare(strict_types=1);

/** What the caller may see on the overview. The web page and the API use the same data. */
function dashboard_summary(array $actor): array
{
    require_permission($actor, 'dashboard.view');
    $settings = group_settings();
    $next = next_usual_sitting($settings);
    $data = [
        'as_of' => iso_utc(utc_now()),
        'group_name' => $settings['group_name'],
        'next_usual_sitting' => [
            'starts_at' => $next->format(DATE_ATOM),
            'venue' => $settings['default_venue'],
            'basis' => 'group_rule',
        ],
    ];
    $meeting = row("SELECT * FROM meetings WHERE state = 'scheduled' AND meeting_date >= ? ORDER BY meeting_date LIMIT 1", [today()]);
    if ($meeting && can_open_type($actor, 'meeting')) {
        $data['next_meeting'] = ['id' => $meeting['public_id'], 'date' => $meeting['meeting_date'], 'time' => substr($meeting['planned_time'], 0, 5), 'venue' => $meeting['venue']];
    }
    if (can($actor, 'members.view')) {
        $active = members_on(today(), 'active');
        $data['membership'] = ['active' => count($active), 'shares' => array_sum(array_column($active, 'shares'))];
    }
    if (can($actor, 'governance.view')) {
        $last = row("SELECT * FROM meetings WHERE state = 'held' ORDER BY meeting_date DESC LIMIT 1");
        if ($last) {
            $data['last_meeting'] = ['id' => $last['public_id'], 'date' => $last['meeting_date'], 'checklist' => meeting_checklist($last)];
        }
        $data['governance'] = ['minutes_waiting' => (int) scalar("SELECT COUNT(*) FROM minutes WHERE status = 'submitted'"), 'open_actions' => (int) scalar("SELECT COUNT(*) FROM action_items WHERE state = 'open'"),
            'overdue_actions' => (int) scalar("SELECT COUNT(*) FROM action_items WHERE state = 'open' AND due_date < ?", [today()])];
    }
    if (can($actor, 'finance.view')) {
        $position = consolidated_position($actor, today());
        $data['money'] = ['currency' => $position['currency'], 'as_of' => $position['cutoff'], 'verified_total' => $position['verified_total'], 'unverified_total' => $position['unverified_total'], 'accounts' => $position['accounts'],
            'outstanding_from_members' => (string) scalar('SELECT COALESCE(SUM(open_amount), 0.00) FROM obligation_balances')];
    } elseif ($actor['member_id'] !== null && can($actor, 'own.view')) {
        $statement = member_statement($actor, reference_label('member', $actor['member_id'])['id']);
        $data['own'] = ['member_id' => $statement['member']['id'], 'currency' => $statement['currency']] + $statement['totals'];
    }
    if (can($actor, 'documents.review')) {
        $data['documents_to_check'] = (int) scalar("SELECT COUNT(*) FROM ocr_jobs WHERE state = 'needs_review'");
    }
    $queue = review_queue($actor, 10);
    if ($queue) {
        $data['review_queue'] = $queue;
    }
    $data['unread_notices'] = unread_count($actor);
    if (can($actor, 'users.view')) {
        $counts = row("SELECT COALESCE(SUM(status = 'active'), 0) AS active, COALESCE(SUM(status = 'disabled'), 0) AS disabled,
            COALESCE(SUM(status = 'active' AND must_change_password = 1), 0) AS awaiting_password FROM users");
        $data['accounts'] = array_map('intval', $counts);
    }
    if (can($actor, 'audit.view')) {
        $data['recent_activity'] = array_map(fn ($e) => [
            'time' => iso_utc(substr($e['event_time'], 0, 19)),
            'action' => $e['action'],
            'description' => AUDIT_ACTIONS[$e['action']] ?? $e['action'],
            'actor' => $e['actor_name'],
        ], audit_list($actor, [], 1, 6)['items']);
    }
    return $data;
}
