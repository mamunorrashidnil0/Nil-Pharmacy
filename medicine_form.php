<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['medicines_edit']);
$id = (int)get('id');
$m = ['brand_name' => '', 'generic_name' => '', 'category_id' => '', 'dosage_form' => '', 'strength' => '', 'manufacturer' => '', 'unit' => 'pcs',
      'purchase_price' => '', 'selling_price' => '', 'reorder_level' => 10, 'rack_location' => '', 'barcode' => '', 'prescription_required' => 0];
if ($id) {
    $st = db()->prepare('SELECT * FROM medicines WHERE id = ?');
    $st->execute([$id]);
    $m = $st->fetch() ?: redirect('medicines.php');
}
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($m) as $k) if ($k !== 'id' && array_key_exists($k, $_POST)) $m[$k] = post($k);
    $m['prescription_required'] = post('prescription_required') ? 1 : 0;
    if ($m['brand_name'] === '') $errors[] = 'Brand name is required.';
    // "+ Add new category" in the dropdown: create it (or reuse one with the same name)
    if ($m['category_id'] === 'new') {
        $newCat = trim(preg_replace('/\s+/', ' ', (string)post('new_category')));
        if ($newCat === '') $errors[] = 'Type the new category name, or pick one from the list.';
        elseif (mb_strlen($newCat) > 80) $errors[] = 'Category name is too long (max 80 characters).';
        else {
            $f = db()->prepare('SELECT id FROM categories WHERE name = ?'); $f->execute([$newCat]);
            $cid = $f->fetchColumn();
            if (!$cid) {
                db()->prepare('INSERT INTO categories (name) VALUES (?)')->execute([$newCat]);
                $cid = db()->lastInsertId();
                log_activity('category_add', "Added category $newCat");
            }
            $m['category_id'] = (string)$cid;
        }
    }
    if (!is_numeric($m['selling_price']) || $m['selling_price'] < 0) $errors[] = 'Enter a valid MRP / selling price.';
    if ($m['purchase_price'] === '') $m['purchase_price'] = 0;
    if (!is_numeric($m['purchase_price']) || $m['purchase_price'] < 0) $errors[] = 'Enter a valid buying price.';
    elseif ((float)$m['purchase_price'] > (float)$m['selling_price'] && !post('allow_loss')) $errors[] = 'Buying price is higher than MRP, so every sale would be a loss. Fix the prices, or tick "I know, save anyway".';
    $ob = ['batch' => post('ob_batch'), 'expiry' => post('ob_expiry'), 'qty' => (int)post('ob_qty'), 'cost' => post('ob_cost')];
    if (!$id && $ob['batch'] !== '' && (!$ob['expiry'] || $ob['qty'] <= 0)) $errors[] = 'For opening stock, batch, expiry and quantity are all required.';

    if (!$errors) {
        $vals = [$m['brand_name'], $m['generic_name'] ?: null, $m['category_id'] ?: null, $m['dosage_form'] ?: null, $m['strength'] ?: null,
                 $m['manufacturer'] ?: null, $m['unit'] ?: 'pcs', $m['purchase_price'], $m['selling_price'], (int)$m['reorder_level'], $m['rack_location'] ?: null,
                 $m['barcode'] ?: null, $m['prescription_required']];
        try {
            db()->beginTransaction();
            if ($id) {
                $vals[] = $id;
                db()->prepare('UPDATE medicines SET brand_name=?, generic_name=?, category_id=?, dosage_form=?, strength=?, manufacturer=?, unit=?,
                    purchase_price=?, selling_price=?, reorder_level=?, rack_location=?, barcode=?, prescription_required=? WHERE id=?')->execute($vals);
                log_activity('medicine_update', "Updated medicine #$id {$m['brand_name']}");
            } else {
                db()->prepare('INSERT INTO medicines (brand_name, generic_name, category_id, dosage_form, strength, manufacturer, unit,
                    purchase_price, selling_price, reorder_level, rack_location, barcode, prescription_required) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)')->execute($vals);
                $id = (int)db()->lastInsertId();
                if ($ob['batch'] !== '') {
                    db()->prepare('INSERT INTO medicine_batches (medicine_id, batch_number, expiry_date, purchase_price, mrp, quantity) VALUES (?,?,?,?,?,?)')
                        ->execute([$id, $ob['batch'], $ob['expiry'], $ob['cost'] !== '' ? (float)$ob['cost'] : (float)$m['purchase_price'], $m['selling_price'], $ob['qty']]);
                }
                log_activity('medicine_create', "Added medicine #$id {$m['brand_name']}");
            }
            db()->commit();
            flash('success', 'Medicine saved.');
            redirect('medicines.php');
        } catch (PDOException $e) {
            db()->rollBack();
            $errors[] = $e->errorInfo[1] == 1062 ? 'This barcode is already used by another medicine.' : 'Database error: ' . $e->getMessage();
        }
    }
}
$cats = db()->query('SELECT id, name FROM categories ORDER BY name')->fetchAll();
$pageTitle = $id ? 'Edit medicine' : 'Add medicine';
require __DIR__ . '/includes/header.php';
?>
<div class="card">
<?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
<form method="post">
  <?= csrf_field() ?>
  <div class="row">
    <div><label>Brand name *</label><input name="brand_name" required value="<?= e($m['brand_name']) ?>"></div>
    <div><label>Generic name</label><input name="generic_name" value="<?= e($m['generic_name']) ?>" placeholder="e.g. Paracetamol"></div>
    <div><label>Category</label><select name="category_id" id="catSel"><option value="">—</option>
      <?php foreach ($cats as $c): ?><option value="<?= $c['id'] ?>" <?= (string)$m['category_id'] === (string)$c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
      <option value="new" <?= $m['category_id'] === 'new' ? 'selected' : '' ?>>+ Add new category…</option></select>
      <input name="new_category" id="newCat" maxlength="80" placeholder="New category name, e.g. Vitamins" value="<?= e(post('new_category')) ?>" style="margin-top:6px" <?= $m['category_id'] === 'new' ? '' : 'hidden' ?>></div>
    <div><label>Manufacturer / Company</label><input name="manufacturer" value="<?= e($m['manufacturer']) ?>"></div>
  </div>
  <div class="row">
    <div><label>Dosage form</label><input name="dosage_form" value="<?= e($m['dosage_form']) ?>" placeholder="Tablet, Syrup..."></div>
    <div><label>Strength</label><input name="strength" value="<?= e($m['strength']) ?>" placeholder="500 mg"></div>
    <div><label>Unit</label><input name="unit" value="<?= e($m['unit']) ?>" placeholder="pcs, strip, bottle"></div>
  </div>
  <div class="row">
    <div><label>Buying price (per unit)</label><input type="number" step="0.01" min="0" name="purchase_price" id="buy" value="<?= e($m['purchase_price']) ?>"><small class="muted">Updates automatically from each purchase.</small></div>
    <div><label>MRP / Selling price (per unit) <span class="req">*</span></label><input type="number" step="0.01" min="0" name="selling_price" id="mrp" required value="<?= e($m['selling_price']) ?>"></div>
    <div><label>Profit per unit</label><div id="margin" style="padding:8px 0;font-weight:600">—</div></div>
    <div><label>&nbsp;</label><label><input type="checkbox" name="allow_loss" value="1"> I know, save anyway (buying price above MRP)</label></div>
  </div>
  <div class="row">
    <div><label>Reorder level (low stock alert)</label><input type="number" min="0" name="reorder_level" value="<?= e($m['reorder_level']) ?>"></div>
    <div><label>Rack / shelf</label><input name="rack_location" value="<?= e($m['rack_location']) ?>" placeholder="A-3"></div>
    <div><label>Barcode</label><input name="barcode" value="<?= e($m['barcode']) ?>"></div>
    <div><label>&nbsp;</label><label><input type="checkbox" name="prescription_required" value="1" <?= $m['prescription_required'] ? 'checked' : '' ?>> Prescription required (Rx)</label></div>
  </div>
  <?php if (!$id): ?>
  <h3>Opening stock (optional)</h3>
  <p class="muted">Enter stock you already have in the shop. For new stock from suppliers, use Purchases.</p>
  <div class="row">
    <div><label>Batch number</label><input name="ob_batch" value="<?= e(post('ob_batch')) ?>"></div>
    <div><label>Expiry date</label><input type="date" name="ob_expiry" value="<?= e(post('ob_expiry')) ?>"></div>
    <div><label>Quantity</label><input type="number" min="0" name="ob_qty" value="<?= e(post('ob_qty')) ?>"></div>
    <div><label>Buying cost (per unit, blank = buying price above)</label><input type="number" step="0.01" min="0" name="ob_cost" value="<?= e(post('ob_cost')) ?>"></div>
  </div>
  <?php endif; ?>
  <button class="btn">Save</button> <a class="btn sec" href="medicines.php">Cancel</a>
</form>
<script>
(function () {
  const sel = document.getElementById('catSel'), inp = document.getElementById('newCat');
  sel.addEventListener('change', function () { inp.hidden = sel.value !== 'new'; inp.required = sel.value === 'new'; if (sel.value === 'new') inp.focus(); });
})();
(function () {
  const buy = document.getElementById('buy'), mrp = document.getElementById('mrp'), out = document.getElementById('margin');
  function upd() {
    const b = parseFloat(buy.value) || 0, s = parseFloat(mrp.value) || 0;
    if (!s) { out.textContent = '—'; return; }
    const p = s - b;
    out.textContent = p.toFixed(2) + (b ? ' (' + (p / s * 100).toFixed(1) + '% of MRP)' : '');
    out.style.color = p < 0 ? '#dc2626' : '#16a34a';
  }
  buy.addEventListener('input', upd); mrp.addEventListener('input', upd); upd();
})();
</script>
</div>
<?php require __DIR__ . '/includes/footer.php';
