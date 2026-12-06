<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['sales']);
$from = get('from', date('Y-m-d')); $to = get('to', date('Y-m-d')); $q = get('q'); $method = get('method');
$where = ['DATE(s.created_at) BETWEEN ? AND ?']; $params = [$from, $to];
if ($q !== '') { $where[] = '(s.invoice_no LIKE ? OR c.phone LIKE ? OR c.name LIKE ? OR s.transaction_id LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%", "%$q%"); }
if ($method !== '') { $where[] = 's.payment_method = ?'; $params[] = $method; }
if (!can('sales_all')) { $where[] = 's.user_id = ?'; $params[] = $user['id']; }
$w = implode(' AND ', $where);
$sum = db()->prepare("SELECT COUNT(*) n, COALESCE(SUM(s.total),0) total, COALESCE(SUM(s.paid),0) paid FROM sales s LEFT JOIN customers c ON c.id = s.customer_id WHERE $w");
$sum->execute($params); $sum = $sum->fetch();
[$page, $pages, $offset, $per] = paginate((int)$sum['n']);
$st = db()->prepare("SELECT s.*, c.name cname, c.phone cphone, u.name uname FROM sales s LEFT JOIN customers c ON c.id = s.customer_id JOIN users u ON u.id = s.user_id
  WHERE $w ORDER BY s.created_at DESC LIMIT $per OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();
$pageTitle = 'Sales History';
require __DIR__ . '/includes/header.php';
?>
<form class="toolbar">
  <div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <div><label>Invoice / customer / Trx ID</label><input name="q" value="<?= e($q) ?>"></div>
  <div><label>Payment</label><select name="method"><option value="">All</option>
    <?php foreach (SALE_PAY_METHODS as $m => $l): ?><option value="<?= $m ?>" <?= $method === $m ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <button class="btn">Filter</button>
</form>
<div class="grid g3">
  <div class="stat"><div class="lbl">Invoices</div><div class="val"><?= (int)$sum['n'] ?></div></div>
  <div class="stat grn"><div class="lbl">Total sale</div><div class="val"><?= money($sum['total']) ?></div></div>
  <div class="stat"><div class="lbl">Average invoice</div><div class="val"><?= money($sum['n'] ? $sum['total'] / $sum['n'] : 0) ?></div></div>
</div><br>
<div class="card table-wrap"><table>
  <tr><th>Invoice</th><th>Date/time</th><th>Customer</th><th>Sold by</th><th class="num">Total</th><th class="num">Paid</th><th>Method</th><th>Status</th></tr>
  <?php foreach ($rows as $s): ?>
  <tr><td><a href="sale_view.php?id=<?= $s['id'] ?>"><b><?= e($s['invoice_no']) ?></b></a></td><td><?= fmt_dt($s['created_at'] ?? null) ?></td>
    <td><?= e($s['cname'] ?? 'Walk-in') ?> <small class="muted"><?= e($s['cphone']) ?></small></td><td><?= e($s['uname']) ?></td>
    <td class="num"><?= money($s['total']) ?></td><td class="num"><?= money($s['paid']) ?></td><td><?= e(pay_method_label($s['payment_method'])) ?><?= $s['transaction_id'] ? '<br><small class="muted">Trx ' . e($s['transaction_id']) . '</small>' : '' ?></td>
    <td><span class="badge <?= $s['status'] === 'completed' ? 'grn' : 'amb' ?>"><?= e(ucfirst(str_replace('_', ' ', $s['status']))) ?></span></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted">No sales in this period.</td></tr><?php endif; ?>
</table><?= pagination_links($page, $pages) ?></div>
<?php require __DIR__ . '/includes/footer.php';
