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
