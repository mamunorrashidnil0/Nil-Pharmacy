<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['medicines', 'medicines_edit']);
$canEdit = can('medicines_edit');
$showCost = can('view_cost');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit && post('action') === 'toggle') {
    $id = (int)post('id');
    db()->prepare('UPDATE medicines SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
    log_activity('medicine_toggle', "Toggled medicine #$id");
    flash('success', 'Medicine status changed.');
    redirect('medicines.php?' . http_build_query(array_diff_key($_GET, ['page' => 1])));
}

$q = get('q'); $cat = (int)get('cat'); $status = get('status');
$sortMap = ['name' => 'm.brand_name', 'generic' => 'm.generic_name', 'stock' => 'stock', 'price' => 'm.selling_price', 'buy' => 'm.purchase_price', 'rack' => 'm.rack_location'];
$sort = $sortMap[get('sort')] ?? 'm.brand_name';
$dir = get('dir') === 'desc' ? 'DESC' : 'ASC';

$where = ['1=1']; $params = [];
if ($q !== '') {
    $where[] = '(m.brand_name LIKE ? OR m.generic_name LIKE ? OR m.barcode = ? OR m.manufacturer LIKE ? OR m.rack_location LIKE ?)';
    array_push($params, "%$q%", "%$q%", $q, "%$q%", "$q%");
}
if ($cat) { $where[] = 'm.category_id = ?'; $params[] = $cat; }
$where[] = get('inactive') ? 'm.is_active = 0' : 'm.is_active = 1';
$having = '';
if ($status === 'low') $having = 'HAVING stock > 0 AND stock <= m.reorder_level';
if ($status === 'out') $having = 'HAVING stock <= 0';

$base = 'SELECT m.*, c.name AS category, ' . stock_sql() . ' AS stock,
    (SELECT MIN(b.expiry_date) FROM medicine_batches b WHERE b.medicine_id = m.id AND b.quantity > 0 AND b.expiry_date >= CURDATE()) AS next_expiry
  FROM medicines m LEFT JOIN categories c ON c.id = m.category_id WHERE ' . implode(' AND ', $where) . " $having";

$cnt = db()->prepare("SELECT COUNT(*) FROM ($base) t");
$cnt->execute($params);
[$page, $pages, $offset, $per] = paginate((int)$cnt->fetchColumn());
$st = db()->prepare("$base ORDER BY $sort $dir LIMIT $per OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();
$cats = db()->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$alertDays = (int)setting('expiry_alert_days', '90');

function sort_link(string $key, string $label): string {
    $q = $_GET; $q['sort'] = $key; $q['dir'] = (($_GET['sort'] ?? '') === $key && ($_GET['dir'] ?? '') !== 'desc') ? 'desc' : 'asc';
    return '<a href="?' . e(http_build_query($q)) . '">' . $label . '</a>';
}

$pageTitle = 'Medicines';
require __DIR__ . '/includes/header.php';
?>
<form class="toolbar" method="get">
  <div><label>Search</label><input name="q" value="<?= e($q) ?>" placeholder="Brand, generic, barcode, company, rack"></div>
  <div><label>Category</label><select name="cat"><option value="">All</option>
    <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= $cat == $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?></select></div>
  <div><label>Stock</label><select name="status"><option value="">All</option>
    <option value="low" <?= $status === 'low' ? 'selected' : '' ?>>Low stock</option>
    <option value="out" <?= $status === 'out' ? 'selected' : '' ?>>Out of stock</option></select></div>
  <label class="check"><input type="checkbox" name="inactive" value="1" <?= get('inactive') ? 'checked' : '' ?>> Show inactive</label>
  <button class="btn">Filter</button>
  <div class="spacer"></div>
  <?php if ($canEdit): ?><a class="btn" href="medicine_form.php">+ Add medicine</a><?php endif; ?>
</form>
<div class="card table-wrap">
<table>
  <tr><th><?= sort_link('name', 'Brand') ?></th><th><?= sort_link('generic', 'Generic') ?></th><th><?= sort_link('rack', 'Rack') ?></th>
      <?php if ($showCost): ?><th class="num"><?= sort_link('buy', 'Buying') ?></th><?php endif; ?><th class="num"><?= sort_link('price', 'MRP') ?></th><?php if ($showCost): ?><th class="num">Margin</th><?php endif; ?><th class="num"><?= sort_link('stock', 'Stock') ?></th><th>Next expiry</th><th></th></tr>
  <?php foreach ($rows as $m):
      $stock = (int)$m['stock'];
      $sb = $stock <= 0 ? 'red' : ($stock <= $m['reorder_level'] ? 'amb' : 'grn');
      $exSoon = $m['next_expiry'] && strtotime($m['next_expiry']) <= strtotime("+$alertDays days"); ?>
  <tr>
    <td style="min-width:190px"><b><?= e($m['brand_name']) ?></b> <span class="nowrap"><?= e($m['strength']) ?></span> <?= $m['prescription_required'] ? '<span class="badge red" title="Prescription required">Rx</span>' : '' ?>
      <br><small class="muted"><?= e(implode(' · ', array_filter([$m['dosage_form'] ?: $m['category'], $m['manufacturer']]))) ?></small></td>
    <td style="min-width:140px"><?= e($m['generic_name']) ?></td>
    <td class="nowrap"><?= $m['rack_location'] ? '📍 ' . e($m['rack_location']) : '<span class="muted">—</span>' ?></td>
    <?php if ($showCost): ?><td class="num"><?= money($m['purchase_price']) ?></td><?php endif; ?>
    <td class="num"><b><?= money($m['selling_price']) ?></b></td>
    <?php if ($showCost): $mg = $m['selling_price'] - $m['purchase_price']; ?><td class="num"><span class="badge <?= $mg < 0 ? 'red' : ($m['selling_price'] > 0 && $mg / $m['selling_price'] < 0.05 ? 'amb' : 'grn') ?>"><?= $m['selling_price'] > 0 ? number_format($mg / $m['selling_price'] * 100, 1) . '%' : '—' ?></span></td><?php endif; ?>
    <td class="num"><span class="badge <?= $sb ?>"><?= $stock ?> <?= e($m['unit']) ?></span></td>
    <td><?= $m['next_expiry'] ? '<span class="nowrap ' . ($exSoon ? 'badge amb' : '') . '">' . date('d M Y', strtotime($m['next_expiry'])) . '</span>' : '—' ?></td>
    <td class="actions"><div class="row-actions">
      <a class="btn sm sec" href="medicine_requests.php?medicine=<?= $m['id'] ?>" title="Ask for this medicine to be ordered">Request</a>
      <?php if ($canEdit): ?>
      <a class="btn sm sec" href="medicine_form.php?id=<?= $m['id'] ?>">Edit</a>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $m['id'] ?>">
        <button class="btn sm sec" data-confirm="<?= $m['is_active'] ? 'Deactivate this medicine? It will be hidden from New Sale and search. Stock and history stay. You can activate it again from &quot;Show inactive&quot;.' : 'Activate this medicine again?' ?>"><?= $m['is_active'] ? 'Deactivate' : 'Activate' ?></button></form>
      <?php endif; ?>
    </div></td>
  </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="10" class="muted">No medicines found.</td></tr><?php endif; ?>
</table>
<?= pagination_links($page, $pages) ?>
</div>
<?php require __DIR__ . '/includes/footer.php';
