<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['settings']);
if ($user['role'] !== 'admin') deny_access();

/** What each reset level removes. Tables are emptied in this order with foreign key checks off. */
const RESET_LEVELS = [
    'transactions' => [
        'title' => 'Clear transactions only',
        'desc'  => 'Deletes all sales, returns, purchases, supplier payments and returns, stock batches (stock becomes 0), stock adjustments, medicine requests, shift closings and the SMS log. Customer points go back to 0. Keeps medicines, suppliers, customers, categories, staff and settings. Use this after testing to start real selling with your own medicine list.',
        'tables' => ['sale_return_items', 'sale_returns', 'sale_items', 'sales', 'supplier_payments', 'purchase_items', 'purchases',
                     'stock_adjustments', 'supplier_returns', 'medicine_batches', 'medicine_requests', 'shift_closings', 'sms_log'],
    ],
    'data' => [
        'title' => 'Clear all business data',
        'desc'  => 'Everything above, plus all medicines, suppliers, customers and the activity log. Keeps staff accounts, categories and settings (pharmacy info, email, backup folder).',
        'tables' => ['sale_return_items', 'sale_returns', 'sale_items', 'sales', 'supplier_payments', 'purchase_items', 'purchases',
                     'stock_adjustments', 'supplier_returns', 'medicine_batches', 'medicine_requests', 'shift_closings', 'sms_log', 'medicines', 'suppliers', 'customers', 'activity_log'],
    ],
    'factory' => [
        'title' => 'Factory reset (full app)',
        'desc'  => 'Deletes everything: all data, all staff accounts (including yours), login history, photos, NID images and all settings. The app goes back to the first setup page, like a new install. Backup files are kept.',
        'tables' => ['sale_return_items', 'sale_returns', 'sale_items', 'sales', 'supplier_payments', 'purchase_items', 'purchases',
                     'stock_adjustments', 'supplier_returns', 'medicine_batches', 'medicine_requests', 'shift_closings', 'sms_log', 'medicines', 'suppliers', 'customers', 'categories',
                     'activity_log', 'password_otps', 'login_sessions', 'users', 'settings'],
    ],
];

/** Runs the INSERT statements for default settings and categories from database/schema.sql. */
function restore_defaults(): void
{
    $sql = (string)file_get_contents(__DIR__ . '/database/schema.sql');
    foreach (['settings', 'categories'] as $t) {
        if (preg_match('/INSERT INTO ' . $t . '\b.*?;\s*$/ms', $sql, $m)) db()->exec($m[0]);
    }
}

function clear_uploads(): void
{
    foreach (['private', 'public'] as $d) {
        foreach (glob(__DIR__ . "/uploads/$d/*") ?: [] as $f) {
            if (is_file($f)) @unlink($f);
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $level = (string)post('level');
    $row = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $row->execute([$user['id']]);
    $hash = (string)$row->fetchColumn();
    if (!isset(RESET_LEVELS[$level])) {
        flash('danger', 'Choose what to reset.');
    } elseif (trim((string)post('confirm_word')) !== 'RESET') {
        flash('danger', 'Type RESET (capital letters) in the confirm box.');
    } elseif (!password_verify((string)post('password'), $hash)) {
        log_activity('reset_failed', 'App reset refused: wrong admin password');
        flash('danger', 'Wrong password. Nothing was reset.');
    } else {
        // 1) Always make a backup first. If it fails, stop.
        try {
            setting('backup_dir', '', true);
            $file = run_backup('before app reset (' . $level . ')');
        } catch (Throwable $e) {
            flash('danger', 'Backup before reset failed, so nothing was reset: ' . $e->getMessage());
            redirect('reset.php');
        }
        // 2) Empty the tables
        $pdo = db();
        $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            foreach (RESET_LEVELS[$level]['tables'] as $t) $pdo->exec("TRUNCATE TABLE `$t`");
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
        if ($level === 'transactions') db()->exec('UPDATE customers SET points = 0');  // points came from the deleted sales
        if ($level === 'factory') {
            restore_defaults();
            clear_uploads();
            $_SESSION = [];
            session_regenerate_id(true);
            flash('success', "The app was reset to a fresh install. A backup of the old data was saved first: $file (in the backups folder" . (setting('backup_dir') ? ' and your Google Drive folder' : '') . '). Set up the pharmacy again below.');
            redirect('setup.php');
        }
        log_activity('app_reset', RESET_LEVELS[$level]['title'] . ". Backup made first: $file");
        flash('success', RESET_LEVELS[$level]['title'] . " done. A backup of the old data was saved first: $file");
        redirect('dashboard.php');
    }
    redirect('reset.php?level=' . urlencode($level));
}

$counts = [];
foreach (['sales', 'purchases', 'medicine_batches', 'medicines', 'suppliers', 'customers', 'users', 'medicine_requests'] as $t) {
    $counts[$t] = (int)db()->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
}
$sel = get('level') ?: 'transactions';
$pageTitle = 'Reset app';
require __DIR__ . '/includes/header.php';
?>
<div class="alert alert-danger"><b>Danger zone.</b> A reset deletes data. A full backup is always made automatically just before the reset, so you can bring the data back later from the Backup page (phpMyAdmin → Import).</div>
<div class="grid g2">
  <div class="card">
    <h3>Reset the app</h3>
    <form method="post" id="resetForm"><?= csrf_field() ?>
      <div class="reset-levels">
        <?php foreach (RESET_LEVELS as $k => $l): ?>
        <label class="reset-level <?= $k === 'factory' ? 'danger' : '' ?>">
          <input type="radio" name="level" value="<?= $k ?>" <?= $sel === $k ? 'checked' : '' ?>>
          <span><b><?= e($l['title']) ?></b><small><?= e($l['desc']) ?></small></span>
        </label>
        <?php endforeach; ?>
      </div>
      <label>Type <b>RESET</b> to confirm</label>
      <input name="confirm_word" autocomplete="off" placeholder="RESET" required><br><br>
      <?= password_input('password', 'Your admin password', false, 'required autocomplete="current-password"') ?>
      <br>
      <button class="btn red lg" data-confirm="Last check: delete this data now? A backup is made first.">Back up, then reset</button>
      <a class="btn sec lg" href="dashboard.php">Cancel</a>
    </form>
  </div>
  <div class="card">
    <h3>What is in the app now</h3>
    <table>
      <tr><td>Sales (invoices)</td><td class="num"><?= $counts['sales'] ?></td></tr>
      <tr><td>Purchases</td><td class="num"><?= $counts['purchases'] ?></td></tr>
      <tr><td>Stock batches</td><td class="num"><?= $counts['medicine_batches'] ?></td></tr>
      <tr><td>Medicine requests</td><td class="num"><?= $counts['medicine_requests'] ?></td></tr>
      <tr><td>Medicines</td><td class="num"><?= $counts['medicines'] ?></td></tr>
      <tr><td>Suppliers</td><td class="num"><?= $counts['suppliers'] ?></td></tr>
      <tr><td>Customers</td><td class="num"><?= $counts['customers'] ?></td></tr>
      <tr><td>Staff accounts</td><td class="num"><?= $counts['users'] ?></td></tr>
    </table>
    <h4>Good to know</h4>
    <ul class="muted" style="padding-left:18px;line-height:1.7">
      <li>Only the admin can open this page, and the admin password is checked again.</li>
      <li>Want a copy on your own? Make one on the <a href="backup.php">Backup</a> page and download it first.</li>
      <li>After a factory reset you will see the first setup page. Create the admin account again there.</li>
      <li>Undo: Backup page → download the backup made at the time of the reset → phpMyAdmin → Import.</li>
    </ul>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php';
