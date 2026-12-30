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
$manage = can($actor, 'roles.manage');
page_start($actor, $editing ? 'Change role: ' . $editing['name'] : 'Roles', 'settings', 'roles', $editing ? ['back' => ['Roles', '/settings/roles.php']]
    : ['intro' => 'Nobody may approve financial records they prepared, whatever their roles. That rule cannot be switched off here.' . ($manage ? ' Select a role to change it.' : '')]);
error_summary($error);
?>
<?php if ($editing): ?>
<section class="card">
  <form method="post">
    <?= csrf_field() ?><input type="hidden" name="row_version" value="<?= e($editing['row_version']) ?>">
    <fieldset class="check-grid"><legend>This role may</legend>
    <?php foreach ($matrix['permissions'] as $permission): ?>
      <label class="check"><input type="checkbox" name="permissions[]" value="<?= e($permission['code']) ?>"<?= isset($held[$code][$permission['code']]) ? ' checked' : '' ?>> <span><?= e($permission['description']) ?></span></label>
    <?php endforeach ?></fieldset>
    <div class="form-actions"><?= button('Save role', '', 'check') . link_button('Cancel', '/settings/roles.php', 'quiet') ?></div>
  </form>
</section>
<?php else:
    $changeable = array_filter($matrix['roles'], fn ($r) => !$r['is_protected'] && $manage);
    if ($changeable) {
        echo '<div class="steps narrow-only">' . implode('', array_map(fn ($r) => link_button($r['name'], '?role=' . rawurlencode($r['code']), 'quiet', 'pencil'), $changeable)) . '</div>';
    }
    $columns = array_map(fn ($r) => [$r['name'], '', isset($changeable) && in_array($r, $changeable, true) ? '?role=' . rawurlencode($r['code']) : ''], $matrix['roles']);
    $rows = array_map(fn ($p) => [e($p['description']), ...array_map(fn ($r) => isset($held[$r['code']][$p['code']]) ? '<span class="yes">' . icon('check') . 'Yes</span>' : '<span class="muted">No</span>', $matrix['roles'])], $matrix['permissions']);
    echo card('', data_table(['Permission', ...$columns], $rows, ['class' => 'matrix', 'caption' => 'What each role may do']), '', 'card-table');
endif;
page_end($actor, 'settings');
