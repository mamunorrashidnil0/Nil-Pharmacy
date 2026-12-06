<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login();
$pdo = db();
$days = max(1, min(1095, (int)get('exp_days', setting('expiry_alert_days', '90'))));
$one = fn(string $sql) => $pdo->query($sql)->fetchColumn();

$allSales = can('sales_all');           // without it a staff member only sees their own sales
$mine = $allSales ? '' : ' AND user_id = ' . (int)$user['id'];
$todaySales = (float)$one("SELECT COALESCE(SUM(total),0) FROM sales WHERE DATE(created_at) = CURDATE()$mine");
$todayCount = (int)$one("SELECT COUNT(*) FROM sales WHERE DATE(created_at) = CURDATE()$mine");
$todayProfit = (float)$one('SELECT COALESCE(SUM(total - vat),0) FROM sales WHERE DATE(created_at) = CURDATE()')
             - (float)$one('SELECT COALESCE(SUM((si.quantity - si.returned_qty) * si.unit_cost),0) FROM sale_items si JOIN sales s ON s.id = si.sale_id WHERE DATE(s.created_at) = CURDATE()');
$monthSales = (float)$one("SELECT COALESCE(SUM(total),0) FROM sales WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')");
$lowCount = (int)$one('SELECT COUNT(*) FROM (SELECT m.id, m.reorder_level, ' . stock_sql() . ' stock FROM medicines m WHERE m.is_active = 1 HAVING stock <= reorder_level) t');
$expiring = (int)$one("SELECT COUNT(*) FROM medicine_batches WHERE quantity > 0 AND expiry_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL $days DAY)");
$expired = (int)$one('SELECT COUNT(*) FROM medicine_batches WHERE quantity > 0 AND expiry_date < CURDATE()');
$supDue = (float)$one('SELECT COALESCE(SUM(total_amount - paid_amount),0) FROM purchases');
$supPending = (int)$one('SELECT COUNT(*) FROM purchases WHERE total_amount > paid_amount');
try { $reqPending = (int)$one("SELECT COUNT(*) FROM medicine_requests WHERE status = 'pending'"); $reqUrgent = (int)$one("SELECT COUNT(*) FROM medicine_requests WHERE status = 'pending' AND priority = 'urgent'"); }
catch (PDOException $e) { $reqPending = $reqUrgent = 0; }

// Sales chart: any date range (default last 14 days)
$cFrom = get('c_from', date('Y-m-d', strtotime('-13 days')));
$cTo = get('c_to', date('Y-m-d'));
if (!strtotime($cFrom) || !strtotime($cTo)) { $cFrom = date('Y-m-d', strtotime('-13 days')); $cTo = date('Y-m-d'); }
if ($cFrom > $cTo) [$cFrom, $cTo] = [$cTo, $cFrom];
$spanDays = (int)((strtotime($cTo) - strtotime($cFrom)) / 86400) + 1;
$byMonth = $spanDays > 62;
$fmt = $byMonth ? '%Y-%m' : '%Y-%m-%d';
$cs = $pdo->prepare("SELECT DATE_FORMAT(created_at, '$fmt') d, SUM(total) t FROM sales WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY d");
$cs->execute([$cFrom, $cTo]);
$chart = $cs->fetchAll(PDO::FETCH_KEY_PAIR);
$series = [];
for ($t = strtotime($byMonth ? date('Y-m-01', strtotime($cFrom)) : $cFrom); $t <= strtotime($cTo); $t = strtotime($byMonth ? '+1 month' : '+1 day', $t)) {
    $k = date($byMonth ? 'Y-m' : 'Y-m-d', $t);
    $series[$k] = (float)($chart[$k] ?? 0);
}
$chartTotal = array_sum($series);
$max = max($series) ?: 1;

$top = $pdo->query("SELECT m.brand_name, m.strength, SUM(si.quantity - si.returned_qty) q, SUM((si.quantity - si.returned_qty) * si.unit_price) amt
  FROM sale_items si JOIN sales s ON s.id = si.sale_id JOIN medicines m ON m.id = si.medicine_id
  WHERE s.created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY) GROUP BY m.id ORDER BY q DESC LIMIT 8")->fetchAll();
$recent = $pdo->query('SELECT s.id, s.invoice_no, s.total, s.created_at, c.name cname FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE 1=1' . str_replace('user_id', 's.user_id', $mine) . ' ORDER BY s.id DESC LIMIT 8')->fetchAll();

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
$isMgr = can('stock');
?>
<div class="grid g4">
  <div class="stat grn"><div class="lbl"><?= $allSales ? "Today's sale" : "My sales today" ?></div><div class="val"><?= money($todaySales) ?></div><small class="muted"><?= $todayCount ?> invoices</small></div>
  <?php if (can('reports')): ?><div class="stat"><div class="lbl">Today's gross profit</div><div class="val"><?= money($todayProfit) ?></div></div>
  <div class="stat"><div class="lbl">This month</div><div class="val"><?= money($monthSales) ?></div></div><?php endif; ?>
  <?php if ($isMgr): ?>
  <a class="stat <?= $lowCount ? 'amb' : '' ?>" href="stock.php?view=low"><div class="lbl">Low / out of stock</div><div class="val"><?= $lowCount ?></div></a>
  <div class="stat <?= $expiring ? 'amb' : '' ?>"><div class="lbl">Expiring within
    <form method="get" class="inline"><?php foreach (['c_from' => $cFrom, 'c_to' => $cTo] as $k => $v): ?><input type="hidden" name="<?= $k ?>" value="<?= e($v) ?>"><?php endforeach; ?>
      <select name="exp_days" onchange="this.form.submit()" style="width:auto;padding:2px 4px;font-size:11px">
        <?php foreach (array_unique([7, 15, 30, 60, 90, 120, 180, 365, $days]) as $d): ?><option value="<?= $d ?>" <?= $d === $days ? 'selected' : '' ?>><?= $d ?> days</option><?php endforeach; ?>
      </select></form></div>
    <a class="val" href="stock.php?view=expiring&days=<?= $days ?>"><?= $expiring ?> <small style="font-size:12px">batches</small></a></div>
  <a class="stat <?= $expired ? 'red' : '' ?>" href="stock.php?view=expired"><div class="lbl">Expired still in stock</div><div class="val"><?= $expired ?></div></a>
  <?php endif; ?>
  <?php if (can('med_requests')): ?>
  <a class="stat <?= $reqUrgent ? 'red' : ($reqPending ? 'amb' : '') ?>" href="medicine_requests.php?status=pending"><div class="lbl">Medicine requests pending</div><div class="val"><?= $reqPending ?></div><small class="muted"><?= $reqUrgent ?> urgent</small></a>
  <?php endif; ?>
  <?php if (can('suppliers')): ?>
  <a class="stat <?= $supDue > 0 ? 'red' : '' ?>" href="purchases.php?pay=pending&from=2000-01-01"><div class="lbl">Supplier payment pending</div><div class="val"><?= money($supDue) ?></div><small class="muted"><?= $supPending ?> purchase(s) not fully paid</small></a>
  <?php endif; ?>
</div><br>
<?php if ($isMgr && $expired): ?><div class="alert alert-danger">⚠ <?= $expired ?> expired batch(es) are still in stock. They cannot be sold — <a href="stock.php?view=expired">write them off</a>.</div><?php endif; ?>
 <?php if ($allSales): ?>
<div class="grid g2">
  <div class="card"><h3>Sales: <?= e(date('d M', strtotime($cFrom))) ?> – <?= e(date('d M Y', strtotime($cTo))) ?> <small class="muted">(<?= money($chartTotal) ?>)</small></h3>
    <form method="get" class="toolbar" style="margin-bottom:6px"><input type="hidden" name="exp_days" value="<?= $days ?>">
      <div><label>From</label><input type="date" name="c_from" value="<?= e($cFrom) ?>" style="min-width:0"></div>
      <div><label>To</label><input type="date" name="c_to" value="<?= e($cTo) ?>" style="min-width:0"></div>
      <button class="btn sm">Show</button>
      <div class="chips"><?php foreach ([7 => '7D', 14 => '14D', 30 => '30D', 90 => '90D', 365 => '1Y'] as $n => $l): $on = $cTo === date('Y-m-d') && $cFrom === date('Y-m-d', strtotime('-' . ($n - 1) . ' days')); ?>
        <a class="btn sm <?= $on ? '' : 'sec' ?>" href="?<?= e(http_build_query(['c_from' => date('Y-m-d', strtotime('-' . ($n - 1) . ' days')), 'c_to' => date('Y-m-d'), 'exp_days' => $days])) ?>"><?= $l ?></a>
      <?php endforeach; ?></div>
    </form>
    <div class="bars"><?php $lbl = max(1, (int)ceil(count($series) / 16)); $i = 0; foreach ($series as $d => $v): ?><div class="b" style="height:<?= max(1, round($v / $max * 100)) ?>%"><em><?= e($d) ?>: <?= money($v) ?></em><?php if ($i++ % $lbl === 0): ?><span><?= $byMonth ? date('M y', strtotime($d . '-01')) : date('d/m', strtotime($d)) ?></span><?php endif; ?></div><?php endforeach; ?></div><br>
  </div>
  <div class="card"><h3>Top selling (30 days)</h3>
    <table><tr><th>Medicine</th><th class="num">Qty</th><th class="num">Amount</th></tr>
    <?php foreach ($top as $t): ?><tr><td><?= e($t['brand_name'] . ' ' . $t['strength']) ?></td><td class="num"><?= (int)$t['q'] ?></td><td class="num"><?= money($t['amt']) ?></td></tr><?php endforeach; ?>
    <?php if (!$top): ?><tr><td colspan="3" class="muted">No sales yet.</td></tr><?php endif; ?></table>
  </div>
</div>
<?php endif; ?>
<div class="card"><h3><?= $allSales ? 'Recent sales' : 'My recent sales' ?> <?php if (can('pos')): ?><a class="btn sm" href="pos.php" style="float:right">+ New sale</a><?php endif; ?></h3>
  <table><tr><th>Invoice</th><th>Customer</th><th>Time</th><th class="num">Total</th></tr>
  <?php foreach ($recent as $r): ?><tr><td><a href="<?= can('sales', 'pos') ? 'sale_view.php?id=' . $r['id'] : '#' ?>"><?= e($r['invoice_no']) ?></a></td><td><?= e($r['cname'] ?? 'Walk-in') ?></td><td><?= fmt_dt($r['created_at'] ?? null) ?></td><td class="num"><?= money($r['total']) ?></td></tr><?php endforeach; ?></table>
</div>
<?php require __DIR__ . '/includes/footer.php';
