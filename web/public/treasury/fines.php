<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_list_page('fine', function (array $actor): void {
    $suggestions = can($actor, 'finance.prepare') ? fine_suggestions() : [];
    if (!$suggestions) {
        return;
    }
    echo '<section class="card"><h2>Suggested from attendance</h2><p class="muted">These members were late with no accepted exception. Nothing is charged until a fine is prepared and approved.</p><ul class="activity">';
    foreach ($suggestions as $s) {
        echo '<li><span>' . e($s['full_name']) . ', ' . e(show_date($s['meeting_date'])) . ($s['arrival_time'] ? ', arrived ' . e(substr($s['arrival_time'], 0, 5)) : '') . '</span><a class="button button-quiet" href="/treasury/fine.php?' . e(http_build_query(['member' => $s['member'], 'meeting' => $s['meeting'], 'amount' => $s['amount'], 'policy_version' => $s['policy'], 'reason' => 'Late attendance', 'rate_source' => $s['policy_label']])) . '">Prepare fine of ' . e(show_money($s['amount'])) . '</a></li>';
    }
    echo '</ul></section>';
});
