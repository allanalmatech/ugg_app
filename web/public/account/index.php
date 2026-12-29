<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor();
page_start($actor, 'My account', 'account');
?>
<section class="card">
  <dl class="details">
    <dt>Name</dt><dd><?= e($actor['name']) ?></dd>
    <dt>Sign-in name</dt><dd><?= e($actor['login_identifier']) ?></dd>
    <dt>Roles</dt><dd><?= e(implode(', ', array_column($actor['roles'], 'name')) ?: 'None') ?></dd>
    <dt>Last sign-in</dt><dd><?= e(local_time($actor['last_login_at'])) ?></dd>
  </dl>
  <p class="muted">To correct your name, sign-in name or roles, ask a system administrator.</p>
  <p><a class="button" href="/account/password.php">Change password</a></p>
  <form method="post" action="/logout.php"><?= csrf_field() ?><button class="button button-quiet">Sign out</button></form>
</section>
<?php page_end($actor, 'account');
