<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

record_page('receipt', function (array $actor, array $record): void {
    if ($record['status'] === 'approved' && $record['category'] === 'member_payment') {
        $left = unapplied_amount((int) $record['id']);
        echo '<section class="card"><h2>Not yet applied</h2><p class="figure">UGX ' . e(show_money($left)) . '</p>' . (money_to_cents($left) > 0 && can($actor, 'finance.prepare') ? '<a class="button button-quiet" href="/treasury/allocation.php?receipt=' . e($record['public_id']) . '">Apply it to an obligation</a>' : '') . '</section>';
    }
});
