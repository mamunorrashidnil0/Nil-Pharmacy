<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['customers']);
$canEdit = can('customers_edit');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canEdit) deny_access();
    $id = (int)post('id');
    $disc = (float)post('discount_percent');
    if ($disc < 0 || $disc > 50) { flash('danger', 'Customer discount must be between 0 and 50%.'); redirect('customers.php' . ($id ? "?edit=$id" : '')); }
    $vals = [post('name'), post('phone') ?: null, post('address') ?: null, round($disc, 2)];
    if ($vals[0] === '') { flash('danger', 'Name is required.'); redirect('customers.php'); }
    if ($vals[1] !== null && !valid_phone($vals[1])) { flash('danger', 'Phone must be 11 digits and start with 013-019.'); redirect('customers.php' . ($id ? "?edit=$id" : '')); }
    try {
        if ($id) { $vals[] = $id; db()->prepare('UPDATE customers SET name=?, phone=?, address=?, discount_percent=? WHERE id=?')->execute($vals); }
        else db()->prepare('INSERT INTO customers (name, phone, address, discount_percent) VALUES (?,?,?,?)')->execute($vals);
        flash('success', 'Customer saved.');
    } catch (PDOException $e) {
        flash('danger', $e->errorInfo[1] == 1062 ? 'A customer with this phone number already exists.' : 'Database error.');
    }
    redirect('customers.php');
}

$q = get('q');
$where = ''; $params = [];
if ($q !== '') { $where = 'WHERE c.name LIKE ? OR c.phone LIKE ?'; $params = ["%$q%", "%$q%"]; }
$cnt = db()->prepare("SELECT COUNT(*) FROM customers c $where"); $cnt->execute($params);
[$page, $pages, $offset, $per] = paginate((int)$cnt->fetchColumn());
$st = db()->prepare("SELECT c.*, COUNT(s.id) AS visits, COALESCE(SUM(s.total),0) AS spent,
    MAX(s.created_at) AS last_visit
  FROM customers c LEFT JOIN sales s ON s.customer_id = c.id $where GROUP BY c.id ORDER BY c.name LIMIT $per OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();
$edit = null;
if ($canEdit && ($eid = (int)get('edit'))) { $s = db()->prepare('SELECT * FROM customers WHERE id = ?'); $s->execute([$eid]); $edit = $s->fetch() ?: null; }

$pageTitle = 'Customers';
require __DIR__ . '/includes/header.php';
?>
<?php if ($canEdit): ?>
<div class="card">
  <h3><?= $edit ? 'Edit customer' : 'Add customer' ?></h3>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="row">
      <div><label>Name *</label><input name="name" required value="<?= e($edit['name'] ?? '') ?>"></div>
      <div><label>Phone</label><input name="phone" data-check="phone" inputmode="numeric" placeholder="01XXXXXXXXX" value="<?= e($edit['phone'] ?? '') ?>"></div>
      <div><label>Address</label><input name="address" value="<?= e($edit['address'] ?? '') ?>"></div>
      <div><label>Regular discount %</label><input type="number" name="discount_percent" min="0" max="50" step="0.5" value="<?= e((string)(float)($edit['discount_percent'] ?? 0)) ?>"><small class="muted">Applied automatically in New Sale.</small></div>
    </div>
    <button class="btn">Save</button> <?php if ($edit): ?><a class="btn sec" href="customers.php">Cancel</a><?php endif; ?>
  </form>
</div>
<?php endif; ?>
<form class="toolbar"><div><label>Search</label><input name="q" value="<?= e($q) ?>" placeholder="Name or phone"></div><button class="btn">Search</button></form>
<div class="card table-wrap"><table>
  <tr><th>Name</th><th>Phone</th><th class="num">Discount</th><?php if (setting('loyalty_enabled') === '1'): ?><th class="num">Points</th><?php endif; ?><th class="num">Visits</th><th class="num">Total spent</th><th>Last visit</th><th></th></tr>
  <?php foreach ($rows as $c): ?>
  <tr><td><b><?= e($c['name']) ?></b><br><small class="muted"><?= e($c['address']) ?></small></td><td><?= e($c['phone']) ?></td>
    <td class="num"><?= $c['discount_percent'] > 0 ? '<span class="badge grn">' . (float)$c['discount_percent'] . '%</span>' : '—' ?></td>
    <?php if (setting('loyalty_enabled') === '1'): ?><td class="num"><?= (int)$c['points'] ?></td><?php endif; ?>
    <td class="num"><?= (int)$c['visits'] ?></td><td class="num"><?= money($c['spent']) ?></td>
    <td><?= fmt_dt($c['last_visit'] ?? null) ?></td>
    <td class="actions"><a class="btn sm sec" href="customer_view.php?id=<?= $c['id'] ?>">History</a> <?php if ($canEdit): ?><a class="btn sm sec" href="?edit=<?= $c['id'] ?>">Edit</a><?php endif; ?></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted">No customers found.</td></tr><?php endif; ?>
</table><?= pagination_links($page, $pages) ?></div>
<?php require __DIR__ . '/includes/footer.php';
