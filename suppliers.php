<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['suppliers']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)post('id');
    if (post('action') === 'toggle') {
        db()->prepare('UPDATE suppliers SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        log_activity('supplier_toggle', "Activated/deactivated supplier #$id");
        flash('success', 'Supplier status changed.');
        redirect('suppliers.php?' . http_build_query(['q' => get('q'), 'status' => get('status')]));
    }
    $vals = [post('name'), post('contact_person') ?: null, post('phone') ?: null, post('email') ?: null, post('address') ?: null, post('note') ?: null];
    $back = 'suppliers.php' . ($id ? "?edit=$id" : '');
    if ($vals[0] === '') { flash('danger', 'Supplier name is required.'); redirect($back); }
    if ($vals[2] !== null && !valid_phone($vals[2])) { flash('danger', 'Phone must be 11 digits and start with 013-019.'); redirect($back); }
    if ($vals[3] !== null && !valid_email($vals[3])) { flash('danger', 'Invalid email address.'); redirect($back); }
    $dup = db()->prepare('SELECT COUNT(*) FROM suppliers WHERE name = ? AND id <> ?');
    $dup->execute([$vals[0], $id]);
    if ($dup->fetchColumn()) { flash('danger', 'A supplier with this name already exists.'); redirect($back); }
    if ($id) {
        $vals[] = $id;
        db()->prepare('UPDATE suppliers SET name=?, contact_person=?, phone=?, email=?, address=?, note=? WHERE id=?')->execute($vals);
    } else {
        db()->prepare('INSERT INTO suppliers (name, contact_person, phone, email, address, note) VALUES (?,?,?,?,?,?)')->execute($vals);
    }
    log_activity('supplier_save', 'Saved supplier ' . $vals[0]);
    flash('success', 'Supplier saved.');
    redirect('suppliers.php');
}

$q = get('q'); $status = get('status', 'active');
$where = []; $params = [];
if ($q !== '') {
    $where[] = '(s.name LIKE ? OR s.contact_person LIKE ? OR s.phone LIKE ? OR s.email LIKE ? OR s.address LIKE ?)';
    array_push($params, "%$q%", "%$q%", "%$q%", "%$q%", "%$q%");
}
if ($status === 'active') $where[] = 's.is_active = 1';
if ($status === 'inactive') $where[] = 's.is_active = 0';
if ($status === 'due') $where[] = 'EXISTS (SELECT 1 FROM purchases p WHERE p.supplier_id = s.id AND p.total_amount > p.paid_amount)';
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$st = db()->prepare("SELECT s.*,
    COALESCE((SELECT SUM(total_amount) FROM purchases p WHERE p.supplier_id = s.id),0) AS total_purchase,
    COALESCE((SELECT SUM(total_amount - paid_amount) FROM purchases p WHERE p.supplier_id = s.id),0) AS due,
    (SELECT MAX(purchase_date) FROM purchases p WHERE p.supplier_id = s.id) AS last_purchase,
    (SELECT COALESCE(SUM(b.quantity),0) FROM medicine_batches b WHERE b.supplier_id = s.id AND b.quantity > 0) AS units_in_stock
  FROM suppliers s $w ORDER BY s.is_active DESC, s.name");
$st->execute($params);
$rows = $st->fetchAll();
$counts = db()->query('SELECT SUM(is_active = 1) a, SUM(is_active = 0) i FROM suppliers')->fetch();
$edit = null;
if ($eid = (int)get('edit')) { $e = db()->prepare('SELECT * FROM suppliers WHERE id = ?'); $e->execute([$eid]); $edit = $e->fetch() ?: null; }
$pageTitle = 'Suppliers';
require __DIR__ . '/includes/header.php';
?>
<div class="card">
  <h3><?= $edit ? 'Edit supplier' : 'Add supplier' ?></h3>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <div class="row">
      <div><label>Company / Supplier name <span class="req">*</span></label><input name="name" required value="<?= e($edit['name'] ?? '') ?>"></div>
      <div><label>Contact person (MPO / sales rep)</label><input name="contact_person" value="<?= e($edit['contact_person'] ?? '') ?>"></div>
      <div><label>Phone</label><input name="phone" data-check="phone" inputmode="numeric" placeholder="01XXXXXXXXX" value="<?= e($edit['phone'] ?? '') ?>"></div>
      <div><label>Email</label><input type="email" name="email" data-check="email" value="<?= e($edit['email'] ?? '') ?>"></div>
    </div>
    <div class="row">
      <div><label>Address</label><input name="address" value="<?= e($edit['address'] ?? '') ?>"></div>
      <div><label>Note (visit day, credit terms...)</label><input name="note" value="<?= e($edit['note'] ?? '') ?>"></div>
    </div>
    <button class="btn">Save</button> <?php if ($edit): ?><a class="btn sec" href="suppliers.php">Cancel</a><?php endif; ?>
  </form>
</div>
<form class="toolbar">
  <div><label>Search supplier</label><input name="q" value="<?= e($q) ?>" placeholder="Name, contact person, phone, email, address"></div>
  <div><label>Show</label><select name="status" onchange="this.form.submit()">
    <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active (<?= (int)$counts['a'] ?>)</option>
    <option value="inactive" <?= $status === 'inactive' ? 'selected' : '' ?>>Inactive (<?= (int)$counts['i'] ?>)</option>
    <option value="due" <?= $status === 'due' ? 'selected' : '' ?>>With due</option>
    <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All</option></select></div>
  <button class="btn">Search</button>
</form>
<div class="card table-wrap"><table>
  <tr><th>Name</th><th>Contact</th><th>Last purchase</th><th class="num">Units</th><th class="num">Purchased</th><th class="num" title="Amount we still owe this supplier">Due</th><th>Status</th><th></th></tr>
  <?php foreach ($rows as $s): ?>
  <tr><td class="name-col"><a href="supplier_view.php?id=<?= $s['id'] ?>"><b><?= e($s['name']) ?></b></a><br><small class="muted"><?= e($s['address']) ?></small></td><td class="nowrap"><?= e($s['contact_person'] ?: '—') ?><br><small class="muted"><?= e($s['phone']) ?></small></td>
    <td><?= fmt_date($s['last_purchase'] ?? null) ?></td><td class="num"><?= (int)$s['units_in_stock'] ?></td>
    <td class="num"><?= money($s['total_purchase']) ?></td>
    <td class="num"><?= $s['due'] > 0 ? '<span class="badge red">' . money($s['due']) . '</span>' : money(0) ?></td>
    <td><?= $s['is_active'] ? '<span class="badge grn">Active</span>' : '<span class="badge">Inactive</span>' ?></td>
    <td class="actions"><div class="row-actions"><a class="btn sm" href="supplier_view.php?id=<?= $s['id'] ?>">Details</a> <a class="btn sm sec" href="?edit=<?= $s['id'] ?>">Edit</a>
      <form method="post" action="?<?= e(http_build_query(['q' => $q, 'status' => $status])) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $s['id'] ?>">
        <button class="btn sm sec" data-confirm="<?= $s['is_active']
          ? 'Deactivate this supplier? You will not be able to make new purchases from them. Their old purchases, stock, due and payments stay as they are, and you can still pay their due. You can activate them again any time.'
          : 'Activate this supplier again?' ?>"><?= $s['is_active'] ? 'Deactivate' : 'Activate' ?></button></form></div></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="8" class="muted">No suppliers found.</td></tr><?php endif; ?>
</table></div>
<?php require __DIR__ . '/includes/footer.php';
