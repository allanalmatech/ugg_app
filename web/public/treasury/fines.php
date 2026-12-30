<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_list_page('fine', function (array $actor): void {
    $suggestions = can($actor, 'finance.prepare') ? fine_suggestions() : [];
    if (!$suggestions) {
        return;
    }
    echo card('Suggested from attendance', '<p class="muted">These members were late with no accepted exception. Nothing is charged until a fine is prepared and approved.</p>'
        . row_list(array_map(fn ($s) => [e($s['full_name'] . ', ' . show_date($s['meeting_date']) . ($s['arrival_time'] ? ', arrived ' . substr($s['arrival_time'], 0, 5) : '')),
            link_button('Prepare fine of ' . show_money($s['amount']), '/treasury/fine.php?' . http_build_query(['member' => $s['member'], 'meeting' => $s['meeting'], 'amount' => $s['amount'], 'policy_version' => $s['policy'], 'reason' => 'Late attendance', 'rate_source' => $s['policy_label']]), 'quiet')], $suggestions)), '', 'card-attention');
});
