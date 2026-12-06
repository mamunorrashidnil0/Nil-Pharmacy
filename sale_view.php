<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['sales', 'pos']);
$id = (int)get('id');
$st = db()->prepare('SELECT s.*, c.name cname, c.phone cphone, c.address caddr, u.name uname FROM sales s
  LEFT JOIN customers c ON c.id = s.customer_id JOIN users u ON u.id = s.user_id WHERE s.id = ?');
$st->execute([$id]);
$s = $st->fetch() ?: redirect('sales.php');
$it = db()->prepare('SELECT si.*, m.brand_name, m.strength, m.dosage_form, b.batch_number, b.expiry_date FROM sale_items si
  JOIN medicines m ON m.id = si.medicine_id JOIN medicine_batches b ON b.id = si.batch_id WHERE si.sale_id = ? ORDER BY si.id');
$it->execute([$id]);
$items = $it->fetchAll();
$returns = db()->prepare('SELECT r.*, u.name uname FROM sale_returns r JOIN users u ON u.id = r.user_id WHERE r.sale_id = ? ORDER BY r.id');
$returns->execute([$id]); $returns = $returns->fetchAll();
$rv = db()->prepare('SELECT COALESCE(SUM(ri.amount),0) FROM sale_return_items ri JOIN sale_returns r ON r.id = ri.return_id WHERE r.sale_id = ?');
$rv->execute([$id]); $returnValue = (float)$rv->fetchColumn();
$pageTitle = 'Invoice ' . $s['invoice_no'];
require __DIR__ . '/includes/header.php';
?>
<div class="toolbar no-print">
  <button class="btn" onclick="window.print()">🖨 Print invoice</button>
  <a class="btn sec" href="pos.php">+ New sale</a>
  <?php if (can('sale_return') && $s['status'] !== 'returned'): ?><a class="btn sec" href="sale_return.php?id=<?= $s['id'] ?>">↩ Return</a><?php endif; ?>
</div>
<div class="card invoice" style="max-width:720px">
  <div style="text-align:center">
    <h2 style="margin:0"><?= e(setting('pharmacy_name')) ?></h2>
    <div class="muted"><?= e(setting('address')) ?> <?= setting('phone') ? '· ' . e(setting('phone')) : '' ?></div>
    <?php if (setting('license_no')): ?><div class="muted">Drug License: <?= e(setting('license_no')) ?></div><?php endif; ?>
  </div>
  <hr>
  <div class="grid g2">
    <div><b>Invoice:</b> <?= e($s['invoice_no']) ?><br><b>Date:</b> <?= fmt_dt($s['created_at'] ?? null) ?><br><b>Served by:</b> <?= e($s['uname']) ?></div>
    <div><b>Customer:</b> <?= e($s['cname'] ?? 'Walk-in') ?><br><?= e($s['cphone']) ?><?php if ($s['prescription_ref']): ?><br><b>Rx:</b> <?= e($s['prescription_ref']) ?><?php endif; ?></div>
  </div><br>
  <table>
    <tr><th>#</th><th>Item</th><th>Batch / Exp</th><th class="num">Qty</th><th class="num">Price</th><th class="num">Total</th></tr>
    <?php foreach ($items as $i => $r): ?>
    <tr><td><?= $i + 1 ?></td><td><?= e($r['brand_name'] . ' ' . $r['strength']) ?></td><td><small><?= e($r['batch_number']) ?> / <?= e(date('m/y', strtotime($r['expiry_date']))) ?></small></td>
      <td class="num"><?= (int)$r['quantity'] ?><?= $r['returned_qty'] ? ' <small class="badge amb">-' . (int)$r['returned_qty'] . ' ret</small>' : '' ?></td>
      <td class="num"><?= number_format((float)$r['unit_price'], 2) ?></td><td class="num"><?= number_format((float)$r['line_total'], 2) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <table class="summary" style="width:280px;margin-left:auto;margin-top:10px">
    <tr><td>Subtotal</td><td class="num"><?= money($s['subtotal']) ?></td></tr>
    <?php if ($s['discount'] > 0): ?><tr><td>Discount</td><td class="num">- <?= money($s['discount']) ?></td></tr><?php endif; ?>
    <?php if ($s['vat'] > 0): ?><tr><td>VAT</td><td class="num"><?= money($s['vat']) ?></td></tr><?php endif; ?>
    <?php if ($returnValue > 0): ?><tr><td>Less: returned items</td><td class="num">- <?= money($returnValue) ?></td></tr><?php endif; ?>
    <tr class="tot"><td>Total</td><td class="num"><?= money($s['total']) ?></td></tr>
    <tr><td>Paid (<?= e(sale_payment_text($s)) ?>)</td><td class="num"><?= money($s['paid']) ?></td></tr>
    <?php if ($s['total'] > $s['paid']): ?><tr><td><b>Due</b></td><td class="num"><b><?= money($s['total'] - $s['paid']) ?></b></td></tr><?php endif; ?>
  </table>
  <?php foreach ($returns as $r): ?>
    <p class="alert alert-warning">Returned on <?= fmt_dt($r['created_at'] ?? null) ?> by <?= e($r['uname']) ?>: cash refund <?= money($r['refund_amount']) ?> <?= $r['reason'] ? '(' . e($r['reason']) . ')' : '' ?></p>
  <?php endforeach; ?>
  <p style="text-align:center" class="muted"><?= e(setting('invoice_footer')) ?></p>
</div>
<?php if (get('print')): ?><script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php';
