<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['purchases']);
$sup = (int)get('supplier'); $from = get('from', date('Y-m-01')); $to = get('to', date('Y-m-d'));
$where = ['p.purchase_date BETWEEN ? AND ?']; $params = [$from, $to];
if ($sup) { $where[] = 'p.supplier_id = ?'; $params[] = $sup; }
$pay = get('pay');
if ($pay === 'pending') $where[] = 'p.total_amount > p.paid_amount';
if ($pay === 'unpaid') $where[] = 'p.paid_amount = 0 AND p.total_amount > 0';
if ($pay === 'partial') $where[] = 'p.paid_amount > 0 AND p.total_amount > p.paid_amount';
if ($pay === 'paid') $where[] = 'p.paid_amount >= p.total_amount';
$w = implode(' AND ', $where);
$sum = db()->prepare("SELECT COUNT(*) n, COALESCE(SUM(total_amount),0) t, COALESCE(SUM(total_amount - paid_amount),0) d FROM purchases p WHERE $w");
$sum->execute($params); $sum = $sum->fetch();
[$page, $pages, $offset, $per] = paginate((int)$sum['n']);
$st = db()->prepare("SELECT p.*, s.name sname, u.name uname, (SELECT COUNT(*) FROM purchase_items i WHERE i.purchase_id = p.id) items
  FROM purchases p JOIN suppliers s ON s.id = p.supplier_id JOIN users u ON u.id = p.user_id WHERE $w ORDER BY p.purchase_date DESC, p.id DESC LIMIT $per OFFSET $offset");
$st->execute($params); $rows = $st->fetchAll();
$sups = db()->query('SELECT id, name FROM suppliers ORDER BY name')->fetchAll();
$pageTitle = 'Purchases (stock in)';
require __DIR__ . '/includes/header.php';
?>
<form class="toolbar">
  <div><label>Supplier</label><select name="supplier"><option value="">All</option>
    <?php foreach ($sups as $s): ?><option value="<?= $s['id'] ?>" <?= $sup == $s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
  <div><label>Payment status</label><select name="pay"><option value="">All</option>
    <?php foreach (['pending' => 'Not fully paid', 'unpaid' => 'Pending (nothing paid)', 'partial' => 'Partially paid', 'paid' => 'Paid'] as $k => $l): ?><option value="<?= $k ?>" <?= $pay === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  <div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <button class="btn">Filter</button><div class="spacer"></div>
  <a class="btn" href="purchase_new.php">+ New purchase</a>
</form>
<div class="grid g3">
  <div class="stat"><div class="lbl">Purchases</div><div class="val"><?= (int)$sum['n'] ?></div></div>
  <div class="stat"><div class="lbl">Total amount</div><div class="val"><?= money($sum['t']) ?></div></div>
  <div class="stat <?= $sum['d'] > 0 ? 'red' : '' ?>"><div class="lbl">Supplier payment pending</div><div class="val"><?= money($sum['d']) ?></div></div>
</div><br>
<div class="card table-wrap"><table>
  <tr><th>#</th><th>Date</th><th>Supplier</th><th>Supplier invoice</th><th class="num">Items</th><th class="num">Total</th><th class="num">Paid</th><th class="num">Due</th><th>Payment</th><th>Entry by</th></tr>
  <?php foreach ($rows as $p): ?>
  <tr><td><a href="purchase_view.php?id=<?= $p['id'] ?>">PUR-<?= $p['id'] ?></a></td><td><?= fmt_date($p['purchase_date'] ?? null) ?></td><td><?= e($p['sname']) ?></td><td><?= e($p['invoice_no']) ?></td>
    <td class="num"><?= (int)$p['items'] ?></td><td class="num"><?= money($p['total_amount']) ?></td>
    <td class="num"><?= money($p['paid_amount']) ?></td><td class="num"><?= money(max(0, $p['total_amount'] - $p['paid_amount'])) ?></td><td><?= pay_status_badge($p['total_amount'], $p['paid_amount']) ?></td><td><?= e($p['uname']) ?></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="10" class="muted">No purchases found.</td></tr><?php endif; ?>
</table><?= pagination_links($page, $pages) ?></div>
<?php require __DIR__ . '/includes/footer.php';
