<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('member', function (array $actor, array $record): void {
    $id = (int) $record['id'];
    $now = member_on($id, today());
    $history = member_history($id);
    $state = badge(['prospective' => 'Not a member', 'active' => 'Active', 'former' => 'Former'][$now['member_status']], $now['member_status'] === 'active' ? 'good' : 'neutral');
    echo '<div class="columns">' . card('Membership', '<p>' . e($now['shares']) . ' share' . ($now['shares'] === 1 ? '' : 's') . ' today</p>'
        . ($history ? row_list(array_map(fn ($h) => [e(['admit' => 'Admitted', 'leave' => 'Left', 'shares' => 'Shares changed'][$h['change_type']] . ($h['change_type'] === 'leave' ? '' : ', ' . $h['shares'] . ' share(s)') . '. ' . $h['reason']), e(show_date($h['effective_date']))], $history)) : '')
        . (can($actor, 'members.prepare') ? '<div class="steps">' . link_button('Prepare a membership change', '/members/change.php?member=' . rawurlencode($record['public_id']), 'quiet', 'plus') . '</div>' : ''), $state);
    if (can($actor, 'finance.view') || ($id === $actor['member_id'] && can($actor, 'own.view'))) {
        $s = member_statement($actor, $record['public_id']);
        $totals = [];
        foreach (['assessed' => 'Assessed', 'waived' => 'Waived', 'applied' => 'Paid', 'outstanding' => 'Outstanding', 'credit' => 'Credit not yet applied', 'waiting_for_approval' => 'Received, waiting for approval'] as $k => $label) {
            $totals[$label] = '<span class="amount">' . e($s['currency'] . ' ' . show_money($s['totals'][$k])) . '</span>';
        }
        echo card('Money', details_list($totals) . '<div class="steps">' . link_button('Open the full statement', '/reports/view.php?' . http_build_query(['report' => 'member_statement', 'member' => $record['public_id'], 'from' => '2025-03-01']), 'quiet', 'file-text') . '</div>');
    }
    echo '</div>';
});
