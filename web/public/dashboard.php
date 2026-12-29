<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

$actor = page_actor('dashboard.view');
$summary = dashboard_summary($actor);
$settings = group_settings();
$next = new DateTimeImmutable($summary['next_usual_sitting']['starts_at']);
page_start($actor, 'Overview', 'overview');
?>
<p class="muted">As of <?= e(local_time(utc_now())) ?></p>
<form method="get" action="/search.php" class="filters toolbar" role="search"><div class="field"><label for="q">Search records</label><input id="q" type="search" name="q"></div><button class="button button-quiet">Search</button></form>
<?php if (isset($summary['review_queue'])): ?>
<section class="card attention"><h2>Waiting for your decision</h2><ul class="activity">
  <?php foreach ($summary['review_queue'] as $item): ?><li><a href="<?= e(record_url($item['type'], $item['id'])) ?>"><?= e($item['title']) ?></a><span class="muted"><?= e($item['type_label']) ?></span></li><?php endforeach ?></ul></section>
<?php endif ?>
<div class="cards">
  <section class="card">
  <?php if (isset($summary['next_meeting'])): $m = $summary['next_meeting']; ?>
    <h2><a href="<?= e(record_url('meeting', $m['id'])) ?>">Next meeting</a></h2><p class="figure"><?= e((new DateTimeImmutable($m['date']))->format('l, j F Y')) ?></p><p><?= e($m['time']) ?><?= $m['venue'] !== '' ? ', ' . e($m['venue']) : '' ?></p>
  <?php else: ?>
    <h2>Next usual sitting</h2><p class="figure"><?= e($next->format('l, j F Y')) ?></p><p><?= e($next->format('g:i A')) ?><?= $settings['default_venue'] !== '' ? ', ' . e($settings['default_venue']) : '' ?></p><p class="muted">From the group's usual day. No meeting is scheduled yet.</p>
  <?php endif ?></section>
  <?php if (isset($summary['membership'])): ?><section class="card"><h2><a href="/members/index.php">Members</a></h2><p class="figure"><?= $summary['membership']['active'] ?> active</p><p><?= $summary['membership']['shares'] ?> shares, by approved changes</p></section><?php endif ?>
  <?php if (isset($summary['money'])): $m = $summary['money']; ?>
  <section class="card"><h2><a href="/accounts/index.php">Money held</a></h2><p class="figure"><?= e($m['currency'] . ' ' . show_money($m['verified_total'])) ?></p><p><?= badge('Verified', 'good') ?></p><p><?= e($m['currency'] . ' ' . show_money($m['unverified_total'])) ?> <?= badge('Not verified', 'warn') ?></p>
    <?php foreach ($m['accounts'] as $a): ?><p class="muted"><?= e("{$a['name']}: " . show_money($a['balance']) . ', ' . show_date($a['as_of'])) ?></p><?php endforeach ?></section>
  <section class="card"><h2><a href="/treasury/obligations.php">Owed by members</a></h2><p class="figure"><?= e($m['currency'] . ' ' . show_money($m['outstanding_from_members'])) ?></p><p class="muted">Not part of the money held.</p></section>
  <?php endif ?>
  <?php if (isset($summary['own'])): $o = $summary['own']; ?><section class="card"><h2><a href="<?= e(record_url('member', $o['member_id'])) ?>">Your record</a></h2><p class="figure"><?= e($o['currency'] . ' ' . show_money($o['outstanding'])) ?> outstanding</p><p>Paid <?= e(show_money($o['applied'])) ?> of <?= e(show_money($o['assessed'])) ?> assessed</p></section><?php endif ?>
  <?php if (isset($summary['governance'])): $g = $summary['governance']; ?><section class="card"><h2><a href="/meetings/actions.php">Actions</a></h2><p class="figure"><?= $g['open_actions'] ?> open</p><p><?= $g['overdue_actions'] ?> overdue. <?= $g['minutes_waiting'] ?> set<?= $g['minutes_waiting'] === 1 ? '' : 's' ?> of minutes waiting for approval.</p></section><?php endif ?>
  <?php if (isset($summary['documents_to_check'])): ?><section class="card"><h2><a href="/documents/index.php?ocr=needs_review">Text to check</a></h2><p class="figure"><?= $summary['documents_to_check'] ?> documents</p></section><?php endif ?>
  <?php if (isset($summary['accounts'])): $a = $summary['accounts']; ?><section class="card"><h2><a href="/settings/users.php">Sign-in accounts</a></h2><p class="figure"><?= $a['active'] ?> active</p><p><?= $a['awaiting_password'] ?> still on a temporary password</p></section><?php endif ?>
</div>
<?php if (isset($summary['last_meeting'])): $l = $summary['last_meeting']; ?>
<section class="card"><h2><a href="<?= e(record_url('meeting', $l['id'])) ?>">Last meeting, <?= e(show_date($l['date'])) ?></a></h2><ul class="plain-list checklist"><?php foreach ($l['checklist'] as $c): ?><li><?= badge($c['done'] ? 'Done' : 'Open', $c['done'] ? 'good' : 'warn') ?> <?= e($c['label']) ?> <span class="muted"><?= e($c['detail']) ?></span></li><?php endforeach ?></ul></section>
<?php endif ?>
<?php if (isset($summary['recent_activity'])): ?>
<section class="card"><h2><a href="/settings/audit.php">Recent activity</a></h2><ul class="activity">
  <?php foreach ($summary['recent_activity'] as $item): ?><li><span><?= e($item['description']) ?></span><span class="muted"><?= e($item['actor'] ?? 'System') ?>, <?= e(local_time(str_replace(['T', 'Z'], [' ', ''], $item['time']))) ?></span></li><?php endforeach ?></ul></section>
<?php endif ?>
<?php page_end($actor, 'overview');
