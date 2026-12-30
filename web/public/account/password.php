<?php
declare(strict_types=1);
require __DIR__ . '/../../app/bootstrap.php';

$actor = page_actor(allowTemporaryPassword: true);
$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        change_own_password($actor, $_POST['current_password'] ?? null, $_POST['new_password'] ?? null, $_POST['confirm_password'] ?? null);
        sign_in_session((int) $actor['id']);
        flash('success', 'Your password is changed. Any other device you were using is signed out.');
        redirect($actor['must_change_password'] ? '/' : '/account/index.php');
    } catch (AppError $e) {
        $error = $e;
        http_response_code($e->status);
    }
}
$fields = $error?->fields ?? [];
page_start($actor, $actor['must_change_password'] ? 'Choose your password' : 'Change password', 'account', '', $actor['must_change_password'] ? ['intro' => 'You signed in with a temporary password. Choose your own to continue.'] : ['back' => ['My account', '/account/index.php']]);
error_summary($error);
?>
<section class="card narrow">
  <form method="post">
    <?= csrf_field() ?>
    <input type="text" name="username" value="<?= e($actor['login_identifier']) ?>" autocomplete="username" hidden>
    <?= field('current_password', $actor['must_change_password'] ? 'Temporary password' : 'Current password', '', $fields, ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
    <?= field('new_password', 'New password', '', $fields, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password', 'minlength' => 12], 'At least 12 characters. A few unrelated words work well.') ?>
    <?= field('confirm_password', 'New password again', '', $fields, ['type' => 'password', 'required' => true, 'autocomplete' => 'new-password']) ?>
    <?= button('Save password', '', 'check') ?>
  </form>
</section>
<?php page_end($actor, 'account');
