<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('finance.view');
$member = query_text('member');
$open = query_text('open') !== '0';
$page = page_number();
$result = list_obligations($actor, ['member' => $member, 'open' => $open], $page);
page_start($actor, 'Obligations', 'treasury', 'obligations');
?>
<p class="muted">What members owe under approved assessments and fines. These are not money held.</p>
<div class="toolbar"><form method="get" class="filters">
  <div class="field"><label for="member">Member</label><?= field_input($actor, ['name' => 'member', 'type' => 'ref:member'], 'member', 'member', $member, false) ?></div>
  <div class="field"><label for="open">Show</label><select id="open" name="open"><option value="1">Outstanding only</option><option value="0"<?= $open ? '' : ' selected' ?>>All</option></select></div>
  <button class="button button-quiet">Filter</button></form></div>
<section class="card">
<?php if (!$result['items']): ?><p>Nothing here.</p><?php else: ?>
  <div class="table-wrap"><table><thead><tr><th scope="col">Member</th><th scope="col">Due</th><th scope="col">Description</th><th scope="col" class="number">Assessed</th><th scope="col" class="number">Waived</th><th scope="col" class="number">Paid</th><th scope="col" class="number">Outstanding</th></tr></thead><tbody>
  <?php foreach ($result['items'] as $o): ?>
    <tr><th scope="row"><?= e($o['member']['label']) ?></th><td class="nowrap"><?= e(show_date($o['due_date'])) ?></td><td><?= e($o['description']) ?></td><td class="number"><?= e(show_money($o['assessed_amount'])) ?></td><td class="number"><?= e(show_money($o['waived_amount'])) ?></td><td class="number"><?= e(show_money($o['paid_amount'])) ?></td><td class="number"><?= e(show_money($o['open_amount'])) ?></td></tr>
  <?php endforeach ?></tbody></table></div>
<?php endif ?>
<?= pagination($page, $result['pages'], ['member' => $member, 'open' => $open ? '1' : '0']) ?></section>
<?php page_end($actor, 'treasury');
