<?php
require __DIR__ . '/includes/bootstrap.php';
if (get('timeout') && current_user()) {
    // Browser-side idle timer sent us here
    end_login_session('timeout', $_SESSION['last_seen'] ?? null);
    $_SESSION = [];
    session_regenerate_id(true);
    flash('warning', 'You were logged out because of inactivity. Please log in again.');
    redirect('login.php');
}
if (current_user()) redirect('dashboard.php');
if ((int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0) redirect('setup.php');
verify_csrf();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = post('username');
    $password = (string)post('password');
    $st = db()->prepare('SELECT * FROM users WHERE username = ?');
    $st->execute([$username]);
    $u = $st->fetch();

    if ($u && !$u['is_active']) {
        $error = 'This account is disabled. Please contact the admin.';
    } elseif ($u && $u['password_hash'] === null) {
        // Staff created by admin, logging in for the first time
        $_SESSION['otp_flow'] = ['mode' => 'setup', 'user_id' => (int)$u['id'], 'sent' => false];
        flash('info', 'Welcome! This is your first login. Verify your email to create your own password.');
        redirect('first_login.php');
    } elseif ($u && $u['locked_until'] && strtotime($u['locked_until']) > time()) {
        $error = 'Too many wrong passwords. Try again in ' . ceil((strtotime($u['locked_until']) - time()) / 60) . ' minute(s), or use "Forgot password".';
    } elseif ($u && password_verify($password, $u['password_hash'])) {
        if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
            db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($password, PASSWORD_DEFAULT), $u['id']]);
        }
        start_login_session((int)$u['id']);
        redirect('dashboard.php');
    } else {
        if ($u) {
            $fails = (int)$u['failed_logins'] + 1;
            $lock = $fails >= 5 ? date('Y-m-d H:i:s', time() + 15 * 60) : null;
            db()->prepare('UPDATE users SET failed_logins = ?, locked_until = ? WHERE id = ?')->execute([$lock ? 0 : $fails, $lock, $u['id']]);
        }
        $error = 'Wrong username or password.';
    }
}
$pageTitle = 'Login';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-card">
  <h1 class="auth-brand"><?php if (favicon_url() !== ''): ?><img src="<?= e(favicon_url()) ?>" alt=""><?php endif; ?><?= e(setting('pharmacy_name', 'Nil Pharmacy')) ?></h1>
  <p class="muted">Sign in to continue</p>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <label>Username</label>
    <input name="username" required autofocus value="<?= e(post('username')) ?>"><br><br>
    <?= password_input('password', 'Password', false, 'autocomplete="current-password"') ?>
    <button class="btn">Login</button>
  </form>
  <p style="display:flex;justify-content:space-between;margin-bottom:0">
    <a href="forgot_password.php">Forgot password?</a>
    <a href="first_login.php">First time login?</a>
  </p>
</div>
<?php require __DIR__ . '/includes/footer.php';
