<?php
// SMS settings, test, refill reminders and SMS log (admin)
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['settings']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $a = post('action');
    if ($a === 'save') {
        $url = trim((string)post('sms_api_url'));
        if ($url !== '' && !preg_match('#^https?://#i', $url)) { flash('danger', 'The gateway URL must start with http:// or https://'); redirect('sms.php'); }
        if ($url !== '' && post('sms_method') === 'GET' && (!str_contains($url, '{to}') || !str_contains($url, '{message}'))) { flash('danger', 'For GET, the URL must contain {to} and {message}.'); redirect('sms.php'); }
        foreach (['sms_api_url' => $url, 'sms_method' => post('sms_method') === 'POST' ? 'POST' : 'GET', 'sms_post_body' => trim((string)post('sms_post_body')),
                  'sms_enabled' => post('sms_enabled') ? '1' : '0', 'sms_on_sale' => post('sms_on_sale') ? '1' : '0', 'sms_reminders' => post('sms_reminders') ? '1' : '0',
                  'sms_sale_template' => trim((string)post('sms_sale_template')), 'sms_reminder_template' => trim((string)post('sms_reminder_template'))] as $k => $v) {
            save_setting($k, $v);
        }
        setting('sms_enabled', '', true);
        log_activity('settings', 'Updated SMS settings');
        flash('success', 'SMS settings saved.');
    } elseif ($a === 'test') {
        $to = preg_replace('/\D/', '', (string)post('test_to'));
        if (!valid_phone($to)) flash('danger', 'Enter a valid 11-digit mobile number.');
        else {
            $ok = send_sms($to, 'Test SMS from ' . setting('pharmacy_name', 'Nil Pharmacy') . '. SMS is working.', 'test');
            $last = db()->query('SELECT response FROM sms_log ORDER BY id DESC LIMIT 1')->fetchColumn();
            flash($ok ? 'success' : 'danger', ($ok ? 'Test SMS sent. ' : 'Test SMS failed. ') . 'Gateway answer: ' . $last);
        }
    } elseif ($a === 'remind_now') {
        $sid = (int)post('sale_id');
        $st = db()->prepare('SELECT s.id, s.invoice_no, c.name, c.phone FROM sales s JOIN customers c ON c.id = s.customer_id WHERE s.id = ?');
        $st->execute([$sid]);
        if ($r = $st->fetch()) {
            $ok = send_sms($r['phone'], sms_fill(setting('sms_reminder_template'), ['name' => $r['name'], 'invoice' => $r['invoice_no']]), 'reminder', (int)$r['id']);
            if ($ok) db()->prepare('UPDATE sales SET reminder_sent_at = NOW() WHERE id = ?')->execute([$sid]);
            flash($ok ? 'success' : 'danger', $ok ? 'Reminder sent.' : 'Reminder could not be sent. See the SMS log below.');
        }
    } elseif ($a === 'remind_cancel') {
        db()->prepare('UPDATE sales SET reminder_date = NULL WHERE id = ? AND reminder_sent_at IS NULL')->execute([(int)post('sale_id')]);
        flash('success', 'Reminder cancelled.');
    }
    redirect('sms.php');
}

$upcoming = db()->query('SELECT s.id, s.invoice_no, s.reminder_date, c.name, c.phone FROM sales s JOIN customers c ON c.id = s.customer_id
  WHERE s.reminder_date IS NOT NULL AND s.reminder_sent_at IS NULL ORDER BY s.reminder_date LIMIT 100')->fetchAll();
$log = db()->query('SELECT * FROM sms_log ORDER BY id DESC LIMIT 100')->fetchAll();
$pageTitle = 'SMS';
require __DIR__ . '/includes/header.php';
?>
<div class="grid g2">
  <div class="card">
    <h3>SMS gateway</h3>
    <p class="muted" style="margin-top:0">Works with any Bangladeshi SMS provider that has an HTTP API (for example sms.net.bd, BulkSMSBD, Alpha SMS, MiM SMS). Copy the "send SMS" URL from your provider's panel and put <code>{to}</code> where the number goes and <code>{message}</code> where the text goes. Numbers are sent as 8801XXXXXXXXX.</p>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
      <label class="check-line"><input type="checkbox" name="sms_enabled" value="1" <?= setting('sms_enabled') === '1' ? 'checked' : '' ?>> Enable SMS</label><br>
      <div class="row" style="grid-template-columns:120px 1fr">
        <div><label>Method</label><select name="sms_method" id="smsMethod"><option <?= setting('sms_method') !== 'POST' ? 'selected' : '' ?>>GET</option><option <?= setting('sms_method') === 'POST' ? 'selected' : '' ?>>POST</option></select></div>
        <div><label>Gateway URL</label><input name="sms_api_url" value="<?= e(setting('sms_api_url')) ?>" placeholder="https://api.example.com/sendsms?api_key=YOUR_KEY&to={to}&msg={message}"></div>
      </div>
      <div id="postBody" <?= setting('sms_method') === 'POST' ? '' : 'hidden' ?>><label>POST body (form fields)</label><input name="sms_post_body" value="<?= e(setting('sms_post_body')) ?>" placeholder="api_key=YOUR_KEY&to={to}&msg={message}"><br><br></div>
      <label class="check-line"><input type="checkbox" name="sms_on_sale" value="1" <?= setting('sms_on_sale') === '1' ? 'checked' : '' ?>> Send an SMS to the customer after each sale (when a phone number is given)</label>
      <label>Sale SMS text</label><textarea name="sms_sale_template" rows="2"><?= e(setting('sms_sale_template')) ?></textarea>
      <small class="muted">You can use {pharmacy} {name} {invoice} {total} {points}</small><br><br>
      <label class="check-line"><input type="checkbox" name="sms_reminders" value="1" <?= setting('sms_reminders') === '1' ? 'checked' : '' ?>> Send refill reminders automatically on the chosen day</label>
      <label>Reminder SMS text</label><textarea name="sms_reminder_template" rows="2"><?= e(setting('sms_reminder_template')) ?></textarea>
      <small class="muted">You can use {pharmacy} {name} {invoice}</small><br><br>
      <button class="btn">Save SMS settings</button>
    </form>
    <h4>Send a test SMS</h4>
    <form method="post" class="toolbar"><?= csrf_field() ?><input type="hidden" name="action" value="test">
      <div><label>Mobile number</label><input name="test_to" data-check="phone" inputmode="numeric" placeholder="01XXXXXXXXX"></div><button class="btn sec">Send test</button></form>
  </div>
  <div class="card table-wrap">
    <h3>Upcoming refill reminders</h3>
    <p class="muted" style="margin-top:0">Set in New Sale ("Refill reminder SMS"). They are sent automatically on the day when SMS is on.</p>
    <table><tr><th>Date</th><th>Customer</th><th>Invoice</th><th></th></tr>
      <?php foreach ($upcoming as $r): ?><tr><td><?= fmt_date($r['reminder_date']) ?></td><td><?= e($r['name']) ?><br><small class="muted"><?= e($r['phone']) ?></small></td>
        <td><a href="sale_view.php?id=<?= $r['id'] ?>"><?= e($r['invoice_no']) ?></a></td>
        <td class="actions"><div class="row-actions"><form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="sale_id" value="<?= $r['id'] ?>"><button class="btn sm sec" name="action" value="remind_now">Send now</button><button class="btn sm sec" name="action" value="remind_cancel" data-confirm="Cancel this reminder?">Cancel</button></form></div></td></tr><?php endforeach; ?>
      <?php if (!$upcoming): ?><tr><td colspan="4" class="muted">No reminders waiting.</td></tr><?php endif; ?>
    </table>
  </div>
</div>
<div class="card table-wrap">
  <h3>SMS log</h3>
  <table><tr><th>Time</th><th>To</th><th>Type</th><th>Message</th><th>Status</th></tr>
    <?php foreach ($log as $l): ?><tr><td><?= fmt_dt($l['created_at']) ?></td><td><?= e($l['phone']) ?></td><td><?= e(ucfirst($l['kind'])) ?></td><td><small><?= e($l['message']) ?></small></td>
      <td><span class="badge <?= $l['status'] === 'sent' ? 'grn' : 'red' ?>"><?= e(ucfirst($l['status'])) ?></span><br><small class="muted"><?= e(mb_substr((string)$l['response'], 0, 80)) ?></small></td></tr><?php endforeach; ?>
    <?php if (!$log): ?><tr><td colspan="5" class="muted">No SMS sent yet.</td></tr><?php endif; ?>
  </table>
</div>
<script>document.getElementById('smsMethod').addEventListener('change', e => { document.getElementById('postBody').hidden = e.target.value !== 'POST'; });</script>
<?php require __DIR__ . '/includes/footer.php';
