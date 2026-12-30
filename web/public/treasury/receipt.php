<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('receipt', function (array $actor, array $record): void {
    if ($record['status'] === 'approved' && $record['category'] === 'member_payment') {
        $left = unapplied_amount((int) $record['id']);
        echo card('Not yet applied', '<p class="figure">UGX ' . e(show_money($left)) . '</p>' . (money_to_cents($left) > 0 && can($actor, 'finance.prepare')
            ? '<div class="steps">' . link_button('Apply it to an obligation', '/treasury/allocation.php?receipt=' . rawurlencode($record['public_id']), 'quiet', 'link') . '</div>' : ''));
    }
});
