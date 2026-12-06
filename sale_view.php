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
$format = get('format', setting('invoice_format', 'a4')) === 'thermal' ? 'thermal' : 'a4';
$custPoints = null;
if ($s['customer_id']) { $cp = db()->prepare('SELECT points FROM customers WHERE id = ?'); $cp->execute([$s['customer_id']]); $custPoints = (int)$cp->fetchColumn(); }
$pageTitle = 'Invoice ' . $s['invoice_no'];
require __DIR__ . '/includes/header.php';
?>
<div class="toolbar no-print">
  <a class="btn <?= $format === 'a4' ? '' : 'sec' ?>" href="?id=<?= $s['id'] ?>&format=a4&print=1">🖨 Print A4 invoice</a>
  <a class="btn <?= $format === 'thermal' ? '' : 'sec' ?>" href="?id=<?= $s['id'] ?>&format=thermal&print=1">🧾 Print 80mm receipt</a>
  <?php if ($s['prescription_image']): ?><a class="btn sec" href="file.php?type=rx&id=<?= $s['id'] ?>" target="_blank">📄 Prescription photo</a><?php endif; ?>
  <a class="btn sec" href="pos.php">+ New sale</a>
  <?php if (can('sale_return') && $s['status'] !== 'returned'): ?><a class="btn sec" href="sale_return.php?id=<?= $s['id'] ?>">↩ Return</a><?php endif; ?>
</div>
<?php if ($format === 'thermal'): ?>
<style>@page{size:80mm auto;margin:2mm}</style>
<div class="receipt">
  <div class="c"><b class="big"><?= e(setting('pharmacy_name')) ?></b><br><?= e(setting('address')) ?><?= setting('phone') ? '<br>' . e(setting('phone')) : '' ?><?= setting('license_no') ? '<br>DL: ' . e(setting('license_no')) : '' ?></div>
  <div class="hr"></div>
  <div><?= e($s['invoice_no']) ?><br><?= fmt_dt($s['created_at']) ?><br>Served by: <?= e($s['uname']) ?><?php if ($s['cname']): ?><br>Customer: <?= e($s['cname']) ?> <?= e($s['cphone']) ?><?php endif; ?></div>
  <div class="hr"></div>
  <table>
    <?php foreach ($items as $r): ?>
    <tr><td colspan="3"><?= e($r['brand_name'] . ' ' . $r['strength']) ?></td></tr>
    <tr><td class="m"><?= (int)$r['quantity'] ?> x <?= number_format((float)$r['unit_price'], 2) ?><?= $r['returned_qty'] ? ' (-' . (int)$r['returned_qty'] . ' ret)' : '' ?></td><td></td><td class="r"><?= number_format((float)$r['line_total'], 2) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <div class="hr"></div>
  <table>
    <tr><td>Subtotal</td><td class="r"><?= number_format((float)$s['subtotal'], 2) ?></td></tr>
    <?php if ($s['discount'] > 0): ?><tr><td>Discount</td><td class="r">-<?= number_format((float)$s['discount'], 2) ?></td></tr><?php endif; ?>
    <?php if ($s['vat'] > 0): ?><tr><td>VAT</td><td class="r"><?= number_format((float)$s['vat'], 2) ?></td></tr><?php endif; ?>
    <?php if ($returnValue > 0): ?><tr><td>Returned</td><td class="r">-<?= number_format($returnValue, 2) ?></td></tr><?php endif; ?>
    <tr class="big"><td><b>TOTAL</b></td><td class="r"><b><?= number_format((float)$s['total'], 2) ?></b></td></tr>
    <tr><td><?= e(sale_payment_text($s)) ?></td><td class="r"><?= number_format((float)$s['paid'], 2) ?></td></tr>
  </table>
  <?php if ($s['points_redeemed'] || $s['points_earned']): ?><div class="hr"></div><div>Points used: <?= (int)$s['points_redeemed'] ?> · earned: <?= (int)$s['points_earned'] ?><?= $custPoints !== null ? ' · balance: ' . $custPoints : '' ?></div><?php endif; ?>
  <div class="hr"></div>
  <div class="c"><?= e(setting('invoice_footer')) ?></div>
</div>
<?php else: ?>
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
  <?php if ($s['points_redeemed'] || $s['points_earned']): ?><p class="muted" style="text-align:right">Loyalty points used: <?= (int)$s['points_redeemed'] ?> · earned: <?= (int)$s['points_earned'] ?><?= $custPoints !== null ? ' · balance: ' . $custPoints : '' ?></p><?php endif; ?>
  <?php if ($s['reminder_date']): ?><p class="muted no-print">Refill reminder SMS: <?= fmt_date($s['reminder_date']) ?><?= $s['reminder_sent_at'] ? ' (sent)' : '' ?></p><?php endif; ?>
  <?php foreach ($returns as $r): ?>
    <p class="alert alert-warning">Returned on <?= fmt_dt($r['created_at'] ?? null) ?> by <?= e($r['uname']) ?>: cash refund <?= money($r['refund_amount']) ?> <?= $r['reason'] ? '(' . e($r['reason']) . ')' : '' ?></p>
  <?php endforeach; ?>
  <p style="text-align:center" class="muted"><?= e(setting('invoice_footer')) ?></p>
</div>
<?php endif; ?>
<?php if (get('print')): ?><script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script><?php endif; ?>
<?php require __DIR__ . '/includes/footer.php';
