<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('roles.view');
$code = is_string($_GET['role'] ?? null) ? $_GET['role'] : '';
$matrix = role_matrix($actor);
$editing = null;
foreach ($matrix['roles'] as $role) {
    if ($role['code'] === $code && !$role['is_protected'] && can($actor, 'roles.manage')) {
        $editing = $role;
    }
}
$error = null;
$held = $matrix['held'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        update_role_permissions($actor, $code, $_POST);
        flash('success', 'Role saved. It applies at once to everyone who holds it.');
        redirect('/settings/roles.php');
    } catch (ValidationError | ConflictError $e) {
        $error = $e;
        http_response_code($e->status);
    }
}
page_start($actor, $editing ? 'Change role: ' . $editing['name'] : 'Roles', 'settings', 'roles');
error_summary($error);
?>
<?php if ($editing): ?>
<section class="card">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="row_version" value="<?= e($editing['row_version']) ?>">
    <fieldset><legend>This role may</legend>
    <?php foreach ($matrix['permissions'] as $permission): ?>
      <label class="check"><input type="checkbox" name="permissions[]" value="<?= e($permission['code']) ?>"<?= isset($held[$code][$permission['code']]) ? ' checked' : '' ?>> <span><?= e($permission['description']) ?></span></label>
    <?php endforeach ?></fieldset>
    <button class="button">Save role</button> <a class="button button-quiet" href="/settings/roles.php">Cancel</a>
  </form>
</section>
<?php else: ?>
<p>Nobody may approve financial records they prepared, whatever their roles. That rule arrives with the financial records and cannot be switched off here.</p>
<section class="card"><div class="table-wrap"><table class="matrix">
  <thead><tr><th scope="col">Permission</th><?php foreach ($matrix['roles'] as $role): ?><th scope="col"><?php if (!$role['is_protected'] && can($actor, 'roles.manage')): ?><a href="?role=<?= e($role['code']) ?>" aria-label="Change <?= e($role['name']) ?>"><?= e($role['name']) ?></a><?php else: ?><?= e($role['name']) ?><?php endif ?></th><?php endforeach ?></tr></thead>
  <tbody><?php foreach ($matrix['permissions'] as $permission): ?>
    <tr><th scope="row"><?= e($permission['description']) ?></th><?php foreach ($matrix['roles'] as $role): ?><td><?= isset($held[$role['code']][$permission['code']]) ? '<span class="yes">Yes</span>' : '<span class="muted">No</span>' ?></td><?php endforeach ?></tr>
  <?php endforeach ?></tbody></table></div>
  <?php if (can($actor, 'roles.manage')): ?><p class="muted">Select a role name to change it.</p><?php endif ?>
</section>
<?php endif ?>
<?php page_end($actor, 'settings');
