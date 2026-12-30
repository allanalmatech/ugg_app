<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

$actor = page_actor('dashboard.view');
$summary = dashboard_summary($actor);
$settings = group_settings();
$money = fn (array $of, string $key) => $of['currency'] . ' ' . show_money($of[$key]);

// Shortcuts to what this person prepares most.
$shortcuts = '';
foreach (['meeting' => 'calendar-days', 'receipt' => 'hand-coins', 'expense' => 'file-text'] as $type => $icon) {
    if (can($actor, record_type($type)['prepare'])) {
        $shortcuts .= link_button('Add ' . lcfirst(record_type($type)['label']), RECORD_PAGES[$type][1], 'quiet', $icon);
    }
}
$shortcuts .= can($actor, 'documents.upload') ? link_button('Upload a document', '/documents/upload.php', 'quiet', 'upload') : '';
page_start($actor, 'Overview', 'overview', '', ['intro' => 'As of ' . local_time(utc_now()), 'actions' => $shortcuts]);

$stats = [];
if (isset($summary['next_meeting'])) {
    $m = $summary['next_meeting'];
    $stats[] = stat_card('Next meeting', (new DateTimeImmutable($m['date']))->format('l, j F Y'), $m['time'] . ($m['venue'] !== '' ? ', ' . $m['venue'] : ''), 'calendar-days', record_url('meeting', $m['id']));
} else {
    $next = new DateTimeImmutable($summary['next_usual_sitting']['starts_at']);
    $stats[] = stat_card('Next usual sitting', $next->format('l, j F Y'), $next->format('g:i A') . ($settings['default_venue'] !== '' ? ', ' . $settings['default_venue'] : '') . '. From the group\'s usual day; no meeting is scheduled yet.', 'calendar-days');
}
if (isset($summary['money'])) {
    $m = $summary['money'];
    $stats[] = stat_card('Money held, verified', $money($m, 'verified_total'), 'A further ' . show_money($m['unverified_total']) . ' is not verified', 'landmark', '/accounts/index.php');
    $stats[] = stat_card('Owed by members', $money($m, 'outstanding_from_members'), 'Not part of the money held', 'hand-coins', '/treasury/obligations.php');
}
if (isset($summary['own'])) {
    $o = $summary['own'];
    $stats[] = stat_card('You still owe', $money($o, 'outstanding'), 'Paid ' . show_money($o['applied']) . ' of ' . show_money($o['assessed']) . ' assessed', 'hand-coins', record_url('member', $o['member_id']));
}
if (isset($summary['membership'])) {
    $stats[] = stat_card('Members', $summary['membership']['active'] . ' active', $summary['membership']['shares'] . ' shares, by approved changes', 'users', '/members/index.php');
}
if (isset($summary['governance'])) {
    $g = $summary['governance'];
    $stats[] = stat_card('Actions', $g['open_actions'] . ' open', $g['overdue_actions'] . ' overdue. ' . $g['minutes_waiting'] . ' set' . ($g['minutes_waiting'] === 1 ? '' : 's') . ' of minutes waiting for approval.', 'list-checks', '/meetings/actions.php');
}
if (isset($summary['documents_to_check'])) {
    $stats[] = stat_card('Text to check', $summary['documents_to_check'] . ' document' . ($summary['documents_to_check'] === 1 ? '' : 's'), 'Read by the computer, not yet checked by a person', 'file-check', '/documents/index.php?ocr=needs_review');
}
if (isset($summary['accounts'])) {
    $a = $summary['accounts'];
    $stats[] = stat_card('Sign-in accounts', $a['active'] . ' active', $a['awaiting_password'] . ' still on a temporary password', 'key-round', '/settings/users.php');
}
echo '<div class="stats">' . implode('', $stats) . '</div><div class="columns">';

if (isset($summary['review_queue'])) {
    $queue = $summary['review_queue'];
    echo card('Waiting for your decision', row_list(array_map(fn ($i) => ['<a href="' . e(record_url($i['type'], $i['id'])) . '">' . e($i['title']) . '</a>', e($i['type_label'])], $queue)), '', 'card-attention');
}
if (isset($summary['last_meeting'])) {
    $l = $summary['last_meeting'];
    $done = count(array_filter($l['checklist'], fn ($c) => $c['done']));
    $all = count($l['checklist']);
    echo card('Last meeting, ' . show_date($l['date']), "<p class=\"muted\" id=\"steps\">$done of $all steps complete</p><progress value=\"$done\" max=\"$all\" aria-labelledby=\"steps\"></progress>" . checklist($l['checklist']), '<a class="text-link" href="' . e(record_url('meeting', $l['id'])) . '">Open</a>');
}
if (isset($summary['money']) && $summary['money']['accounts']) {
    echo card('Where the money is', row_list(array_map(fn ($a) => ['<a href="' . e(record_url('account', $a['id'])) . '">' . e($a['name']) . '</a><br><span class="muted">' . e(show_date($a['as_of'])) . '</span>', '<strong class="amount">' . e(show_money($a['balance'])) . '</strong> ' . ($a['verified'] ? badge('Verified', 'good') : badge('Not verified', 'warn'))], $summary['money']['accounts'])));
}
if (isset($summary['recent_activity'])) {
    echo card('Recent activity', row_list(array_map(fn ($i) => [e($i['description']), e($i['actor'] ?? 'System') . '<br>' . e(local_time(str_replace(['T', 'Z'], [' ', ''], $i['time'])))], $summary['recent_activity'])), '<a class="text-link" href="/settings/audit.php">See all</a>');
}
echo '</div>';
page_end($actor, 'overview');
