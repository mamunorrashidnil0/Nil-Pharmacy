<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['settings']);
$fields = [
    'pharmacy_name' => 'Pharmacy name', 'address' => 'Address', 'phone' => 'Phone', 'license_no' => 'Drug license no',
    'currency' => 'Currency symbol', 'vat_percent' => 'VAT % (0 = no VAT)', 'expiry_alert_days' => 'Default expiry alert (days before)', 'invoice_footer' => 'Invoice footer text',
    'session_timeout_minutes' => 'Auto logout after inactivity (minutes)',
];
$mailFields = ['smtp_host' => 'SMTP host', 'smtp_port' => 'SMTP port', 'smtp_secure' => 'Security (tls / ssl)', 'smtp_user' => 'Email address (SMTP username)',
    'smtp_pass' => 'App password', 'smtp_from_name' => 'Sender name'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (post('action') === 'favicon') {
        try {
            $set = db()->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
            if ($fav = save_upload('favicon', 'public', 'favicon', ['image/png' => 'png', 'image/x-icon' => 'ico', 'image/vnd.microsoft.icon' => 'ico', 'image/jpeg' => 'jpg'])) {
                delete_upload(setting('favicon'));
                $set->execute(['favicon', $fav]); $set->execute(['favicon_ver', (string)time()]);
                log_activity('settings', 'Changed favicon');
                flash('success', 'Favicon updated. Refresh the page to see it in the browser tab.');
            } else flash('warning', 'Choose an image first.');
        } catch (RuntimeException $ex) { flash('danger', $ex->getMessage()); }
        redirect('settings.php');
    }
    if (post('action') === 'mail') {
        $st = db()->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        foreach ($mailFields as $k => $_) {
            $v = post($k);
            if ($k === 'smtp_pass' && $v === '') continue; // blank = keep the saved password
            if ($k === 'smtp_pass') $v = str_replace(' ', '', $v); // Gmail shows app passwords with spaces
            $st->execute([$k, $v]);
        }
        log_activity('settings', 'Updated email settings');
        flash('success', 'Email settings saved.');
        if (post('test_to') !== '') {
            try {
                setting('smtp_host', '', true); // reload the values just saved
                send_mail(post('test_to'), 'Test email from ' . setting('pharmacy_name'), "This is a test email. Email (OTP) is working.\n");
                flash('success', 'Test email sent to ' . post('test_to') . '.');
            } catch (Throwable $ex) {
                flash('danger', 'Test email failed: ' . $ex->getMessage());
            }
        }
        redirect('settings.php');
    } elseif (post('action') === 'sales') {
        save_setting('invoice_format', post('invoice_format') === 'thermal' ? 'thermal' : 'a4');
        save_setting('rx_photo_required', post('rx_photo_required') ? '1' : '0');
        save_setting('loyalty_enabled', post('loyalty_enabled') ? '1' : '0');
        save_setting('points_per_100', (string)max(0, min(100, round((float)post('points_per_100'), 2))));
        save_setting('point_value', (string)max(0, min(100, round((float)post('point_value'), 2))));
        log_activity('settings', 'Updated sale settings');
        flash('success', 'Sale settings saved.');
    } else {
        $st = db()->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        foreach ($fields as $k => $_) {
            $v = post($k);
            if (in_array($k, ['vat_percent', 'expiry_alert_days'], true)) $v = (string)max(0, (float)$v);
            if ($k === 'session_timeout_minutes') $v = (string)max(5, min(480, (int)$v ?: 30));
            $st->execute([$k, $v]);
        }
        log_activity('settings', 'Updated settings');
        flash('success', 'Settings saved.');
    }
    redirect('settings.php');
}
$pageTitle = 'Settings';
require __DIR__ . '/includes/header.php';
?>
<div class="grid g2">
<div class="card"><h3>Pharmacy info (shown on invoices)</h3>
  <form method="post"><?= csrf_field() ?>
    <?php foreach ($fields as $k => $l): ?><label><?= e($l) ?></label><input name="<?= $k ?>" value="<?= e(setting($k)) ?>"><br><br><?php endforeach; ?>
    <button class="btn">Save settings</button>
  </form>
  <h3 style="margin-top:22px">Sale settings</h3>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="sales">
    <label>Default invoice print</label>
    <select name="invoice_format"><option value="a4" <?= setting('invoice_format') !== 'thermal' ? 'selected' : '' ?>>A4 / normal printer</option><option value="thermal" <?= setting('invoice_format') === 'thermal' ? 'selected' : '' ?>>80mm thermal receipt printer</option></select><br><br>
    <label class="check-line"><input type="checkbox" name="rx_photo_required" value="1" <?= setting('rx_photo_required') === '1' ? 'checked' : '' ?>> Prescription photo is required when selling Rx medicine</label><br>
    <label class="check-line"><input type="checkbox" name="loyalty_enabled" value="1" <?= setting('loyalty_enabled') === '1' ? 'checked' : '' ?>> Loyalty points for customers</label>
    <div class="row">
      <div><label>Points earned per Tk 100</label><input type="number" step="0.5" min="0" name="points_per_100" value="<?= e(setting('points_per_100', '1')) ?>"></div>
      <div><label>Value of 1 point (Tk)</label><input type="number" step="0.5" min="0" name="point_value" value="<?= e(setting('point_value', '1')) ?>"></div>
    </div>
    <small class="muted">Example: 1 point per Tk 100 and 1 point = Tk 1 gives the customer 1% back. Regular customer discounts are set on the Customers page.</small><br><br>
    <button class="btn">Save sale settings</button>
  </form>
</div>
<div class="card"><h3>Favicon (browser tab icon)</h3>
  <p><?php if (favicon_url() !== ''): ?><img src="<?= e(favicon_url()) ?>" alt="" style="width:48px;height:48px;border:1px solid var(--bd);border-radius:8px;vertical-align:middle"> <span class="muted">Current icon</span><?php else: ?><span class="muted">No icon uploaded yet.</span><?php endif; ?></p>
  <form method="post" enctype="multipart/form-data" class="toolbar"><?= csrf_field() ?><input type="hidden" name="action" value="favicon">
    <input type="file" name="favicon" accept="image/png,image/x-icon,image/jpeg">
    <button class="btn">Save icon</button></form>
  <p class="muted">Upload a new image to replace the current icon. Square PNG or ICO works best (e.g. 64×64 or 256×256), max 3 MB.</p>
  <h3 style="margin-top:20px">Email for OTP codes</h3>
  <p class="muted">Used to send codes for first-time login and forgot password. With Gmail: turn on 2-Step Verification, then create an <b>App password</b> at myaccount.google.com/apppasswords and paste it here. Host smtp.gmail.com, port 587, security tls.</p>
  <?php if (!smtp_configured()): ?><div class="alert alert-warning">Email is not set up yet. Staff cannot receive OTP codes<?= APP_DEBUG ? ' (in development mode the code is shown on screen instead)' : '' ?>.</div><?php endif; ?>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="mail">
    <?php foreach ($mailFields as $k => $l): ?>
      <?php if ($k === 'smtp_pass'): ?><?= password_input('smtp_pass', $l . (setting('smtp_pass') !== '' ? ' (saved — leave blank to keep)' : '')) ?><br>
      <?php else: ?><label><?= e($l) ?></label><input name="<?= $k ?>" value="<?= e(setting($k)) ?>"><br><br><?php endif; ?>
    <?php endforeach; ?>
    <label>Send a test email to (optional)</label><input type="email" name="test_to" placeholder="e.g. name@example.com"><br><br>
    <button class="btn">Save email settings</button>
  </form>
  <h3 style="margin-top:20px">Backup</h3>
  <p class="muted">Automatic backup to Google Drive is set up on the <a href="backup.php">Backup</a> page.</p>
  <?php if ($user['role'] === 'admin'): ?>
  <div class="danger-zone">
    <h3>Reset app</h3>
    <p class="muted">Clear test data, all business data, or reset the whole app to a fresh install. A backup is made first.</p>
    <a class="btn red" href="reset.php">Open reset options</a>
  </div>
  <?php endif; ?>
</div>
</div>
<?php require __DIR__ . '/includes/footer.php';
