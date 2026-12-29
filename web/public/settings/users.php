<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('users.view');
$search = query_text('q');
$status = query_text('status');
$page = page_number();
$result = list_users($actor, $search, $status, $page);
page_start($actor, 'Accounts', 'settings', 'users');
?>
<div class="toolbar">
  <form method="get" class="filters" role="search">
    <div class="field"><label for="q">Name or sign-in name</label><input id="q" name="q" type="search" value="<?= e($search) ?>"></div>
    <div class="field"><label for="status">Status</label><select id="status" name="status">
      <?php foreach (['' => 'All', 'active' => 'Active', 'disabled' => 'Disabled'] as $value => $label): ?>
      <option value="<?= $value ?>"<?= $value === $status ? ' selected' : '' ?>><?= $label ?></option>
      <?php endforeach ?></select></div>
    <button class="button button-quiet">Filter</button>
  </form>
  <?php if (can($actor, 'users.manage')): ?><a class="button" href="/settings/user.php">Add account</a><?php endif ?>
</div>
<section class="card">
  <?php if (!$result['items']): ?><p>No accounts match.</p><?php else: ?>
  <div class="table-wrap"><table>
    <thead><tr><th scope="col">Name</th><th scope="col">Sign-in name</th><th scope="col">Roles</th><th scope="col">Status</th><th scope="col">Last sign-in</th></tr></thead>
    <tbody>
    <?php foreach ($result['items'] as $user): ?>
      <tr><th scope="row"><a href="/settings/user.php?id=<?= e($user['public_id']) ?>"><?= e($user['name']) ?></a></th>
        <td><?= e($user['login_identifier']) ?></td><td><?= e($user['role_names'] ?? 'None') ?></td>
        <td><?= $user['status'] === 'active' ? badge('Active', 'good') : badge('Disabled', 'bad') ?><?= $user['must_change_password'] ? ' ' . badge('Temporary password', 'warn') : '' ?></td>
        <td><?= e(local_time($user['last_login_at'])) ?></td></tr>
    <?php endforeach ?>
    </tbody></table></div>
  <?php endif ?>
  <?= pagination($page, $result['pages'], ['q' => $search, 'status' => $status]) ?>
</section>
<?php page_end($actor, 'settings');
