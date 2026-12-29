<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('member', function (array $actor, array $record): void {
    $id = (int) $record['id'];
    $now = member_on($id, today());
    $history = member_history($id);
    echo '<section class="card"><h2>Membership</h2><p>' . badge(['prospective' => 'Not a member', 'active' => 'Active', 'former' => 'Former'][$now['member_status']], $now['member_status'] === 'active' ? 'good' : 'neutral') . ' ' . e($now['shares']) . ' share' . ($now['shares'] === 1 ? '' : 's') . ' today</p>';
    if ($history) {
        echo '<ul class="activity">';
        foreach ($history as $h) {
            echo '<li><span>' . e(['admit' => 'Admitted', 'leave' => 'Left', 'shares' => 'Shares changed'][$h['change_type']]) . ($h['change_type'] === 'leave' ? '' : ', ' . e($h['shares']) . ' share(s)') . '. ' . e($h['reason']) . '</span><span class="muted">' . e(show_date($h['effective_date'])) . '</span></li>';
        }
        echo '</ul>';
    }
    if (can($actor, 'members.prepare')) {
        echo '<a class="button button-quiet" href="/members/change.php?member=' . e($record['public_id']) . '">Prepare a membership change</a>';
    }
    echo '</section>';
    if (can($actor, 'finance.view') || ($id === $actor['member_id'] && can($actor, 'own.view'))) {
        $s = member_statement($actor, $record['public_id']);
        echo '<section class="card"><h2>Money</h2><dl class="details">';
        foreach (['assessed' => 'Assessed', 'waived' => 'Waived', 'applied' => 'Paid', 'outstanding' => 'Outstanding', 'credit' => 'Credit not yet applied', 'waiting_for_approval' => 'Received, waiting for approval'] as $k => $label) {
            echo "<dt>$label</dt><dd>{$s['currency']} " . e(show_money($s['totals'][$k])) . '</dd>';
        }
        echo '</dl><a class="button button-quiet" href="/reports/view.php?report=member_statement&amp;member=' . e($record['public_id']) . '&amp;from=2025-03-01">Open the full statement</a></section>';
    }
});
