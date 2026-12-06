<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['returns']);
$from = get('from', date('Y-m-01')); $to = get('to', date('Y-m-d')); $q = get('q');
$where = ['DATE(r.created_at) BETWEEN ? AND ?']; $params = [$from, $to];
if ($q !== '') { $where[] = '(s.invoice_no LIKE ? OR c.name LIKE ? OR c.phone LIKE ? OR m.brand_name LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%", "%$q%"); }
if (!can('sales_all')) { $where[] = 's.user_id = ?'; $params[] = $user['id']; }
$w = implode(' AND ', $where);
$base = "FROM sale_returns r JOIN sales s ON s.id = r.sale_id LEFT JOIN customers c ON c.id = s.customer_id JOIN users u ON u.id = r.user_id
  JOIN sale_return_items ri ON ri.return_id = r.id JOIN sale_items si ON si.id = ri.sale_item_id JOIN medicines m ON m.id = si.medicine_id
  JOIN medicine_batches b ON b.id = si.batch_id WHERE $w";
$sum = db()->prepare("SELECT COUNT(DISTINCT r.id) n, COALESCE(SUM(ri.quantity),0) qty, COALESCE(SUM(ri.amount),0) val $base");
$sum->execute($params); $sum = $sum->fetch();
$cash = db()->prepare("SELECT COALESCE(SUM(r.refund_amount),0) FROM sale_returns r WHERE r.id IN (SELECT DISTINCT r.id $base)");
$cash->execute($params); $cash = (float)$cash->fetchColumn();
$cnt = db()->prepare("SELECT COUNT(*) $base"); $cnt->execute($params);
[$page, $pages, $offset, $per] = paginate((int)$cnt->fetchColumn(), 50);
$st = db()->prepare("SELECT r.id rid, r.created_at, r.reason, r.refund_amount, s.id sale_id, s.invoice_no, c.name cname, c.phone cphone, u.name uname,
    m.brand_name, m.strength, b.batch_number, ri.quantity, ri.amount $base ORDER BY r.id DESC, ri.id LIMIT $per OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();
$pageTitle = 'Return History';
require __DIR__ . '/includes/header.php';
?>
<form class="toolbar">
  <div><label>From</label><input type="date" name="from" value="<?= e($from) ?>"></div>
  <div><label>To</label><input type="date" name="to" value="<?= e($to) ?>"></div>
  <div><label>Search</label><input name="q" value="<?= e($q) ?>" placeholder="Invoice, customer, medicine"></div>
  <button class="btn">Filter</button>
</form>
<div class="grid g4">
  <div class="stat"><div class="lbl">Returns</div><div class="val"><?= (int)$sum['n'] ?></div></div>
  <div class="stat"><div class="lbl">Items returned (qty)</div><div class="val"><?= (int)$sum['qty'] ?></div></div>
  <div class="stat amb"><div class="lbl">Value of returned items</div><div class="val"><?= money($sum['val']) ?></div></div>
  <div class="stat red"><div class="lbl">Cash refunded</div><div class="val"><?= money($cash) ?></div></div>
</div><br>
<div class="card table-wrap"><table>
  <tr><th>Return #</th><th>Date/time</th><th>Invoice</th><th>Customer</th><th>Medicine</th><th>Batch</th><th class="num">Qty</th><th class="num">Value</th><th class="num">Cash refund</th><th>Reason</th><th>Processed by</th></tr>
  <?php $last = null; foreach ($rows as $r): $first = $r['rid'] !== $last; $last = $r['rid']; ?>
  <tr>
    <td><?= $first ? 'RET-' . (int)$r['rid'] : '' ?></td><td><?= $first ? e($r['created_at']) : '' ?></td>
    <td><?= $first ? '<a href="sale_view.php?id=' . (int)$r['sale_id'] . '">' . e($r['invoice_no']) . '</a>' : '' ?></td>
    <td><?= $first ? e($r['cname'] ?? 'Walk-in') . ' <small class="muted">' . e($r['cphone']) . '</small>' : '' ?></td>
    <td><?= e($r['brand_name'] . ' ' . $r['strength']) ?></td><td><?= e($r['batch_number']) ?></td>
    <td class="num"><?= (int)$r['quantity'] ?></td><td class="num"><?= money($r['amount']) ?></td>
    <td class="num"><?= $first ? money($r['refund_amount']) : '' ?></td>
    <td><?= $first ? e($r['reason'] ?: '—') : '' ?></td><td><?= $first ? e($r['uname']) : '' ?></td>
  </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="11" class="muted">No returns in this period.</td></tr><?php endif; ?>
</table><?= pagination_links($page, $pages) ?></div>
<?php require __DIR__ . '/includes/footer.php';
