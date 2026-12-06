<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['stock']);
$days = max(1, min(1095, (int)get('days', setting('expiry_alert_days', '90'))));
$until = get('until');
if ($until !== '' && strtotime($until) && $until >= date('Y-m-d')) {
    $days = (int)ceil((strtotime($until) - strtotime(date('Y-m-d'))) / 86400);
} else {
    $until = date('Y-m-d', strtotime("+$days days"));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('action') === 'adjust') {
    $bid = (int)post('batch_id'); $qty = (int)post('qty'); $reason = post('reason'); $dir = post('direction') === 'add' ? 1 : -1;
    $allowed = ['expired', 'damaged', 'lost', 'correction', 'returned_to_supplier'];
    $pdo = db();
    try {
        if ($qty <= 0 || !in_array($reason, $allowed, true)) throw new RuntimeException('Enter a valid quantity and reason.');
        if ($dir > 0 && $reason !== 'correction') throw new RuntimeException('Stock can only be increased with the "correction" reason.');
        $pdo->beginTransaction();
        $b = $pdo->prepare('SELECT b.*, m.brand_name FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id WHERE b.id = ? FOR UPDATE');
        $b->execute([$bid]); $b = $b->fetch();
        if (!$b) throw new RuntimeException('Batch not found.');
        if ($dir < 0 && $qty > $b['quantity']) throw new RuntimeException('Cannot remove more than the current stock.');
        $pdo->prepare('UPDATE medicine_batches SET quantity = quantity + ? WHERE id = ?')->execute([$dir * $qty, $bid]);
        $pdo->prepare('INSERT INTO stock_adjustments (batch_id, change_qty, reason, note, user_id) VALUES (?,?,?,?,?)')->execute([$bid, $dir * $qty, $reason, post('note') ?: null, $user['id']]);
        $pdo->commit();
        log_activity('stock_adjust', "{$b['brand_name']} batch {$b['batch_number']}: " . ($dir * $qty) . " ($reason)");
        flash('success', 'Stock adjusted.');
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $e->getMessage());
    }
    redirect('stock.php?' . http_build_query(['view' => get('view', 'all'), 'days' => $days]));
}

$view = get('view', 'summary');
$views = ['summary' => 'Current stock', 'expiring' => 'Expiring soon', 'expired' => 'Expired (still in stock)', 'low' => 'Low / out of stock', 'all' => 'All batches', 'log' => 'Adjustment history'];
$q = get('q');
$params = [];
$cat = (int)get('cat'); $rack = get('rack');
// Shared filters: search text, category, rack/shelf
$f = ''; $fp = [];
if ($q !== '') { $f .= ' AND (m.brand_name LIKE ? OR m.generic_name LIKE ?' . ($view === 'low' || $view === 'summary' ? '' : ' OR b.batch_number LIKE ?') . ')'; array_push($fp, "%$q%", "%$q%"); if (!($view === 'low' || $view === 'summary')) $fp[] = "%$q%"; }
if ($cat) { $f .= ' AND m.category_id = ?'; $fp[] = $cat; }
if ($rack !== '') { $f .= ' AND m.rack_location = ?'; $fp[] = $rack; }

if ($view === 'low' || $view === 'summary') {
    $having = $view === 'low' ? ' HAVING stock <= m.reorder_level' : '';
    $st = db()->prepare('SELECT m.*, c.name AS category, ' . stock_sql() . ' AS stock,
        (SELECT COALESCE(SUM(b.quantity * b.purchase_price),0) FROM medicine_batches b WHERE b.medicine_id = m.id AND b.expiry_date >= CURDATE()) AS stock_value,
        (SELECT MIN(b.expiry_date) FROM medicine_batches b WHERE b.medicine_id = m.id AND b.quantity > 0 AND b.expiry_date >= CURDATE()) AS next_expiry,
        (SELECT COUNT(*) FROM medicine_batches b WHERE b.medicine_id = m.id AND b.quantity > 0 AND b.expiry_date >= CURDATE()) AS batches
      FROM medicines m LEFT JOIN categories c ON c.id = m.category_id WHERE m.is_active = 1' . $f . $having
      . ($view === 'low' ? ' ORDER BY stock, m.brand_name' : ' ORDER BY m.rack_location IS NULL, m.rack_location, m.brand_name') . ' LIMIT 1000');
    $st->execute($fp);
} elseif ($view === 'log') {
    $st = db()->query('SELECT a.*, b.batch_number, m.brand_name, m.rack_location, u.name uname FROM stock_adjustments a JOIN medicine_batches b ON b.id = a.batch_id JOIN medicines m ON m.id = b.medicine_id JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 300');
} else {
    $cond = ['expiring' => "b.quantity > 0 AND b.expiry_date >= CURDATE() AND b.expiry_date <= DATE_ADD(CURDATE(), INTERVAL $days DAY)",
             'expired' => 'b.quantity > 0 AND b.expiry_date < CURDATE()', 'all' => 'b.quantity > 0'][$view] ?? 'b.quantity > 0';
    $st = db()->prepare("SELECT b.*, m.brand_name, m.strength, m.generic_name, m.unit, m.rack_location, m.selling_price, s.name sname, DATEDIFF(b.expiry_date, CURDATE()) days_left
      FROM medicine_batches b JOIN medicines m ON m.id = b.medicine_id LEFT JOIN suppliers s ON s.id = b.supplier_id WHERE $cond $f ORDER BY b.expiry_date LIMIT 1000");
    $st->execute($fp);
}
$rows = $st->fetchAll();
$pageTitle = 'Stock & Expiry';
require __DIR__ . '/includes/header.php';
?>
<div class="toolbar">
  <?php foreach ($views as $k => $l): ?><a class="btn <?= $view === $k ? '' : 'sec' ?>" href="?view=<?= $k ?>&days=<?= $days ?>"><?= e($l) ?></a><?php endforeach; ?>
  <div class="spacer"></div>
</div>
<?php if ($view !== 'log'):
    $cats = db()->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
    $racks = db()->query("SELECT DISTINCT rack_location FROM medicines WHERE rack_location IS NOT NULL AND rack_location <> '' ORDER BY rack_location")->fetchAll(PDO::FETCH_COLUMN); ?>
<form class="toolbar"><input type="hidden" name="view" value="<?= e($view) ?>"><input type="hidden" name="days" value="<?= $days ?>">
  <div><label>Search</label><input name="q" value="<?= e($q) ?>" placeholder="Medicine<?= in_array($view, ['low', 'summary'], true) ? '' : ' or batch' ?>"></div>
  <div><label>Category</label><select name="cat"><option value="">All</option><?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $cat == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div><label>Rack / shelf</label><select name="rack"><option value="">All</option><?php foreach ($racks as $r): ?><option <?= $rack === $r ? 'selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select></div>
  <button class="btn sec">Filter</button>
</form>
<?php endif; ?>
<?php if ($view === 'expiring'): ?>
<form class="toolbar card" style="padding:12px">
  <input type="hidden" name="view" value="expiring"><input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="cat" value="<?= $cat ?: '' ?>"><input type="hidden" name="rack" value="<?= e($rack) ?>">
  <div><label>Expiring within</label><select name="days" onchange="this.form.until.value='';this.form.submit()">
    <?php foreach (array_unique([7, 15, 30, 60, 90, 120, 180, 270, 365, $days]) as $d): ?><option value="<?= $d ?>" <?= $d === $days ? 'selected' : '' ?>><?= $d ?> days</option><?php endforeach; ?></select></div>
  <div><label>or expiring on/before date</label><input type="date" name="until" min="<?= date('Y-m-d') ?>" value="<?= e($until) ?>"></div>
  <button class="btn">Show</button>
  <span class="muted">Showing batches that expire between today and <b><?= e($until) ?></b> (<?= $days ?> days).</span>
</form>
<?php endif; ?>
<div class="card table-wrap">
<?php if ($view === 'low' || $view === 'summary'): ?>
  <?php if ($view === 'summary'): ?><p class="muted" style="margin-top:0"><?= count($rows) ?> medicines · Stock value at buying price: <b><?= money(array_sum(array_column($rows, 'stock_value'))) ?></b> · Sorted by rack so you can count shelf by shelf.</p><?php endif; ?>
  <table><tr><th>📍 Rack / shelf</th><th>Medicine</th><th>Category</th><th class="num">Sellable stock</th><th>Next expiry</th><th class="num">Buying</th><th class="num">MRP</th><th class="num">Stock value</th><?php if ($view === 'low'): ?><th></th><?php endif; ?></tr>
  <?php foreach ($rows as $m): $sb = $m['stock'] <= 0 ? 'red' : ($m['stock'] <= $m['reorder_level'] ? 'amb' : 'grn'); ?><tr>
    <td><b><?= e($m['rack_location'] ?: '—') ?></b></td>
    <td class="name-col"><b><?= e($m['brand_name']) ?></b> <?= e($m['strength']) ?><br><small class="muted"><?= e($m['generic_name']) ?></small></td>
    <td><?= e($m['category'] ?? '—') ?></td>
    <td class="num"><span class="badge <?= $sb ?>"><?= (int)$m['stock'] ?> <?= e($m['unit']) ?></span><br><small class="muted">reorder at <?= (int)$m['reorder_level'] ?> · <?= (int)$m['batches'] ?> batch<?= (int)$m['batches'] === 1 ? '' : 'es' ?></small></td>
    <td><?= fmt_date($m['next_expiry'] ?? null) ?></td>
    <td class="num"><?= money($m['purchase_price']) ?></td><td class="num"><?= money($m['selling_price']) ?></td><td class="num"><?= money($m['stock_value']) ?></td>
    <?php if ($view === 'low'): ?><td><a class="btn sm" href="purchase_new.php?medicine=<?= $m['id'] ?>">Purchase</a></td><?php endif; ?></tr><?php endforeach; ?>
  </table>
<?php elseif ($view === 'log'): ?>
  <table><tr><th>Date</th><th>Medicine</th><th>Rack</th><th>Batch</th><th class="num">Change</th><th>Reason</th><th>Note</th><th>By</th></tr>
  <?php foreach ($rows as $a): ?><tr><td><?= fmt_dt($a['created_at'] ?? null) ?></td><td><?= e($a['brand_name']) ?></td><td><?= e($a['rack_location'] ?: '—') ?></td><td><?= e($a['batch_number']) ?></td>
    <td class="num"><?= (int)$a['change_qty'] ?></td><td><?= e(str_replace('_', ' ', $a['reason'])) ?></td><td><?= e($a['note']) ?></td><td><?= e($a['uname']) ?></td></tr><?php endforeach; ?>
  </table>
<?php else: ?>
  <table><tr><th>Medicine</th><th>📍 Rack / shelf</th><th>Batch</th><th>Expiry</th><th class="num">Qty</th><th class="num">Buying</th><th class="num">MRP</th><th class="num">Stock value</th><th>Supplier</th><th>Adjust / write-off</th></tr>
  <?php foreach ($rows as $b): $dl = (int)$b['days_left']; ?>
  <tr><td><b><?= e($b['brand_name']) ?></b> <?= e($b['strength']) ?><br><small class="muted"><?= e($b['generic_name']) ?></small></td><td><b><?= e($b['rack_location'] ?: '—') ?></b></td><td><?= e($b['batch_number']) ?></td>
    <td><?= fmt_date($b['expiry_date'] ?? null) ?><br><span class="badge <?= $dl < 0 ? 'red' : ($dl <= $days ? 'amb' : 'grn') ?>"><?= $dl < 0 ? 'Expired ' . abs($dl) . 'd ago' : $dl . ' days left' ?></span></td>
    <td class="num"><?= (int)$b['quantity'] ?></td><td class="num"><?= money($b['purchase_price']) ?></td><td class="num"><?= money($b['mrp'] > 0 ? $b['mrp'] : $b['selling_price']) ?></td><td class="num"><?= money($b['quantity'] * $b['purchase_price']) ?></td><td><?= e($b['sname'] ?? '—') ?><?php if (can('purchases')): ?><br><a class="btn sm sec" style="margin-top:4px" href="supplier_return.php?batch=<?= $b['id'] ?>">↩ Return to supplier</a><?php endif; ?></td>
    <td><form method="post" action="?view=<?= e($view) ?>&days=<?= $days ?>" class="inline" style="display:flex;gap:4px"><?= csrf_field() ?>
      <input type="hidden" name="action" value="adjust"><input type="hidden" name="batch_id" value="<?= $b['id'] ?>">
      <select name="direction" style="width:70px"><option value="remove">−</option><option value="add">+</option></select>
      <input type="number" name="qty" min="1" max="<?= (int)$b['quantity'] + 100000 ?>" value="<?= $dl < 0 ? (int)$b['quantity'] : '' ?>" style="width:70px" required>
      <select name="reason" style="width:120px"><?php foreach (['expired', 'damaged', 'lost', 'correction'] as $r): ?><option value="<?= $r ?>" <?= ($dl < 0 && $r === 'expired') ? 'selected' : '' ?>><?= str_replace('_', ' ', $r) ?></option><?php endforeach; ?></select>
      <input name="note" placeholder="note" style="width:90px">
      <button class="btn sm" data-confirm="Stock adjust confirm?">OK</button></form></td></tr>
  <?php endforeach; ?>
  </table>
<?php endif; ?>
<?php if (!$rows): ?><p class="muted">Nothing here. 👍</p><?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php';
