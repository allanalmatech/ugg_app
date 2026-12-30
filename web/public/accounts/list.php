<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $added = add_suggested_accounts(page_actor('finance.prepare'));
    flash('success', $added ? "$added suggested accounts added as drafts. Check each one, then submit it for approval." : 'All suggested accounts exist already.');
    redirect('/accounts/list.php');
}
record_list_page('account', function (array $actor): void {
    if (can($actor, 'finance.prepare') && !scalar('SELECT 1 FROM accounts LIMIT 1')) {
        echo card('Start from the suggested list', '<p>There are no accounts yet. You can start from a suggested list of seven. They are drafts, and the executive should agree on them.</p><form method="post" class="steps">' . csrf_field() . button('Add the suggested accounts', '', 'plus') . '</form>', '', 'card-attention');
    }
});
