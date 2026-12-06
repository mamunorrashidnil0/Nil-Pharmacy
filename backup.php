<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['backup']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    try {
        if ($action === 'save') {
            $dir = trim((string)post('backup_dir'));
            if ($dir !== '') {
                if (!is_dir($dir) && !@mkdir($dir, 0775, true)) throw new RuntimeException("The folder could not be found or created: $dir. Please check the path and try again.");
                $probe = rtrim($dir, "\\/") . DIRECTORY_SEPARATOR . '.write_test_' . bin2hex(random_bytes(3));
                if (@file_put_contents($probe, 'ok') === false) throw new RuntimeException("The application does not have permission to write to: $dir");
                @unlink($probe);
            }
            save_setting('backup_dir', $dir);
            save_setting('backup_enabled', post('backup_enabled') ? '1' : '0');
            save_setting('backup_interval_minutes', (string)max(1, min(1440, (int)post('backup_interval_minutes'))));
            save_setting('backup_keep', (string)max(3, min(365, (int)post('backup_keep'))));
            log_activity('backup_settings', 'Updated backup settings');
            flash('success', 'Backup settings have been saved.');
            setting('backup_dir', '', true);
            if (post('backup_enabled')) { $n = run_backup('first backup after setup'); flash('success', "Initial backup created successfully: $n"); }
        } elseif ($action === 'now') {
            setting('backup_dir', '', true);
            $n = run_backup('manual');
            flash('success', "Backup created successfully: $n");
        }
    } catch (RuntimeException $e) {
        flash('danger', $e->getMessage());
    }
    redirect('backup.php');
}

if (($dl = get('download')) !== '') {
    $name = basename($dl);
    $path = __DIR__ . '/backups/' . $name;
    if (!preg_match('/^nil_pharmacy_[0-9_-]+\.sql$/', $name) || !is_file($path)) { flash('danger', 'The requested backup file could not be found.'); redirect('backup.php'); }
    log_activity('backup_download', "Downloaded $name");
    header('Content-Type: application/sql');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

$files = glob(__DIR__ . '/backups/nil_pharmacy_*.sql') ?: [];
rsort($files);
$dir = setting('backup_dir', '', true);
$err = setting('last_backup_error');
$pageTitle = 'Backup';
require __DIR__ . '/includes/header.php';
?>
<div class="grid g3">
  <div class="stat <?= setting('backup_enabled') === '1' ? 'grn' : 'red' ?>"><div class="lbl">Automatic backup</div><div class="val"><?= setting('backup_enabled') === '1' ? 'Enabled' : 'Disabled' ?></div></div>
  <div class="stat"><div class="lbl">Last successful backup</div><div class="val" style="font-size:18px"><?= setting('last_backup_at') ? fmt_dt(setting('last_backup_at')) : 'No backup yet' ?></div></div>
  <div class="stat"><div class="lbl">Backup destination</div><div class="val" style="font-size:14px;word-break:break-all"><?= e($dir ?: 'Not configured') ?></div></div>
</div><br>
<?php if ($err): ?><div class="alert alert-danger"><?= e($err) ?></div><?php endif; ?>
<div class="grid g2">
  <div class="card">
    <h3>Google Drive Backup</h3>
    <p class="muted" style="margin-top:0">Your data is backed up automatically to a Google Drive folder on this computer and synchronised to the cloud by Google Drive for desktop.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
      <label class="check-line"><input type="checkbox" name="backup_enabled" value="1" <?= setting('backup_enabled') === '1' ? 'checked' : '' ?>> Enable automatic backup</label><br>
      <label>Backup folder (full path)</label>
      <input name="backup_dir" value="<?= e($dir) ?>" placeholder="e.g. G:\My Drive\Nil Pharmacy Backup"><br><br>
      <div class="row">
        <div><label>Backup frequency</label><select name="backup_interval_minutes">
          <?php foreach ([1 => 'Every minute (near real time)', 5 => 'Every 5 minutes', 15 => 'Every 15 minutes', 30 => 'Every 30 minutes', 60 => 'Every hour', 360 => 'Every 6 hours', 1440 => 'Once a day'] as $k => $l): ?>
            <option value="<?= $k ?>" <?= (int)setting('backup_interval_minutes', '30') === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
          <small class="muted">A backup is created only when data has changed.</small></div>
        <div><label>Retention</label><select name="backup_keep">
          <?php foreach ([10, 30, 60, 90, 180, 365] as $k): ?><option value="<?= $k ?>" <?= (int)setting('backup_keep', '30') === $k ? 'selected' : '' ?>>Keep latest <?= $k ?> backups</option><?php endforeach; ?></select>
          <small class="muted">Older backups are removed automatically.</small></div>
      </div><br>
      <button class="btn">Save settings</button>
    </form>
    <h4>Initial setup (one time)</h4>
    <ol class="steps muted">
      <li>Install <b>Google Drive for desktop</b> on this computer and sign in with the Google account to be used for backups.</li>
      <li>In File Explorer, Google Drive appears as a separate drive (usually <b>G:</b>) containing <b>My Drive</b>.</li>
      <li>Create a folder there, for example <b>G:\My Drive\Nil Pharmacy Backup</b>, and enter its full path above.</li>
      <li>Enable automatic backup and select <b>Save settings</b>. The first backup is created immediately.</li>
    </ol>
    <p class="muted">Once configured, every change to the data (sales, purchases, stock adjustments, staff records, etc.) is backed up according to the selected frequency. Staff photos and NID images are included. If the folder is temporarily unavailable, the backup is kept in the application and retried automatically.</p>
  </div>
  <div class="card">
    <h3>Backup Files <form method="post" class="inline" style="float:right"><?= csrf_field() ?><input type="hidden" name="action" value="now"><button class="btn sm">Back up now</button></form></h3>
    <table><tr><th>File name</th><th class="num">Size</th><th></th></tr>
      <?php foreach (array_slice($files, 0, 50) as $f): $n = basename($f); ?>
      <tr><td><small><?= e($n) ?></small></td><td class="num"><?= number_format(filesize($f) / 1024, 1) ?> KB</td><td class="actions"><a class="btn sm sec" href="?download=<?= e(urlencode($n)) ?>">Download</a></td></tr>
      <?php endforeach; if (!$files): ?><tr><td colspan="3" class="muted">No backup files available.</td></tr><?php endif; ?>
    </table>
    <h4>Restoring a backup</h4>
    <ol class="steps muted">
      <li>Open <b>phpMyAdmin</b> → <b>Import</b>.</li>
      <li>Select the backup <b>.sql</b> file and click <b>Go</b>.</li>
      <li>To restore staff photos and NID images, copy the <b>uploads</b> folder from the backup folder into the application folder.</li>
    </ol>
    <p class="muted"><b>Note:</b> Restoring replaces all current data with the data in the selected backup.</p>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php';
