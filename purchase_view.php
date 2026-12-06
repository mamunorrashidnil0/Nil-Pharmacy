<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['purchases', 'suppliers']);
$id = (int)get('id');
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'pay') {
    if (!can('supplier_pay')) deny_access();
    $sp = db()->prepare('SELECT supplier_id FROM purchases WHERE id = ?'); $sp->execute([$id]);
    db()->beginTransaction();
    $amt = pay_supplier((int)$sp->fetchColumn(), max(0, (float)post('amount')), post('method'), post('reference'), (int)$user['id'], $id);
    db()->commit();
    log_activity('supplier_payment', "Paid $amt for PUR-$id");
    flash('success', 'Supplier payment saved.');
    redirect("purchase_view.php?id=$id");
}
$st = db()->prepare('SELECT p.*, s.name sname, s.phone sphone, u.name uname FROM purchases p JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = p.user_id WHERE p.id = ?');
$st->execute([$id]); $p = $st->fetch() ?: redirect('purchases.php');
$it = db()->prepare('SELECT i.*, m.brand_name, m.strength, b.batch_number, b.expiry_date FROM purchase_items i JOIN medicines m ON m.id = i.medicine_id JOIN medicine_batches b ON b.id = i.batch_id WHERE i.purchase_id = ?');
$it->execute([$id]); $items = $it->fetchAll();
$due = $p['total_amount'] - $p['paid_amount'];
$pays = db()->prepare('SELECT sp.*, u.name uname FROM supplier_payments sp JOIN users u ON u.id = sp.user_id WHERE sp.purchase_id = ? ORDER BY sp.id');
$pays->execute([$id]); $pays = $pays->fetchAll();
$pageTitle = 'Purchase PUR-' . $id;
require __DIR__ . '/includes/header.php';
?>
<div class="card">
  <p><b>Supplier:</b> <a href="supplier_view.php?id=<?= $p['supplier_id'] ?>"><?= e($p['sname']) ?></a> (<?= e($p['sphone']) ?>) · <b>Invoice:</b> <?= e($p['invoice_no'] ?: '—') ?> · <b>Date:</b> <?= fmt_date($p['purchase_date'] ?? null) ?> · <b>Entry by:</b> <?= e($p['uname']) ?> · <b>Payment:</b> <?= pay_status_badge($p['total_amount'], $p['paid_amount']) ?></p>
  <?php if ($p['note']): ?><p class="muted"><?= e($p['note']) ?></p><?php endif; ?>
  <table>
    <tr><th>Medicine</th><th>Batch</th><th>Expiry</th><th class="num">Qty</th><th class="num">Unit cost</th><th class="num">Total</th></tr>
    <?php foreach ($items as $r): ?><tr><td><?= e($r['brand_name'] . ' ' . $r['strength']) ?></td><td><?= e($r['batch_number']) ?></td><td><?= fmt_date($r['expiry_date'] ?? null) ?></td>
      <td class="num"><?= (int)$r['quantity'] ?></td><td class="num"><?= money($r['unit_cost']) ?></td><td class="num"><?= money($r['line_total']) ?></td></tr><?php endforeach; ?>
  </table>
  <table class="summary" style="width:300px;margin-left:auto;margin-top:10px">
    <tr class="tot"><td>Net total</td><td class="num"><?= money($p['total_amount']) ?></td></tr>
    <tr><td>Paid</td><td class="num"><?= money($p['paid_amount']) ?></td></tr>
    <tr><td><b>Due</b></td><td class="num"><b><?= money($due) ?></b></td></tr>
  </table>
</div>
<?php if ($pays): ?>
<div class="card"><h3>Payments for this purchase</h3><table><tr><th>Date</th><th>Method</th><th>Reference</th><th class="num">Amount</th><th>By</th></tr>
  <?php foreach ($pays as $py): ?><tr><td><?= fmt_dt($py['paid_at'] ?? null) ?></td><td><?= e(PAY_METHODS_SUPPLIER[$py['method']] ?? $py['method']) ?></td><td><?= e($py['reference']) ?></td><td class="num"><?= money($py['amount']) ?></td><td><?= e($py['uname']) ?></td></tr><?php endforeach; ?></table></div>
<?php endif; ?>
<?php if ($due > 0 && can('supplier_pay')): ?>
<div class="card"><form method="post" class="toolbar"><?= csrf_field() ?><input type="hidden" name="action" value="pay">
  <div><label>Pay supplier</label><input type="number" step="0.01" min="0.01" max="<?= $due ?>" name="amount" value="<?= $due ?>"></div>
  <div><label>Method</label><select name="method"><?php foreach (PAY_METHODS_SUPPLIER as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
  <div><label>Reference (cheque / trx no)</label><input name="reference"></div><button class="btn">Save payment</button></form></div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php';
