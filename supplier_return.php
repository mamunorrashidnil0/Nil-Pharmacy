<?php
// Expiry return: give near-expiry / expired stock back to the supplier and record the credit they give
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['stock', 'purchases']);
$bid = (int)get('batch');
$st = db()->prepare('SELECT b.*, m.brand_name, m.strength, m.unit, s.name sname, DATEDIFF(b.expiry_date, CURDATE()) days_left FROM medicine_batches b
  JOIN medicines m ON m.id = b.medicine_id LEFT JOIN suppliers s ON s.id = b.supplier_id WHERE b.id = ?');
$st->execute([$bid]);
$b = $st->fetch() ?: redirect('stock.php?view=expiring');
$sups = db()->query('SELECT id, name FROM suppliers ORDER BY is_active DESC, name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $qty = (int)post('qty'); $sid = (int)post('supplier_id'); $credit = round(max(0, (float)post('credit')), 2); $note = trim((string)post('note'));
    $pdo = db();
    try {
        if ($qty <= 0) throw new RuntimeException('Enter the quantity to return.');
        if (!$sid) throw new RuntimeException('Choose the supplier.');
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT quantity FROM medicine_batches WHERE id = ? FOR UPDATE'); $lock->execute([$bid]);
        if ($qty > (int)$lock->fetchColumn()) throw new RuntimeException('You cannot return more than the stock of this batch.');
        $pdo->prepare('UPDATE medicine_batches SET quantity = quantity - ? WHERE id = ?')->execute([$qty, $bid]);
        $pdo->prepare('INSERT INTO stock_adjustments (batch_id, change_qty, reason, note, user_id) VALUES (?,?,?,?,?)')
            ->execute([$bid, -$qty, 'returned_to_supplier', 'Expiry return' . ($note ? ": $note" : ''), $user['id']]);
        $pdo->prepare('INSERT INTO supplier_returns (supplier_id, batch_id, quantity, credit_amount, note, user_id) VALUES (?,?,?,?,?,?)')
            ->execute([$sid, $bid, $qty, $credit, $note ?: null, $user['id']]);
        $rid = (int)$pdo->lastInsertId();
        // Use the credit to reduce what we owe this supplier (oldest purchase first)
        $applied = $credit > 0 ? pay_supplier($sid, $credit, 'return', "Expiry return #$rid", (int)$user['id']) : 0.0;
        $pdo->prepare('UPDATE supplier_returns SET applied_amount = ? WHERE id = ?')->execute([$applied, $rid]);
        $pdo->commit();
        log_activity('supplier_return', "Returned $qty {$b['brand_name']} (batch {$b['batch_number']}) to supplier #$sid, credit $credit");
        $left = round($credit - $applied, 2);
        flash('success', "Returned $qty {$b['unit']} to the supplier." . ($credit > 0 ? ' Credit ' . money($credit) . ($applied > 0 ? ', ' . money($applied) . ' taken off the due' : '') . ($left > 0 ? '. ' . money($left) . ' is extra credit (no due left): take it as cash or adjust in the next purchase.' : '.') : ''));
        redirect('supplier_view.php?id=' . $sid);
    } catch (RuntimeException $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $e->getMessage());
        redirect('supplier_return.php?batch=' . $bid);
    }
}
$pageTitle = 'Return to supplier';
require __DIR__ . '/includes/header.php';
$dl = (int)$b['days_left'];
?>
<div class="card" style="max-width:640px">
  <h3><?= e($b['brand_name'] . ' ' . $b['strength']) ?> <small class="muted">batch <?= e($b['batch_number']) ?></small></h3>
  <p>Expiry: <b><?= fmt_date($b['expiry_date']) ?></b> <span class="badge <?= $dl < 0 ? 'red' : 'amb' ?>"><?= $dl < 0 ? 'Expired ' . abs($dl) . ' days ago' : $dl . ' days left' ?></span>
    · In stock: <b><?= (int)$b['quantity'] ?> <?= e($b['unit']) ?></b> · Buying price: <b><?= money($b['purchase_price']) ?></b></p>
  <form method="post"><?= csrf_field() ?>
    <div class="row">
      <div><label>Supplier *</label><select name="supplier_id" required><option value="">Select</option>
        <?php foreach ($sups as $s): ?><option value="<?= $s['id'] ?>" <?= (int)$b['supplier_id'] === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div>
      <div><label>Quantity to return *</label><input type="number" name="qty" id="rq" min="1" max="<?= (int)$b['quantity'] ?>" value="<?= (int)$b['quantity'] ?>" required></div>
    </div>
    <div class="row">
      <div><label>Credit from supplier (Tk)</label><input type="number" step="0.01" min="0" name="credit" id="rc" value="<?= number_format((int)$b['quantity'] * (float)$b['purchase_price'], 2, '.', '') ?>">
        <small class="muted">What the supplier gives back. It is taken off the due you owe them.</small></div>
      <div><label>Note</label><input name="note" placeholder="e.g. MPO name, credit note no"></div>
    </div><br>
    <button class="btn" data-confirm="Remove this stock and record the return to the supplier?">Save return</button>
    <a class="btn sec" href="stock.php?view=expiring">Cancel</a>
  </form>
</div>
<script>
const COST = <?= json_encode((float)$b['purchase_price']) ?>;
document.getElementById('rq').addEventListener('input', e => { document.getElementById('rc').value = ((parseInt(e.target.value) || 0) * COST).toFixed(2); });
</script>
<?php require __DIR__ . '/includes/footer.php';
