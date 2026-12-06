<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['reports']);
$pdo = db();
$from = get('from', date('Y-m-01')); $to = get('to', date('Y-m-d'));
$range = [$from, $to];
$q = function (string $sql, array $p = []) use ($pdo) { $s = $pdo->prepare($sql); $s->execute($p); return $s; };

$sum = $q('SELECT COUNT(*) n, COALESCE(SUM(subtotal),0) sub, COALESCE(SUM(discount),0) disc, COALESCE(SUM(vat),0) vat, COALESCE(SUM(total),0) total, COALESCE(SUM(paid),0) paid
  FROM sales WHERE DATE(created_at) BETWEEN ? AND ?', $range)->fetch();
$cost = (float)$q('SELECT COALESCE(SUM((si.quantity - si.returned_qty) * si.unit_cost),0) FROM sale_items si JOIN sales s ON s.id = si.sale_id WHERE DATE(s.created_at) BETWEEN ? AND ?', $range)->fetchColumn();
$net = $sum['total'] - $sum['vat'];
$profit = $net - $cost;
$writeoff = (float)$q('SELECT COALESCE(SUM(-a.change_qty * b.purchase_price),0) FROM stock_adjustments a JOIN medicine_batches b ON b.id = a.batch_id WHERE a.change_qty < 0 AND DATE(a.created_at) BETWEEN ? AND ?', $range)->fetchColumn();
$purch = (float)$q('SELECT COALESCE(SUM(total_amount),0) FROM purchases WHERE purchase_date BETWEEN ? AND ?', $range)->fetchColumn();
$daily = $q('SELECT DATE(s.created_at) d, COUNT(*) n, SUM(s.total) total, SUM(s.discount) disc FROM sales s WHERE DATE(s.created_at) BETWEEN ? AND ? GROUP BY DATE(s.created_at) ORDER BY d', $range)->fetchAll();
$byMethod = $q('SELECT payment_method, COUNT(*) n, SUM(total) t FROM sales WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY payment_method', $range)->fetchAll();
$byStaff = $q('SELECT u.name, COUNT(*) n, SUM(s.total) t FROM sales s JOIN users u ON u.id = s.user_id WHERE DATE(s.created_at) BETWEEN ? AND ? GROUP BY u.id ORDER BY t DESC', $range)->fetchAll();
$topMed = $q('SELECT m.brand_name, m.strength, SUM(si.quantity - si.returned_qty) qty, SUM((si.quantity - si.returned_qty) * si.unit_price) amt, SUM((si.quantity - si.returned_qty) * (si.unit_price - si.unit_cost)) prof
  FROM sale_items si JOIN sales s ON s.id = si.sale_id JOIN medicines m ON m.id = si.medicine_id WHERE DATE(s.created_at) BETWEEN ? AND ? GROUP BY m.id ORDER BY amt DESC LIMIT 20', $range)->fetchAll();
// Profit chart: per day, or per month for long ranges
$byMonth = (strtotime($to) - strtotime($from)) / 86400 > 62;
$grp = $byMonth ? "DATE_FORMAT(s.created_at, '%Y-%m')" : 'DATE(s.created_at)';
$pr = $q("SELECT $grp k, SUM(s.total - s.vat) net,
    SUM((SELECT COALESCE(SUM((si.quantity - si.returned_qty) * si.unit_cost),0) FROM sale_items si WHERE si.sale_id = s.id)) cost
  FROM sales s WHERE DATE(s.created_at) BETWEEN ? AND ? GROUP BY k ORDER BY k", $range)->fetchAll(PDO::FETCH_ASSOC);
$series = [];
for ($t = strtotime($byMonth ? date('Y-m-01', strtotime($from)) : $from); $t <= strtotime($to); $t = strtotime($byMonth ? '+1 month' : '+1 day', $t)) {
    $series[$byMonth ? date('Y-m', $t) : date('Y-m-d', $t)] = ['net' => 0.0, 'profit' => 0.0];
    if (count($series) > 400) break;
}
foreach ($pr as $row) if (isset($series[$row['k']])) $series[$row['k']] = ['net' => (float)$row['net'], 'profit' => (float)$row['net'] - (float)$row['cost']];
$maxBar = max(1, ...array_values(array_map(fn($v) => max($v['net'], $v['profit']), $series)), ...[1]);
// Slow moving: in stock but not sold for N days
$slowDays = max(15, min(365, (int)get('slow_days', '60')));
$slow = $q('SELECT m.id, m.brand_name, m.strength, m.rack_location, ' . stock_sql() . ' stock,
    (SELECT COALESCE(SUM(b.quantity * b.purchase_price),0) FROM medicine_batches b WHERE b.medicine_id = m.id AND b.expiry_date >= CURDATE()) value,
    (SELECT MAX(s.created_at) FROM sale_items si JOIN sales s ON s.id = si.sale_id WHERE si.medicine_id = m.id) last_sold,
    (SELECT MIN(b.expiry_date) FROM medicine_batches b WHERE b.medicine_id = m.id AND b.quantity > 0 AND b.expiry_date >= CURDATE()) next_exp
  FROM medicines m WHERE m.is_active = 1 HAVING stock > 0 AND (last_sold IS NULL OR last_sold < DATE_SUB(NOW(), INTERVAL ? DAY)) ORDER BY value DESC LIMIT 50', [$slowDays])->fetchAll();
$stockVal = $pdo->query('SELECT COALESCE(SUM(b.quantity * b.purchase_price),0) cost, COALESCE(SUM(b.quantity * m.selling_price),0) sale FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id WHERE b.quantity > 0 AND b.expiry_date >= CURDATE()')->fetch();

if (get('export') === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="sales_' . $from . '_to_' . $to . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Invoice', 'Date', 'Customer', 'Phone', 'Subtotal', 'Discount', 'VAT', 'Total', 'Paid', 'Method', 'Transaction ID', 'Status', 'Sold by']);
    $rows = $q('SELECT s.invoice_no, s.created_at, c.name, c.phone, s.subtotal, s.discount, s.vat, s.total, s.paid, s.payment_method, s.transaction_id, s.status, u.name uname
      FROM sales s LEFT JOIN customers c ON c.id = s.customer_id JOIN users u ON u.id = s.user_id WHERE DATE(s.created_at) BETWEEN ? AND ? ORDER BY s.created_at', $range);
    while ($r = $rows->fetch(PDO::FETCH_NUM)) fputcsv($out, $r);
    exit;
}

$pageTitle = 'Reports';
require __DIR__ . '/includes/header.php';
?>
<form class="toolbar no-print">
  <div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <button class="btn">Show</button>
  <a class="btn sec" href="?from=<?= date('Y-m-d') ?>&to=<?= date('Y-m-d') ?>">Today</a>
  <a class="btn sec" href="?from=<?= date('Y-m-01') ?>&to=<?= date('Y-m-d') ?>">This month</a>
  <a class="btn sec" href="?from=<?= date('Y-01-01') ?>&to=<?= date('Y-m-d') ?>">This year</a>
  <div class="spacer"></div>
  <a class="btn sec" href="?<?= e(http_build_query(['from' => $from, 'to' => $to, 'export' => 'csv'])) ?>">⬇ Export CSV (Excel)</a>
  <button type="button" class="btn sec" onclick="print()">🖨 Print</button>
</form>
<h3><?= e(date('d M Y', strtotime($from))) ?> – <?= e(date('d M Y', strtotime($to))) ?></h3>
<div class="grid g4">
  <div class="stat"><div class="lbl">Invoices</div><div class="val"><?= (int)$sum['n'] ?></div></div>
  <div class="stat grn"><div class="lbl">Net sales (after discount & returns)</div><div class="val"><?= money($sum['total']) ?></div></div>
  <div class="stat"><div class="lbl">Cost of goods sold</div><div class="val"><?= money($cost) ?></div></div>
  <div class="stat <?= $profit >= 0 ? 'grn' : 'red' ?>"><div class="lbl">Gross profit (ex-VAT)</div><div class="val"><?= money($profit) ?></div></div>
  <div class="stat"><div class="lbl">Discount given</div><div class="val"><?= money($sum['disc']) ?></div></div>
  <div class="stat"><div class="lbl">VAT collected</div><div class="val"><?= money($sum['vat']) ?></div></div>
  <div class="stat red"><div class="lbl">Write-off loss (expired/damaged)</div><div class="val"><?= money($writeoff) ?></div></div>
  <div class="stat"><div class="lbl">Purchases</div><div class="val"><?= money($purch) ?></div></div>
</div><br>
<div class="grid g2">
  <div class="card"><h3>Payment method</h3><table><tr><th>Method</th><th class="num">Invoices</th><th class="num">Amount</th></tr>
    <?php foreach ($byMethod as $m): ?><tr><td><?= e(pay_method_label($m['payment_method'])) ?></td><td class="num"><?= (int)$m['n'] ?></td><td class="num"><?= money($m['t']) ?></td></tr><?php endforeach; ?></table></div>
  <div class="card"><h3>Sales by staff</h3><table><tr><th>Staff</th><th class="num">Invoices</th><th class="num">Amount</th></tr>
    <?php foreach ($byStaff as $m): ?><tr><td><?= e($m['name']) ?></td><td class="num"><?= (int)$m['n'] ?></td><td class="num"><?= money($m['t']) ?></td></tr><?php endforeach; ?></table></div>
</div>
<div class="card"><h3>Current stock value (sellable)</h3>
  <p>At cost: <b><?= money($stockVal['cost']) ?></b> &nbsp;·&nbsp; At selling price: <b><?= money($stockVal['sale']) ?></b> &nbsp;·&nbsp; Expected margin: <b><?= money($stockVal['sale'] - $stockVal['cost']) ?></b></p></div>
<div class="card"><h3>Sales &amp; profit by <?= $byMonth ? 'month' : 'day' ?> <small class="muted"><span class="lg-dot net"></span> net sales &nbsp;<span class="lg-dot pro"></span> gross profit</small></h3>
  <div class="bars bars2"><?php $lbl = max(1, (int)ceil(count($series) / 16)); $i = 0; foreach ($series as $k => $v): ?><div class="bg">
    <div class="b net" style="height:<?= max(1, round($v['net'] / $maxBar * 100)) ?>%"></div><div class="b pro<?= $v['profit'] < 0 ? ' neg' : '' ?>" style="height:<?= max(1, round(abs($v['profit']) / $maxBar * 100)) ?>%"></div>
    <em><?= e($byMonth ? date('M Y', strtotime($k . '-01')) : date('d M', strtotime($k))) ?>: sales <?= money($v['net']) ?>, profit <?= money($v['profit']) ?></em>
    <?php if ($i++ % $lbl === 0): ?><span><?= $byMonth ? date('M y', strtotime($k . '-01')) : date('d/m', strtotime($k)) ?></span><?php endif; ?></div><?php endforeach; ?></div><br>
</div>
<div class="card table-wrap"><h3>Best selling medicines</h3><table><tr><th>Medicine</th><th class="num">Qty</th><th class="num">Sales</th><th class="num">Profit</th></tr>
  <?php foreach ($topMed as $m): ?><tr><td><?= e($m['brand_name'] . ' ' . $m['strength']) ?></td><td class="num"><?= (int)$m['qty'] ?></td><td class="num"><?= money($m['amt']) ?></td><td class="num"><?= money($m['prof']) ?></td></tr><?php endforeach; ?></table></div>
<div class="card table-wrap"><h3>Slow moving medicines <small class="muted">in stock but not sold for</small>
  <form class="inline no-print" style="display:inline-flex;gap:6px"><input type="hidden" name="from" value="<?= e($from) ?>"><input type="hidden" name="to" value="<?= e($to) ?>">
  <select name="slow_days" onchange="this.form.submit()" style="width:auto"><?php foreach ([30, 60, 90, 180] as $d): ?><option value="<?= $d ?>" <?= $slowDays === $d ? 'selected' : '' ?>><?= $d ?> days</option><?php endforeach; ?></select></form></h3>
  <p class="muted" style="margin-top:0">Money is stuck in these. Consider a discount, returning them to the supplier before expiry, or ordering less next time.</p>
  <table><tr><th>Medicine</th><th>Rack</th><th class="num">Stock</th><th class="num">Value (cost)</th><th>Last sold</th><th>Next expiry</th></tr>
  <?php foreach ($slow as $m): ?><tr><td><?= e($m['brand_name'] . ' ' . $m['strength']) ?></td><td><?= e($m['rack_location'] ?: '—') ?></td><td class="num"><?= (int)$m['stock'] ?></td><td class="num"><?= money($m['value']) ?></td>
    <td><?= $m['last_sold'] ? fmt_date($m['last_sold']) : '<span class="badge amb">Never</span>' ?></td><td><?= fmt_date($m['next_exp']) ?></td></tr><?php endforeach; ?>
  <?php if (!$slow): ?><tr><td colspan="6" class="muted">No slow moving medicines. 👍</td></tr><?php endif; ?>
  </table></div>
<div class="card table-wrap"><h3>Daily breakdown</h3><table><tr><th>Date</th><th class="num">Invoices</th><th class="num">Discount</th><th class="num">Total</th></tr>
  <?php foreach ($daily as $d): ?><tr><td><a href="sales.php?from=<?= $d['d'] ?>&to=<?= $d['d'] ?>"><?= fmt_date($d['d'] ?? null) ?></a></td><td class="num"><?= (int)$d['n'] ?></td><td class="num"><?= money($d['disc']) ?></td><td class="num"><?= money($d['total']) ?></td></tr><?php endforeach; ?></table></div>
<?php require __DIR__ . '/includes/footer.php';
