<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['purchases']);
$sups = db()->query('SELECT id, name FROM suppliers WHERE is_active = 1 ORDER BY name')->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pdo = db();
    try {
        $supplier = (int)post('supplier_id');
        $date = post('purchase_date') ?: date('Y-m-d');
        $rows = $_POST['items'] ?? [];
        if (!$supplier) throw new RuntimeException('Select a supplier.');
        $chk = $pdo->prepare('SELECT is_active FROM suppliers WHERE id = ?'); $chk->execute([$supplier]);
        if ((int)$chk->fetchColumn() !== 1) throw new RuntimeException('This supplier is inactive. Activate it first in Suppliers to buy from them.');
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO purchases (supplier_id, invoice_no, purchase_date, note, user_id) VALUES (?,?,?,?,?)')
            ->execute([$supplier, post('invoice_no') ?: null, $date, post('note') ?: null, $user['id']]);
        $pid = (int)$pdo->lastInsertId();
        $total = 0.0; $count = 0;
        foreach ($rows as $r) {
            $mid = (int)($r['medicine_id'] ?? 0); $qty = (int)($r['qty'] ?? 0);
            $batch = trim((string)($r['batch'] ?? '')); $exp = (string)($r['expiry'] ?? '');
            $cost = (float)($r['cost'] ?? 0); $mrp = (float)($r['mrp'] ?? 0);
            if (!$mid && !$qty) continue;
            if (!$mid || $qty <= 0 || $batch === '' || !strtotime($exp)) throw new RuntimeException('Every row needs a medicine, batch, expiry and quantity.');
            if (strtotime($exp) < strtotime('today')) throw new RuntimeException("Batch $batch is already expired. Expired stock cannot be received.");
            $f = $pdo->prepare('SELECT id FROM medicine_batches WHERE medicine_id = ? AND batch_number = ? FOR UPDATE');
            $f->execute([$mid, $batch]);
            if ($bid = $f->fetchColumn()) {
                $pdo->prepare('UPDATE medicine_batches SET quantity = quantity + ?, purchase_price = ?, mrp = ?, expiry_date = ?, supplier_id = ? WHERE id = ?')
                    ->execute([$qty, $cost, $mrp, $exp, $supplier, $bid]);
            } else {
                $pdo->prepare('INSERT INTO medicine_batches (medicine_id, batch_number, expiry_date, purchase_price, mrp, quantity, supplier_id) VALUES (?,?,?,?,?,?,?)')
                    ->execute([$mid, $batch, $exp, $cost, $mrp, $qty, $supplier]);
                $bid = (int)$pdo->lastInsertId();
            }
            // remember the latest buying price on the medicine
            $pdo->prepare('UPDATE medicines SET purchase_price = ? WHERE id = ?')->execute([$cost, $mid]);
            if ($mrp > 0 && !empty($r['update_price'])) {
                $pdo->prepare('UPDATE medicines SET selling_price = ? WHERE id = ?')->execute([$mrp, $mid]);
            }
            $line = round($qty * $cost, 2);
            $pdo->prepare('INSERT INTO purchase_items (purchase_id, medicine_id, batch_id, quantity, unit_cost, line_total) VALUES (?,?,?,?,?,?)')
                ->execute([$pid, $mid, $bid, $qty, $cost, $line]);
            $total += $line; $count++;
        }
        if (!$count) throw new RuntimeException('Add at least one item.');
        $total = round($total - max(0, (float)post('discount')), 2);
        $pdo->prepare('UPDATE purchases SET total_amount = ?, paid_amount = 0 WHERE id = ?')->execute([$total, $pid]);
        $paid = can('supplier_pay') ? min(max(0, (float)post('paid_amount')), $total) : 0.0; // others leave it Pending
        if ($paid > 0) pay_supplier($supplier, $paid, post('pay_method'), 'Paid at purchase', (int)$user['id'], $pid);
        $pdo->commit();
        log_activity('purchase', "Purchase PUR-$pid total $total");
        flash('success', "Purchase saved and stock updated (PUR-$pid).");
        redirect("purchase_view.php?id=$pid");
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        flash('danger', $e instanceof RuntimeException ? $e->getMessage() : 'Error: ' . $e->getMessage());
        redirect('purchase_new.php');
    }
}
$pageTitle = 'New purchase (stock in)';
require __DIR__ . '/includes/header.php';
if (!$sups): ?>
<div class="alert alert-warning">Please <a href="suppliers.php">add a supplier</a> first.</div>
<?php endif; ?>
<form method="post" id="pf"><?= csrf_field() ?>
<div class="card">
  <div class="row">
    <div><label>Supplier *</label><select name="supplier_id" required><option value="">Select</option>
      <?php foreach ($sups as $s): ?><option value="<?= $s['id'] ?>" <?= (int)get('supplier') === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select>
      <small class="muted">Only active suppliers are listed.</small></div>
    <div><label>Supplier invoice / challan no</label><input name="invoice_no"></div>
    <div><label>Date</label><input type="date" name="purchase_date" value="<?= date('Y-m-d') ?>"></div>
    <div><label>Note</label><input name="note"></div>
  </div>
</div>
<div class="card table-wrap">
  <table id="lines" class="line-table">
    <thead><tr><th style="min-width:220px;width:30%">Medicine</th><th>Batch *</th><th>Expiry *</th><th>Qty *</th><th>Buying price</th><th>MRP (sell)</th><th title="Update medicine selling price to MRP">Set price</th><th class="num">Line total</th><th></th></tr></thead>
    <tbody></tbody>
  </table><br>
  <button type="button" class="btn sec" id="addRow">+ Add row</button>
</div>
<div class="card" style="max-width:420px;margin-left:auto">
  <table class="summary">
    <tr><td>Items total</td><td class="num" id="gross">0.00</td></tr>
    <tr><td>Discount</td><td class="num"><input type="number" step="0.01" min="0" name="discount" id="disc" value="0" style="width:120px"></td></tr>
    <tr class="tot"><td>Net payable</td><td class="num" id="net">0.00</td></tr>
    <?php if (can('supplier_pay')): ?><tr><td>Paid now</td><td class="num"><input type="number" step="0.01" min="0" name="paid_amount" id="paidAmt" value="0" style="width:120px"></td></tr>
    <tr><td>Paid by</td><td class="num"><select name="pay_method" style="width:120px"><?php foreach (PAY_METHODS_SUPPLIER as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></td></tr>
    <?php else: ?><tr><td colspan="2"><input type="hidden" id="paidAmt" value="0"><span class="badge red">Pending</span> <small class="muted">Payment will be recorded by the admin.</small></td></tr><?php endif; ?>
    <tr><td>Due to supplier</td><td class="num" id="dueAmt">0.00</td></tr>
  </table><br>
  <button class="btn lg" style="width:100%">Save purchase & add stock</button>
</div>
</form>
<template id="rowTpl">
  <tr>
    <td class="search-box"><input class="msearch" placeholder="Search medicine..." autocomplete="off"><input type="hidden" class="mid"><div class="results" hidden></div></td>
    <td><input class="batch" style="width:110px"></td>
    <td><input type="date" class="exp"></td>
    <td><input type="number" min="1" class="qty" style="width:80px"></td>
    <td><input type="number" step="0.01" min="0" class="cost" style="width:90px"></td>
    <td><input type="number" step="0.01" min="0" class="mrp" style="width:90px"></td>
    <td><input type="checkbox" class="upd" value="1" checked></td>
    <td class="num line">0.00</td>
    <td><button type="button" class="btn sm red del">✕</button></td>
  </tr>
</template>
<script>
const tbody = document.querySelector('#lines tbody'); let n = 0;
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
function addRow() {
  const tr = document.getElementById('rowTpl').content.firstElementChild.cloneNode(true); const i = n++;
  tr.querySelector('.mid').name = `items[${i}][medicine_id]`; tr.querySelector('.batch').name = `items[${i}][batch]`;
  tr.querySelector('.exp').name = `items[${i}][expiry]`; tr.querySelector('.qty').name = `items[${i}][qty]`;
  tr.querySelector('.cost').name = `items[${i}][cost]`; tr.querySelector('.mrp').name = `items[${i}][mrp]`; tr.querySelector('.upd').name = `items[${i}][update_price]`;
  const s = tr.querySelector('.msearch'), box = tr.querySelector('.results'); let t;
  s.addEventListener('input', () => { tr.querySelector('.mid').value = ''; clearTimeout(t); t = setTimeout(async () => {
    if (!s.value.trim()) { box.hidden = true; return; }
    const res = await (await fetch('api/medicine_search.php?q=' + encodeURIComponent(s.value.trim()))).json();
    box.innerHTML = res.map(m => `<div data-id="${m.id}" data-name="${esc(m.brand_name + ' ' + (m.strength || ''))}" data-price="${m.selling_price}" data-cost="${m.purchase_price ?? ''}"><b>${esc(m.brand_name)}</b> ${esc(m.strength)} <small class="muted">${esc(m.generic_name)} · stock ${m.stock}</small></div>`).join('') || '<div class="muted">Not found. Add it in Medicines first.</div>';
    box.hidden = false; }, 200); });
  box.addEventListener('click', e => { const d = e.target.closest('[data-id]'); if (!d) return;
    tr.querySelector('.mid').value = d.dataset.id; s.value = d.dataset.name; tr.querySelector('.mrp').value = d.dataset.price; if (d.dataset.cost && parseFloat(d.dataset.cost) > 0) tr.querySelector('.cost').value = d.dataset.cost; box.hidden = true; calc(); tr.querySelector('.batch').focus(); });
  tr.querySelector('.del').onclick = () => { tr.remove(); calc(); };
  tbody.appendChild(tr);
}
function calc() {
  let g = 0; tbody.querySelectorAll('tr').forEach(tr => {
    const cost = parseFloat(tr.querySelector('.cost').value) || 0, mrp = parseFloat(tr.querySelector('.mrp').value) || 0;
    const l = (parseFloat(tr.querySelector('.qty').value) || 0) * cost; tr.querySelector('.line').textContent = l.toFixed(2); g += l;
    const warn = mrp > 0 && cost > mrp; tr.querySelector('.cost').classList.toggle('invalid', warn);
    tr.querySelector('.cost').title = warn ? 'Buying price is higher than MRP: this item will sell at a loss' : '';
  });
  const net = Math.max(0, g - (parseFloat(document.getElementById('disc').value) || 0));
  document.getElementById('gross').textContent = g.toFixed(2);
  document.getElementById('net').textContent = net.toFixed(2);
  document.getElementById('dueAmt').textContent = Math.max(0, net - (parseFloat(document.getElementById('paidAmt').value) || 0)).toFixed(2);
}
document.getElementById('pf').addEventListener('input', calc);
document.getElementById('addRow').onclick = addRow;
document.getElementById('pf').addEventListener('submit', e => {
  const bad = [...tbody.querySelectorAll('tr')].some(tr => tr.querySelector('.msearch').value && !tr.querySelector('.mid').value);
  if (bad) { e.preventDefault(); appAlert('Pick the medicine from the list (typing the name is not enough).'); }
});
addRow(); addRow(); addRow();
<?php if ($pre = (int)get('medicine')): $pm = db()->prepare('SELECT id, brand_name, strength, selling_price, purchase_price FROM medicines WHERE id = ?'); $pm->execute([$pre]); if ($pm = $pm->fetch()): ?>
(function () { const tr = tbody.querySelector('tr'); tr.querySelector('.mid').value = <?= (int)$pm['id'] ?>; tr.querySelector('.msearch').value = <?= json_encode($pm['brand_name'] . ' ' . $pm['strength'], JSON_HEX_TAG) ?>;
  tr.querySelector('.mrp').value = <?= json_encode((float)$pm['selling_price']) ?>; tr.querySelector('.cost').value = <?= json_encode((float)$pm['purchase_price'] ?: '') ?>; })();
<?php endif; endif; ?>
</script>
<?php require __DIR__ . '/includes/footer.php';
