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
<div class="cards">
  <section class="card">
    <h2>Next usual sitting</h2>
    <p class="figure"><?= e($next->format('l, j F Y')) ?></p>
    <p><?= e($next->format('g:i A')) ?><?= $settings['default_venue'] !== '' ? ', ' . e($settings['default_venue']) : '' ?></p>
    <p class="muted">From the group's usual meeting day. No meeting record exists yet.</p>
  </section>
  <?php if (isset($summary['accounts'])): $a = $summary['accounts']; ?>
  <section class="card">
    <h2><a href="/settings/users.php">User accounts</a></h2>
    <p class="figure"><?= $a['active'] ?> active</p>
    <p><?= $a['awaiting_password'] ?> still on a temporary password, <?= $a['disabled'] ?> disabled</p>
    <p class="muted">These are sign-in accounts, not the membership count.</p>
  </section>
  <?php endif ?>
  <section class="card">
    <h2><a href="/account/index.php">Your access</a></h2>
    <ul class="plain-list">
      <?php foreach ($actor['roles'] as $role): ?>
      <li><?= e($role['name']) ?><?= $role['expires_at'] ? ' <span class="muted">until ' . e(local_time($role['expires_at'], 'j M Y', -1)) . '</span>' : '' ?></li>
      <?php endforeach ?>
    </ul>
  </section>
</div>
<?php if (isset($summary['recent_activity'])): ?>
<section class="card">
  <h2><a href="/settings/audit.php">Recent activity</a></h2>
  <ul class="activity">
    <?php foreach ($summary['recent_activity'] as $item): ?>
    <li><span><?= e($item['description']) ?></span><span class="muted"><?= e($item['actor'] ?? 'System') ?>, <?= e(local_time(str_replace(['T', 'Z'], [' ', ''], $item['time']))) ?></span></li>
    <?php endforeach ?>
  </ul>
</section>
<?php endif ?>
<div class="notice notice-info">Members, meetings and financial records are not part of the system yet. They will appear here as each one is finished.</div>
<?php page_end($actor, 'overview');
