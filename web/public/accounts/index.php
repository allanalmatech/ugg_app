<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('finance.view');
$day = valid_date(query_text('to')) ?? today();
$p = consolidated_position($actor, $day);
page_start($actor, 'Money held', 'accounts', 'position');
?>
<form method="get" class="filters toolbar"><div class="field"><label for="to">As at</label><input id="to" type="date" name="to" value="<?= e($day) ?>"></div><button class="button button-quiet">Show</button></form>
<div class="cards">
  <section class="card"><h2>Verified against official statements</h2><p class="figure"><?= e($p['currency'] . ' ' . show_money($p['verified_total'])) ?></p></section>
  <section class="card"><h2>Identified but not verified</h2><p class="figure"><?= e($p['currency'] . ' ' . show_money($p['unverified_total'])) ?></p></section>
</div>
<section class="card">
<?php if (!$p['accounts']): ?><p>No account has an approved balance yet.</p><?php else: ?>
  <div class="table-wrap"><table><thead><tr><th scope="col">Account</th><th scope="col">As at</th><th scope="col" class="number">Balance</th><th scope="col">Source</th><th scope="col">Checked</th><th scope="col">Note</th></tr></thead><tbody>
  <?php foreach ($p['accounts'] as $a): ?>
    <tr><th scope="row"><a href="<?= e(record_url('account', $a['id'])) ?>"><?= e($a['name']) ?></a></th><td class="nowrap"><?= e(show_date($a['as_of'])) ?></td><td class="number"><?= e(show_money($a['balance'])) ?></td>
      <td><?= e($a['source'] === 'statement' ? SOURCE_QUALITY[$a['source_quality']] . ' statement' : 'Group records') ?></td><td><?= $a['verified'] ? badge('Verified', 'good') : badge('Not verified', 'warn') ?></td>
      <td><?= e(trim(($a['capital'] !== null ? 'Capital ' . show_money($a['capital']) . ', net earnings ' . show_money($a['earnings']) . '. ' : '') . $a['note'])) ?></td></tr>
  <?php endforeach ?>
    <tr class="total"><td>Identified funds</td><td></td><td class="number"><?= e(show_money($p['identified_total'])) ?></td><td></td><td></td><td></td></tr></tbody></table></div>
<?php endif ?>
<p class="muted">One balance per account. Collections, cash-round turnover and earlier valuations are not added.</p></section>
<?php page_end($actor, 'accounts');
