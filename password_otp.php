<?php
// Shared flow for "First time login" (setup) and "Forgot password" (reset):
// 1) enter username/email  2) get a 6-digit code by email  3) enter code + new password
require_once __DIR__ . '/includes/bootstrap.php';
if (!isset($OTP_MODE)) redirect('login.php');
if (current_user()) redirect('profile.php');
verify_csrf();
$mode = $OTP_MODE;
$self = $mode === 'setup' ? 'first_login.php' : 'forgot_password.php';
$flow = $_SESSION['otp_flow'] ?? null;
if ($flow && $flow['mode'] !== $mode) $flow = null;
$error = ''; $notice = '';

$loadUser = function (int $id) {
    $st = db()->prepare('SELECT * FROM users WHERE id = ? AND is_active = 1');
    $st->execute([$id]);
    return $st->fetch() ?: null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $step = post('step');
    try {
        if ($step === 'identify') {
            $who = post('who');
            $st = db()->prepare('SELECT * FROM users WHERE (username = ? OR email = ?) AND is_active = 1');
            $st->execute([$who, $who]);
            $u = $st->fetch() ?: null;
            if ($mode === 'setup') {
                if (!$u) throw new RuntimeException('No active account with that username. Ask the admin to create your account.');
                if ($u['password_hash'] !== null) throw new RuntimeException('This account already has a password. Use "Forgot password" if you forgot it.');
            }
            $flow = ['mode' => $mode, 'user_id' => $u ? (int)$u['id'] : 0, 'sent' => false];
        }
        if ($step === 'identify' || $step === 'resend' || ($flow && !$flow['sent'] && $step === 'send')) {
            if (!$flow) throw new RuntimeException('Please start again.');
            $u = $flow['user_id'] ? $loadUser($flow['user_id']) : null;
            $flow['sent'] = true;
            $notice = $u ? send_otp($u, $mode) : 'If an account with that username or email exists, a 6-digit code has been sent to its email.';
        } elseif ($step === 'verify') {
            if (!$flow || !$flow['sent']) throw new RuntimeException('Please request a code first.');
            $u = $flow['user_id'] ? $loadUser($flow['user_id']) : null;
            $pass = (string)post('password');
            if ($u && ($er = password_error($pass, (string)post('password2'), [$u['username'], $u['name']]))) throw new RuntimeException($er);
            if (!$u || !verify_otp((int)$u['id'], $mode, post('code'))) throw new RuntimeException('Wrong or expired code. Check the email or press "Send a new code".');
            db()->prepare('UPDATE users SET password_hash = ?, password_changed_at = NOW(), failed_logins = 0, locked_until = NULL WHERE id = ?')
                ->execute([password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            db()->prepare('INSERT INTO activity_log (user_id, action, details, ip) VALUES (?, ?, ?, ?)')
                ->execute([$u['id'], $mode === 'setup' ? 'password_setup' : 'password_reset', $mode === 'setup' ? 'Set first password via email OTP' : 'Reset password via email OTP', $_SERVER['REMOTE_ADDR'] ?? null]);
            unset($_SESSION['otp_flow']);
            flash('success', $mode === 'setup' ? 'Your password is set. You can log in now.' : 'Your password has been reset. You can log in now.');
            redirect('login.php');
        } elseif ($step === 'restart') {
            $flow = null;
        }
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
    $_SESSION['otp_flow'] = $flow;
    if (!$flow) unset($_SESSION['otp_flow']);
}

$flowUser = ($flow && $flow['user_id']) ? $loadUser($flow['user_id']) : null;
$pageTitle = $mode === 'setup' ? 'First time login' : 'Forgot password';
require __DIR__ . '/includes/header.php';
?>
<div class="auth-card">
  <h1><?= $mode === 'setup' ? '👋 Set your password' : '🔑 Forgot password' ?></h1>
  <?php if ($error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>
  <?php if ($notice): ?><div class="alert alert-info"><?= e($notice) ?></div><?php endif; ?>

  <?php if (!$flow): ?>
    <p class="muted"><?= $mode === 'setup'
        ? 'Enter the username the admin gave you. We will email you a code to verify it is you.'
        : 'Enter your username or email. We will email you a 6-digit code.' ?></p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="step" value="identify">
      <label><?= $mode === 'setup' ? 'Username' : 'Username or email' ?></label><input name="who" required autofocus>
      <button class="btn">Send code</button>
    </form>
  <?php elseif (!$flow['sent']): ?>
    <p>Hello <b><?= e($flowUser['name'] ?? '') ?></b>. We will send a 6-digit code to <b><?= e(mask_email($flowUser['email'] ?? '')) ?></b>.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="step" value="send"><button class="btn">Send code to my email</button></form>
  <?php else: ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="step" value="verify">
      <label>6-digit code from email</label><input name="code" required inputmode="numeric" maxlength="6" pattern="[0-9]{6}" autocomplete="one-time-code" autofocus><br><br>
      <?= password_input('password', 'New password', true, 'required') ?><br>
      <?= password_input('password2', 'Retype new password', false, 'required data-match="password"') ?>
      <button class="btn"><?= $mode === 'setup' ? 'Set password' : 'Reset password' ?></button>
    </form>
    <form method="post" style="margin-top:10px"><?= csrf_field() ?><input type="hidden" name="step" value="resend"><button class="link">Send a new code</button></form>
  <?php endif; ?>
  <p style="display:flex;justify-content:space-between;margin-bottom:0">
    <a href="login.php">← Back to login</a>
    <?php if ($flow): ?><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="step" value="restart"><button class="link">Start over</button></form><?php endif; ?>
  </p>
</div>
<?php require __DIR__ . '/includes/footer.php';
