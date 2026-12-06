<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$st = db()->prepare('SELECT u.*, c.name AS created_by_name FROM users u LEFT JOIN users c ON c.id = u.created_by WHERE u.id = ?');
$st->execute([$user['id']]);
$me = $st->fetch();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new = (string)post('new_password');
    if (!password_verify((string)post('current_password'), (string)$me['password_hash'])) {
        flash('danger', 'Your current password is wrong.');
    } elseif ($er = password_error($new, (string)post('new_password2'), [$me['username'], $me['name']])) {
        flash('danger', $er);
    } elseif (password_verify($new, $me['password_hash'])) {
        flash('danger', 'The new password must be different from the current one.');
    } else {
        db()->prepare('UPDATE users SET password_hash = ?, password_changed_at = NOW() WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
        log_activity('password_change', 'Changed own password');
        flash('success', 'Your password has been changed.');
    }
    redirect('profile.php');
}
$hist = db()->prepare('SELECT * FROM login_sessions WHERE user_id = ? ORDER BY id DESC LIMIT 15');
$hist->execute([$me['id']]);
$hist = $hist->fetchAll();
$pageTitle = 'My Profile';
require __DIR__ . '/includes/header.php';
?>
<div class="grid g2">
  <div class="card">
    <div style="display:flex;gap:16px;align-items:center;margin-bottom:12px">
      <?= $me['photo'] ? '<img class="avatar lg" src="file.php?type=photo&id=' . (int)$me['id'] . '" alt="">' : '<span class="avatar lg ph">' . e(mb_strtoupper(mb_substr($me['name'], 0, 1))) . '</span>' ?>
      <h3 style="margin:0"><?= e($me['name']) ?> <span class="badge blue"><?= e(ROLE_LABELS[$me['role']]) ?></span></h3>
    </div>
    <dl class="info">
      <dt>Full name</dt><dd><?= e($me['name']) ?></dd>
      <dt>Username</dt><dd><?= e($me['username']) ?></dd>
      <dt>Role</dt><dd><?= e(ROLE_LABELS[$me['role']]) ?></dd>
      <dt>Email</dt><dd><?= e($me['email']) ?></dd>
      <dt>Phone</dt><dd><?= e($me['phone']) ?></dd>
      <dt>NID</dt><dd><?= e($me['nid'] ?: '—') ?></dd>
      <dt>NID image</dt><dd><?= $me['nid_image'] ? '<a href="file.php?type=nid&id=' . (int)$me['id'] . '" target="_blank"><img class="thumb" src="file.php?type=nid&id=' . (int)$me['id'] . '" alt="NID"></a>' : '—' ?></dd>
      <dt>My access</dt><dd><?= $me['role'] === 'admin' ? 'Full access' : e(implode(', ', array_map(fn($k) => PERMISSIONS[$k][0], user_permissions($me))) ?: 'Dashboard only') ?></dd>
      <dt>Address</dt><dd><?= e($me['address'] ?: '—') ?></dd>
      <dt>Account created</dt><dd><?= fmt_dt($me['created_at'] ?? null) ?><?= $me['created_by_name'] ? ' by ' . e($me['created_by_name']) : '' ?></dd>
      <dt>Last login</dt><dd><?= fmt_dt($me['last_login_at'] ?? null) ?></dd>
      <dt>Password changed</dt><dd><?= fmt_dt($me['password_changed_at'] ?? null) ?></dd>
    </dl>
    <p class="muted" style="margin-bottom:0">Only the admin can change these details, photo and NID image. Contact the admin if something is wrong.</p>
  </div>
  <div class="card">
    <h3>🔒 Change password</h3>
    <form method="post">
      <?= csrf_field() ?>
      <?= password_input('current_password', 'Current password', false, 'required autocomplete="current-password"') ?><br>
      <?= password_input('new_password', 'New password', true, 'required') ?><br>
      <?= password_input('new_password2', 'Retype new password', false, 'required data-match="new_password"') ?><br>
      <button class="btn">Update password</button>
    </form>
  </div>
</div>
<div class="card table-wrap">
  <h3>My recent logins</h3>
  <table><tr><th>Login time</th><th>Logout time</th><th>IP</th><th>Device</th></tr>
  <?php foreach ($hist as $h): ?><tr><td><?= fmt_dt($h['login_at'] ?? null) ?></td><td><?= e(session_logout_label($h)) ?></td><td><?= e($h['ip']) ?></td><td><small class="muted"><?= e(mb_substr((string)$h['user_agent'], 0, 70)) ?></small></td></tr><?php endforeach; ?>
  </table>
</div>
<?php require __DIR__ . '/includes/footer.php';
