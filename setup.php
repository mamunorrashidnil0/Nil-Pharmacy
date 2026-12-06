<?php
// First-time setup: creates the owner/admin account and sets up email. Only works while there are no users.
require __DIR__ . '/includes/bootstrap.php';
if ((int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0) {
    redirect('login.php');
}
verify_csrf();
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = post('name'); $username = post('username'); $email = post('email'); $phone = post('phone'); $nid = post('nid');
    $pass = (string)post('password');
    $smtpUser = post('smtp_user'); $smtpPass = str_replace(' ', '', (string)post('smtp_pass'));
    if ($name === '') $errors[] = 'Name is required.';
    if (!valid_username($username)) $errors[] = 'Username must be 3-50 letters, numbers, dot or underscore.';
    if (!valid_email($email)) $errors[] = 'Enter a valid email address.';
    if (!valid_phone($phone)) $errors[] = 'Phone must be 11 digits and start with 013-019.';
    if ($nid !== '' && !valid_nid($nid)) $errors[] = 'Invalid NID. It must be exactly 10 digits.';
    if ($er = password_error($pass, (string)post('password2'), [$username, $name])) $errors[] = $er;
    if (!valid_email($smtpUser)) $errors[] = 'Email setup: enter the Gmail (or other) address that will send OTP codes.';
    if ($smtpPass === '') $errors[] = 'Email setup: the app password is required.';
    if (($_FILES['favicon']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) $errors[] = 'Please upload the pharmacy favicon / logo icon.';
    if (post('smtp_host') === '' || (int)post('smtp_port') <= 0) $errors[] = 'Email setup: SMTP host and port are required.';

    if (!$errors) {
        $set = db()->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        foreach (['smtp_host' => post('smtp_host'), 'smtp_port' => (string)(int)post('smtp_port'), 'smtp_secure' => post('smtp_secure') === 'ssl' ? 'ssl' : 'tls',
                  'smtp_user' => $smtpUser, 'smtp_pass' => $smtpPass, 'smtp_from_name' => post('pharmacy_name') ?: 'Nil Pharmacy',
                  'pharmacy_name' => post('pharmacy_name') ?: 'Nil Pharmacy'] as $k => $v) {
            $set->execute([$k, $v]);
        }
        setting('smtp_host', '', true);
        // Prove that email works before finishing, so OTP / forgot password will work later
        $skip = APP_DEBUG && post('skip_test');
        if (!$skip) {
            try {
                send_mail($email, 'Nil Pharmacy setup: email is working', "Hello $name,\n\nEmail is set up correctly. Staff will receive their OTP codes from this address.\n");
            } catch (Throwable $ex) {
                $errors[] = 'Could not send a test email: ' . $ex->getMessage() . ' Check the email address and app password.';
            }
        }
    }
    if (!$errors) {
        try {
            if ($fav = save_upload('favicon', 'public', 'favicon', ['image/png' => 'png', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico', 'image/jpeg' => 'jpg'])) {
                $set->execute(['favicon', $fav]);
                $set->execute(['favicon_ver', (string)time()]);
            }
        } catch (RuntimeException $ex) { $errors[] = 'Favicon: ' . $ex->getMessage(); }
    }
    if (!$errors) {
        db()->prepare("INSERT INTO users (name, username, email, phone, nid, role, password_hash, password_changed_at) VALUES (?, ?, ?, ?, ?, 'admin', ?, NOW())")
            ->execute([$name, $username, $email, $phone, $nid ?: null, password_hash($pass, PASSWORD_DEFAULT)]);
        flash('success', 'Setup complete. Please log in.');
        redirect('login.php');
    }
}
$pageTitle = 'Setup';
$wideAuth = true;
require __DIR__ . '/includes/header.php';
?>
<div style="text-align:center;margin-bottom:18px">
  <h1 style="color:var(--pri);margin:0">Welcome! Let's set up your pharmacy</h1>
  <p class="muted" style="margin:6px 0 0">Create the main admin (owner) account and connect email. Fields with <span class="req">*</span> are required.</p>
</div>
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<form method="post" enctype="multipart/form-data">
  <?= csrf_field() ?>
  <div class="setup-grid">
    <section>
      <h3><span class="num">1</span> Pharmacy</h3>
      <div class="fld"><label>Pharmacy name</label><input name="pharmacy_name" value="<?= e(post('pharmacy_name', 'Nil Pharmacy')) ?>"></div>
      <div class="fld"><label>Favicon / logo icon <span class="req">*</span></label>
        <div class="fav-pick"><img id="favPrev" alt="" hidden><input type="file" name="favicon" id="favIn" accept="image/png,image/x-icon,image/jpeg" required></div>
        <small class="muted">Square PNG, ICO or JPG, max 3 MB. Shown in the browser tab, the menu and the login page.<?= $_SERVER['REQUEST_METHOD'] === 'POST' ? ' Please choose the file again.' : '' ?></small></div>
    </section>
    <section>
      <h3><span class="num">2</span> Admin account</h3>
      <div class="two">
        <div class="fld"><label>Full name <span class="req">*</span></label><input name="name" required value="<?= e(post('name')) ?>"></div>
        <div class="fld"><label>Username <span class="req">*</span></label><input name="username" required placeholder="e.g. nil.admin" value="<?= e(post('username')) ?>"></div>
        <div class="fld"><label>Email <span class="req">*</span></label><input type="email" name="email" required data-check="email" placeholder="e.g. name@example.com" value="<?= e(post('email')) ?>"></div>
        <div class="fld"><label>Phone <span class="req">*</span></label><input name="phone" required data-check="phone" inputmode="numeric" placeholder="01XXXXXXXXX" value="<?= e(post('phone')) ?>"></div>
      </div>
      <div class="fld"><label>NID</label><input name="nid" data-check="nid" inputmode="numeric" placeholder="e.g. 1234567890" value="<?= e(post('nid')) ?>"></div>
    </section>
    <section>
      <h3><span class="num">3</span> Password</h3>
      <div class="fld"><?= password_input('password', 'Password *', true, 'required') ?></div>
      <div class="fld"><?= password_input('password2', 'Retype password *', false, 'required data-match="password"') ?></div>
    </section>
    <section>
      <h3><span class="num">4</span> Email for OTP codes <span class="req">*</span></h3>
      <p class="muted" style="margin-top:0">Staff get first-login and forgot-password codes from this email. Gmail: turn on 2-Step Verification, open myaccount.google.com/apppasswords, create an app password and paste it here. A test email goes to your admin email.</p>
      <div class="two">
        <div class="fld"><label>SMTP host <span class="req">*</span></label><input name="smtp_host" required value="<?= e(post('smtp_host', 'smtp.gmail.com')) ?>"></div>
        <div class="fld" style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
          <div><label>Port <span class="req">*</span></label><input name="smtp_port" required inputmode="numeric" value="<?= e(post('smtp_port', '587')) ?>"></div>
          <div><label>Security</label><select name="smtp_secure"><option value="tls">TLS</option><option value="ssl" <?= post('smtp_secure') === 'ssl' ? 'selected' : '' ?>>SSL</option></select></div>
        </div>
        <div class="fld"><label>Sending email address <span class="req">*</span></label><input type="email" name="smtp_user" required data-check="email" placeholder="e.g. yourpharmacy@gmail.com" value="<?= e(post('smtp_user')) ?>"></div>
        <div class="fld"><?= password_input('smtp_pass', 'App password *', false, 'required placeholder="16-character app password"') ?></div>
      </div>
      <?php if (APP_DEBUG): ?><label style="font-weight:400"><input type="checkbox" name="skip_test" value="1"> Skip the test email (development only)</label><?php endif; ?>
    </section>
  </div>
  <div style="text-align:center;margin-top:18px"><button class="btn lg" style="min-width:260px">Finish setup</button></div>
</form>
<script>
document.getElementById('favIn').addEventListener('change', function () {
  const f = this.files[0], img = document.getElementById('favPrev');
  if (f) { img.src = URL.createObjectURL(f); img.hidden = false; } else { img.hidden = true; }
});
</script>
<?php require __DIR__ . '/includes/footer.php';
