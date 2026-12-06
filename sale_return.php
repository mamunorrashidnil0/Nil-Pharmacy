<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['sale_return']);
$id = (int)get('id');
$st = db()->prepare('SELECT * FROM sales WHERE id = ?'); $st->execute([$id]);
$sale = $st->fetch() ?: redirect('sales.php');
$it = db()->prepare('SELECT si.*, m.brand_name, m.strength, b.batch_number FROM sale_items si JOIN medicines m ON m.id = si.medicine_id
  JOIN medicine_batches b ON b.id = si.batch_id WHERE si.sale_id = ?');
$it->execute([$id]); $items = $it->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $qtys = $_POST['qty'] ?? [];
    $pdo = db();
    try {
        $pdo->beginTransaction();
        $lock = $pdo->prepare('SELECT * FROM sale_items WHERE id = ? AND sale_id = ? FOR UPDATE');
        $ret = []; $gross = 0.0;
        foreach ($qtys as $itemId => $q) {
            $q = (int)$q; if ($q <= 0) continue;
            $lock->execute([(int)$itemId, $id]); $row = $lock->fetch();
            if (!$row) continue;
            if ($q > $row['quantity'] - $row['returned_qty']) throw new RuntimeException('Return quantity is more than the sold quantity.');
            $ret[] = [$row, $q]; $gross += $q * (float)$row['unit_price'];
        }
        if (!$ret) throw new RuntimeException('No item selected.');
        // refund proportional to discount/VAT of original invoice
        $ratio = $sale['subtotal'] > 0 ? $sale['total'] / $sale['subtotal'] : 1;
        $refund = round($gross * $ratio, 2);
        $pdo->prepare('INSERT INTO sale_returns (sale_id, refund_amount, reason, user_id) VALUES (?,?,?,?)')->execute([$id, $refund, post('reason') ?: null, $user['id']]);
        $rid = (int)$pdo->lastInsertId();
        foreach ($ret as [$row, $q]) {
            $pdo->prepare('INSERT INTO sale_return_items (return_id, sale_item_id, quantity, amount) VALUES (?,?,?,?)')->execute([$rid, $row['id'], $q, round($q * $row['unit_price'] * $ratio, 2)]);
            $pdo->prepare('UPDATE sale_items SET returned_qty = returned_qty + ? WHERE id = ?')->execute([$q, $row['id']]);
            $pdo->prepare('UPDATE medicine_batches SET quantity = quantity + ? WHERE id = ?')->execute([$q, $row['batch_id']]);
        }
        // Net down the invoice: total goes down by return value, cash refund only for what was actually paid
        $newTotal = max(0, round($sale['total'] - $refund, 2));
        $cashBack = max(0, round($sale['paid'] - $newTotal, 2));
        $pdo->prepare('UPDATE sales SET total = ?, paid = LEAST(paid, ?) WHERE id = ?')->execute([$newTotal, $newTotal, $id]);
        $pdo->prepare('UPDATE sale_returns SET refund_amount = ? WHERE id = ?')->execute([$cashBack, $rid]);
        $refund = $cashBack;
        // Take back loyalty points earned on the returned part
        if ($sale['customer_id'] && (int)$sale['points_earned'] > 0 && $sale['subtotal'] > 0) {
            $rev = min((int)$sale['points_earned'], (int)round($sale['points_earned'] * $gross / $sale['subtotal']));
            if ($rev > 0) {
                $pdo->prepare('UPDATE customers SET points = GREATEST(0, points - ?) WHERE id = ?')->execute([$rev, $sale['customer_id']]);
                $pdo->prepare('UPDATE sales SET points_earned = points_earned - ? WHERE id = ?')->execute([$rev, $id]);
            }
        }
        $left = (int)$pdo->query("SELECT SUM(quantity - returned_qty) FROM sale_items WHERE sale_id = $id")->fetchColumn();
        $pdo->prepare('UPDATE sales SET status = ? WHERE id = ?')->execute([$left > 0 ? 'partially_returned' : 'returned', $id]);
        $pdo->commit();
        log_activity('sale_return', "Return on {$sale['invoice_no']} refund $refund");
        flash('success', 'Return completed. Cash to give back to the customer: ' . money($refund));
        redirect("sale_view.php?id=$id");
    } catch (RuntimeException $e) {
        $pdo->rollBack();
        flash('danger', $e->getMessage());
        redirect("sale_return.php?id=$id");
    }
}
$pageTitle = 'Return: ' . $sale['invoice_no'];
require __DIR__ . '/includes/header.php';
?>
<div class="card">
<form method="post"><?= csrf_field() ?>
  <table>
    <tr><th>Item</th><th>Batch</th><th class="num">Sold</th><th class="num">Already returned</th><th class="num">Price</th><th>Return qty</th></tr>
    <?php foreach ($items as $r): $max = $r['quantity'] - $r['returned_qty']; ?>
    <tr><td><?= e($r['brand_name'] . ' ' . $r['strength']) ?></td><td><?= e($r['batch_number']) ?></td><td class="num"><?= (int)$r['quantity'] ?></td>
      <td class="num"><?= (int)$r['returned_qty'] ?></td><td class="num"><?= money($r['unit_price']) ?></td>
      <td><input type="number" name="qty[<?= $r['id'] ?>]" min="0" max="<?= $max ?>" value="0" style="width:90px" <?= $max <= 0 ? 'disabled' : '' ?>></td></tr>
    <?php endforeach; ?>
  </table><br>
  <label>Reason</label><input name="reason" placeholder="e.g. wrong medicine, doctor changed prescription"><br><br>
  <button class="btn" data-confirm="Confirm this return? The items will go back into stock.">Process return</button> <a class="btn sec" href="sale_view.php?id=<?= $id ?>">Cancel</a>
</form>
</div>
<?php require __DIR__ . '/includes/footer.php';
