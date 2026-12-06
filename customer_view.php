<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['customers']);
$id = (int)get('id');
$st = db()->prepare('SELECT * FROM customers WHERE id = ?'); $st->execute([$id]);
$c = $st->fetch() ?: redirect('customers.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'collect' && can('customers_edit')) {
    // Collect due payment: apply to oldest unpaid invoices first
    $amount = round((float)post('amount'), 2);
    if ($amount > 0) {
        db()->beginTransaction();
        $due = db()->prepare('SELECT id, total - paid AS due FROM sales WHERE customer_id = ? AND total > paid ORDER BY created_at FOR UPDATE');
        $due->execute([$id]);
        $left = $amount;
        foreach ($due->fetchAll() as $s) {
            if ($left <= 0) break;
            $pay = min($left, (float)$s['due']);
            db()->prepare('UPDATE sales SET paid = paid + ? WHERE id = ?')->execute([$pay, $s['id']]);
            $left -= $pay;
        }
        db()->commit();
        log_activity('due_collect', "Collected " . ($amount - $left) . " from customer #$id");
        flash('success', 'Due collected: ' . money($amount - $left));
    }
    redirect("customer_view.php?id=$id");
}

$sales = db()->prepare('SELECT * FROM sales WHERE customer_id = ? ORDER BY created_at DESC LIMIT 200');
$sales->execute([$id]);
$sales = $sales->fetchAll();
$due = array_sum(array_map(fn($s) => max(0, $s['total'] - $s['paid']), $sales));
$pageTitle = 'Customer: ' . $c['name'];
require __DIR__ . '/includes/header.php';
?>
<div class="grid g3">
  <div class="stat"><div class="lbl">Phone</div><div class="val" style="font-size:18px"><?= e($c['phone'] ?: '—') ?></div></div>
  <div class="stat"><div class="lbl">Total purchases</div><div class="val"><?= money(array_sum(array_column($sales, 'total'))) ?></div></div>
  <div class="stat"><div class="lbl">Invoices</div><div class="val"><?= count($sales) ?></div></div>
</div><br>
<?php if ($due > 0 && can('customers_edit')): ?>
<div class="card"><form method="post" class="toolbar"><?= csrf_field() ?><input type="hidden" name="action" value="collect">
  <div><label>Collect old due (from before due sales were turned off)</label><input type="number" step="0.01" min="0.01" max="<?= $due ?>" name="amount" value="<?= $due ?>"></div>
  <button class="btn">Collect</button></form></div>
<?php endif; ?>
<div class="card table-wrap"><table>
  <tr><th>Invoice</th><th>Date</th><th class="num">Total</th><th class="num">Paid</th><th>Method</th><th>Status</th></tr>
  <?php foreach ($sales as $s): ?>
  <tr><td><a href="sale_view.php?id=<?= $s['id'] ?>"><?= e($s['invoice_no']) ?></a></td><td><?= fmt_dt($s['created_at'] ?? null) ?></td>
    <td class="num"><?= money($s['total']) ?></td><td class="num"><?= money($s['paid']) ?></td><td><?= e(sale_payment_text($s)) ?></td><td><span class="badge <?= $s['status'] === 'completed' ? 'grn' : 'amb' ?>"><?= e(ucfirst(str_replace('_', ' ', $s['status']))) ?></span></td></tr>
  <?php endforeach; if (!$sales): ?><tr><td colspan="6" class="muted">No purchases by this customer yet.</td></tr><?php endif; ?>
</table></div>
<?php require __DIR__ . '/includes/footer.php';
