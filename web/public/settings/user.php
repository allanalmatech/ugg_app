<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor('users.view');
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$user = $id === '' ? null : find_user($actor, $id);
if (!$user) {
    require_permission($actor, 'users.manage');
}
$manage = can($actor, 'users.manage');
$isSelf = $user && $user['public_id'] === $actor['public_id'];
$values = $user ?? ['name' => '', 'login_identifier' => '', 'status' => 'active', 'row_version' => 1];
$chosen = $user ? array_map('expiry_day', $user['role_grants']) : [];
$error = null;
$issued = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (($_POST['action'] ?? '') === 'reset') {
            $issued = $user ? admin_reset_password($actor, $user['public_id']) : null;
            $values = $user = find_user($actor, $id);
        } elseif ($user) {
            update_user($actor, $user['public_id'], $_POST);
            flash('success', 'Account saved.');
            redirect('/settings/user.php?id=' . $user['public_id']);
        } else {
            [$newId, $password] = create_user($actor, $_POST);
            // Kept in the session for one page view so that reloading cannot create a second account.
            $_SESSION['issued_password'] = [$newId, $password];
            redirect('/settings/user.php?id=' . $newId);
        }
    } catch (ValidationError | ConflictError $e) {
        $error = $e;
        http_response_code($e->status);
        foreach (['name', 'login_identifier', 'status', 'row_version'] as $field) {
            $values[$field] = is_string($_POST[$field] ?? null) ? $_POST[$field] : $values[$field];
        }
        if (!$isSelf) {
            $chosen = [];
            foreach (is_array($_POST['roles'] ?? null) ? array_filter($_POST['roles'], 'is_string') : [] as $code) {
                $day = is_array($_POST['expires'] ?? null) ? ($_POST['expires'][$code] ?? '') : '';
                $chosen[$code] = is_string($day) ? $day : '';
            }
        }
    }
}
if (isset($_SESSION['issued_password'])) {
    if ($_SESSION['issued_password'][0] === $id) {
        $issued = $_SESSION['issued_password'][1];
    }
    unset($_SESSION['issued_password']);
}
$fields = $error?->fields ?? [];
$lock = $manage ? [] : ['disabled' => true];
page_start($actor, $user ? $user['name'] : 'Add account', 'settings', 'users', ['back' => ['Sign-in accounts', '/settings/users.php'], 'status' => $user ? ($user['status'] === 'active' ? badge('Active', 'good') : badge('Disabled', 'bad')) : '']);
error_summary($error);
if ($issued !== null) {
    echo notice('success', '<p><strong>Temporary password:</strong> <code class="secret">' . e($issued) . '</code></p><p>Give it to ' . e($user['name']) . ' privately. It is shown only once, works for ' . TEMP_PASSWORD_DAYS . ' days, and must be changed at first sign-in.</p>');
}
?>
<section class="card">
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="row_version" value="<?= e($values['row_version']) ?>">
    <div class="form-grid">
      <?= field('name', 'Full name', $values['name'], $fields, ['required' => true, 'maxlength' => 120, 'autocomplete' => 'off'] + $lock) ?>
      <?= field('login_identifier', 'Sign-in name', $values['login_identifier'], $fields, ['required' => true, 'maxlength' => 100, 'autocomplete' => 'off', 'autocapitalize' => 'none', 'spellcheck' => 'false'] + $lock, 'A username, email address or phone number.') ?>
    </div>
    <?php $lockAccess = !$manage || $isSelf ? ' disabled' : ''; ?>
    <fieldset<?= isset($fields['roles']) ? ' aria-describedby="f-roles-error"' : '' ?>>
      <legend>Roles</legend>
      <?php if ($isSelf && $manage): ?><p class="hint">You cannot change your own roles or status. Another administrator can.</p><?php endif ?>
      <?= field_error('roles', $fields) ?>
      <?php foreach (all_roles() as $role): $code = $role['code']; ?>
      <div class="role-row">
        <label class="check"><input type="checkbox" name="roles[]" value="<?= e($code) ?>"<?= isset($chosen[$code]) ? ' checked' : '' ?><?= $lockAccess ?>>
          <span><strong><?= e($role['name']) ?></strong><br><span class="muted"><?= e($role['description']) ?></span></span></label>
        <?php if (!$role['is_protected']): ?>
        <div class="field"><label for="x-<?= e($code) ?>"><span class="visually-hidden"><?= e($role['name']) ?>: </span>Last day of access<?= $role['requires_expiry'] ? '' : ' (optional)' ?></label>
          <input id="x-<?= e($code) ?>" type="date" name="expires[<?= e($code) ?>]" value="<?= e($chosen[$code] ?? '') ?>"<?= $lockAccess ?>></div>
        <?php endif ?>
      </div>
      <?php endforeach ?>
    </fieldset>
    <div class="field"><label for="f-member">Group member <span class="optional">(if this person is one)</span></label><p class="hint">Lets them see their own contributions, fines and statement.</p>
      <select id="f-member" name="member"<?= $lockAccess ?>><option value=""></option><?php $linked = is_string($_POST['member'] ?? null) ? $_POST['member'] : (reference_label('member', $user['member_id'] ?? null)['id'] ?? ''); foreach (array_column(rows('SELECT public_id, CONCAT(full_name, \' (\', member_code, \')\') AS label FROM members ORDER BY full_name'), 'label', 'public_id') as $mid => $label): ?><option value="<?= e($mid) ?>"<?= $mid === $linked ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach ?></select><?= field_error('member', $fields) ?></div>
    <?php if ($user): ?>
    <div class="field"><label for="f-status">Status</label>
      <select id="f-status" name="status"<?= $lockAccess ?>>
        <option value="active"<?= $values['status'] === 'active' ? ' selected' : '' ?>>Active</option>
        <option value="disabled"<?= $values['status'] === 'disabled' ? ' selected' : '' ?>>Disabled (cannot sign in, history is kept)</option>
      </select><?= field_error('status', $fields) ?></div>
    <?php endif ?>
    <?php if ($manage): ?><div class="form-actions"><?= button($user ? 'Save account' : 'Create account', '', 'check') ?></div><?php endif ?>
  </form>
</section>
<?php
if ($user && $manage && !$isSelf && $user['status'] === 'active') {
    $about = 'This signs ' . $user['name'] . ' out everywhere and issues a new temporary password.';
    echo card('Reset password', '<p>' . e($about) . '</p><form method="post" class="steps"' . attributes(confirm_attributes('Reset the password?', $about, 'Reset password', true)) . '>' . csrf_field() . '<input type="hidden" name="action" value="reset">' . button('Reset password', 'danger', 'key-round') . '</form>');
}
page_end($actor, 'settings');
