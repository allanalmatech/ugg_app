<?php
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

if (session_actor()) {
    redirect('/');
}
$error = null;
$login = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $login = is_string($_POST['login_identifier'] ?? null) ? mb_substr($_POST['login_identifier'], 0, 100) : '';
    try {
        $userId = authenticate($login, $_POST['password'] ?? null, 'web');
        $next = safe_return_path($_SESSION['after_login'] ?? null);
        sign_in_session($userId);
        redirect($next === '/dashboard.php' ? '/' : $next);
    } catch (AppError $e) {
        $error = $e;
        http_response_code($e->status);
        foreach ($e->headers as $name => $value) {
            header("$name: $value");
        }
    }
}
html_head('Sign in', 'signin');
?>
<aside class="signin-side">
  <p class="brand"><span class="brand-mark" aria-hidden="true">UGG</span> <?= e(group_settings()['group_name']) ?></p>
  <img src="/assets/round.svg" alt="" width="300" height="300">
  <div><p class="signin-line">The group's book, kept in one place.</p><p>Private to the group. This system records money. It never moves it.</p></div>
</aside>
<main id="main"><div class="signin-form">
  <h1>Sign in</h1>
  <?php render_notice(); error_summary($error); ?>
  <form method="post">
    <?= csrf_field() ?>
    <?= field('login_identifier', 'Sign-in name', $login, [], ['required' => true, 'autocomplete' => 'username', 'autocapitalize' => 'none', 'spellcheck' => 'false', 'maxlength' => 100, 'autofocus' => true]) ?>
    <?= field('password', 'Password', '', [], ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password', 'maxlength' => 512]) ?>
    <?= button('Sign in') ?>
  </form>
  <p class="muted">Forgot your password? Ask a system administrator for a temporary one.</p>
</div></main></body></html>
