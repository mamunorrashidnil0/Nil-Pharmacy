<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['suppliers']);
$id = (int)get('id');
$st = db()->prepare('SELECT * FROM suppliers WHERE id = ?'); $st->execute([$id]);
$s = $st->fetch() ?: redirect('suppliers.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'pay') {
    if (!can('supplier_pay')) deny_access();
    db()->beginTransaction();
    $paid = pay_supplier($id, max(0, (float)post('amount')), post('method'), post('reference'), (int)$user['id']);
    db()->commit();
    log_activity('supplier_payment', "Paid $paid to supplier #$id {$s['name']}");
    flash($paid > 0 ? 'success' : 'warning', $paid > 0 ? 'Payment saved: ' . money($paid) . ' (applied to the oldest unpaid purchases first).' : 'Nothing was due.');
    redirect("supplier_view.php?id=$id");
}

$q = fn(string $sql) => (function () use ($sql, $id) { $x = db()->prepare($sql); $x->execute([$id]); return $x; })();
$tot = $q('SELECT COUNT(*) n, COALESCE(SUM(total_amount),0) t, COALESCE(SUM(paid_amount),0) p FROM purchases WHERE supplier_id = ?')->fetch();
$due = $tot['t'] - $tot['p'];
$purchases = $q('SELECT p.*, (SELECT COUNT(*) FROM purchase_items i WHERE i.purchase_id = p.id) items FROM purchases p WHERE p.supplier_id = ? ORDER BY p.purchase_date DESC, p.id DESC LIMIT 100')->fetchAll();
$payments = $q('SELECT sp.*, u.name uname FROM supplier_payments sp JOIN users u ON u.id = sp.user_id WHERE sp.supplier_id = ? ORDER BY sp.id DESC LIMIT 100')->fetchAll();
$sreturns = $q('SELECT r.*, m.brand_name, m.strength, b.batch_number, b.expiry_date, u.name uname FROM supplier_returns r JOIN medicine_batches b ON b.id = r.batch_id
  JOIN medicines m ON m.id = b.medicine_id JOIN users u ON u.id = r.user_id WHERE r.supplier_id = ? ORDER BY r.id DESC LIMIT 100')->fetchAll();
$meds = $q('SELECT m.id, m.brand_name, m.strength, m.rack_location, m.purchase_price, m.selling_price, SUM(b.quantity) qty, MAX(b.created_at) last_in
  FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id WHERE b.supplier_id = ? GROUP BY m.id ORDER BY m.brand_name')->fetchAll();

$pageTitle = 'Supplier: ' . $s['name'];
require __DIR__ . '/includes/header.php';
?>
<?php if (!$s['is_active']): ?><div class="alert alert-warning">This supplier is <b>inactive</b>: new purchases from them are blocked. History, stock and due are kept, and you can still pay their due. Activate them from the Suppliers list.</div><?php endif; ?>
<div class="grid g4">
  <div class="stat"><div class="lbl">Purchases</div><div class="val"><?= (int)$tot['n'] ?></div></div>
  <div class="stat"><div class="lbl">Total bought</div><div class="val"><?= money($tot['t']) ?></div></div>
  <div class="stat grn"><div class="lbl">Total paid</div><div class="val"><?= money($tot['p']) ?></div></div>
  <div class="stat <?= $due > 0 ? 'red' : '' ?>"><div class="lbl">Due (we owe)</div><div class="val"><?= money($due) ?></div></div>
</div><br>
<div class="grid g2">
  <div class="card"><h3>Details <a class="btn sm sec" style="float:right" href="suppliers.php?edit=<?= $id ?>">Edit</a></h3>
    <dl class="info">
      <dt>Name</dt><dd><?= e($s['name']) ?></dd><dt>Contact person</dt><dd><?= e($s['contact_person'] ?: '—') ?></dd>
      <dt>Phone</dt><dd><?= e($s['phone'] ?: '—') ?></dd><dt>Email</dt><dd><?= e($s['email'] ?: '—') ?></dd>
      <dt>Address</dt><dd><?= e($s['address'] ?: '—') ?></dd><dt>Note</dt><dd><?= e($s['note'] ?: '—') ?></dd>
      <dt>Status</dt><dd><?= $s['is_active'] ? '<span class="badge grn">Active</span>' : '<span class="badge">Inactive</span>' ?></dd>
    </dl>
    <?php if ($s['is_active']): ?><br><a class="btn" href="purchase_new.php?supplier=<?= $id ?>">+ New purchase from this supplier</a><?php endif; ?>
  </div>
  <div class="card"><h3>Supplier payment</h3>
    <?php if ($due > 0 && !can('supplier_pay')): ?><p><?= pay_status_badge(1, 0) ?> <?= money($due) ?> is pending. Only staff with "Pay suppliers" access (the admin) can record payments.</p>
    <?php elseif ($due > 0): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="pay">
      <div class="row">
        <div><label>Amount</label><input type="number" step="0.01" min="0.01" max="<?= $due ?>" name="amount" value="<?= $due ?>" required></div>
        <div><label>Method</label><select name="method"><?php foreach (PAY_METHODS_SUPPLIER as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
        <div><label>Reference (cheque / trx no)</label><input name="reference"></div>
      </div>
      <button class="btn">Save payment</button>
      <p class="muted">The payment clears the oldest unpaid purchases first.</p>
    </form>
    <?php else: ?><p class="muted">Nothing is due to this supplier. 👍</p><?php endif; ?>
  </div>
</div>
<div class="card table-wrap"><h3>Purchases</h3><table>
  <tr><th>#</th><th>Date</th><th>Supplier invoice</th><th class="num">Items</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Due</th><th>Payment</th></tr>
  <?php foreach ($purchases as $p): $d = $p['total_amount'] - $p['paid_amount']; ?>
  <tr><td><a href="purchase_view.php?id=<?= $p['id'] ?>">PUR-<?= $p['id'] ?></a></td><td><?= fmt_date($p['purchase_date'] ?? null) ?></td><td><?= e($p['invoice_no'] ?: '—') ?></td><td class="num"><?= (int)$p['items'] ?></td>
    <td class="num"><?= money($p['total_amount']) ?></td><td class="num"><?= money($p['paid_amount']) ?></td><td class="num"><?= $d > 0 ? money($d) : '—' ?></td><td><?= pay_status_badge($p['total_amount'], $p['paid_amount']) ?></td></tr>
  <?php endforeach; if (!$purchases): ?><tr><td colspan="8" class="muted">No purchases yet.</td></tr><?php endif; ?>
</table></div>
<div class="card table-wrap"><h3>Payment history</h3><table>
  <tr><th>Date</th><th>For purchase</th><th>Method</th><th>Reference</th><th class="num">Amount</th><th>By</th></tr>
  <?php foreach ($payments as $py): ?><tr><td><?= fmt_dt($py['paid_at'] ?? null) ?></td><td><?= $py['purchase_id'] ? '<a href="purchase_view.php?id=' . (int)$py['purchase_id'] . '">PUR-' . (int)$py['purchase_id'] . '</a>' : '—' ?></td>
    <td><?= e(supplier_pay_label($py['method'])) ?></td><td><?= e($py['reference']) ?></td><td class="num"><?= money($py['amount']) ?></td><td><?= e($py['uname']) ?></td></tr>
  <?php endforeach; if (!$payments): ?><tr><td colspan="6" class="muted">No payments yet.</td></tr><?php endif; ?>
</table></div>
<?php if ($sreturns): ?>
<div class="card table-wrap"><h3>Expiry returns</h3><table>
  <tr><th>Date</th><th>Medicine</th><th>Batch / expiry</th><th class="num">Qty</th><th class="num">Credit</th><th class="num">Taken off due</th><th>Note</th><th>By</th></tr>
  <?php foreach ($sreturns as $r): ?><tr><td><?= fmt_dt($r['created_at']) ?></td><td><?= e($r['brand_name'] . ' ' . $r['strength']) ?></td><td><?= e($r['batch_number']) ?> / <?= fmt_date($r['expiry_date']) ?></td>
    <td class="num"><?= (int)$r['quantity'] ?></td><td class="num"><?= money($r['credit_amount']) ?></td><td class="num"><?= money($r['applied_amount']) ?></td><td><?= e($r['note']) ?></td><td><?= e($r['uname']) ?></td></tr><?php endforeach; ?>
</table></div>
<?php endif; ?>
<div class="card table-wrap"><h3>Medicines bought from this supplier</h3><table>
  <tr><th>Medicine</th><th>📍 Rack</th><th class="num">Units still in stock</th><th class="num">Buying</th><th class="num">MRP</th><th>Last received</th></tr>
  <?php foreach ($meds as $m): ?><tr><td><?= e($m['brand_name'] . ' ' . $m['strength']) ?></td><td><?= e($m['rack_location'] ?: '—') ?></td><td class="num"><?= (int)$m['qty'] ?></td>
    <td class="num"><?= money($m['purchase_price']) ?></td><td class="num"><?= money($m['selling_price']) ?></td><td><?= fmt_dt($m['last_in'] ?? null) ?></td></tr><?php endforeach; ?>
  <?php if (!$meds): ?><tr><td colspan="6" class="muted">Nothing yet.</td></tr><?php endif; ?>
</table></div>
<?php require __DIR__ . '/includes/footer.php';
