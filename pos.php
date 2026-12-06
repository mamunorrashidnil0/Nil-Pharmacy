<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['pos']);
$vatPercent = (float)setting('vat_percent', '0');
$showCost = can('view_cost'); // cashiers do not see buying prices by default
$loyalty = setting('loyalty_enabled') === '1';
$pointsPer100 = max(0, (float)setting('points_per_100', '1'));
$pointValue = max(0, (float)setting('point_value', '1'));
$rxPhotoRequired = setting('rx_photo_required') === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $items = json_decode((string)post('items'), true);
    $discountIn = max(0, (float)post('discount'));
    $discountType = post('discount_type') === 'percent' ? 'percent' : 'amount';
    $method = post('payment_method');
    if (!isset(SALE_PAY_METHODS[$method])) $method = 'cash';  // no credit (due) sales
    $trx = $method === 'cash' ? '' : strtoupper(preg_replace('/\s+/', '', (string)post('transaction_id')));
    $paidIn = post('paid') === '' ? null : max(0, (float)post('paid'));
    $rxRef = post('prescription_ref');
    $custPhone = post('customer_phone'); $custName = post('customer_name');
    $redeemIn = max(0, (int)post('redeem_points'));
    $remindDays = (int)post('reminder_days');
    $rxImage = null;

    try {
        if (!is_array($items) || !$items) throw new RuntimeException('The cart is empty.');
        if (in_array($method, TRX_REQUIRED, true) && $trx === '') throw new RuntimeException('Enter the ' . pay_method_label($method) . ' transaction ID. It is needed to trace this payment later.');
        if ($trx !== '' && !preg_match('/^[A-Z0-9][A-Z0-9\-\/_.]{3,59}$/', $trx)) throw new RuntimeException('Transaction ID looks wrong. Use 4-60 letters/numbers (- / _ . allowed).');
        if ($trx !== '') {
            $d = db()->prepare('SELECT invoice_no FROM sales WHERE transaction_id = ? AND payment_method = ? LIMIT 1');
            $d->execute([$trx, $method]);
            if ($inv = $d->fetchColumn()) throw new RuntimeException("This transaction ID was already used on invoice $inv. Check the ID again.");
        }
        if ($custPhone !== '' && !valid_phone($custPhone)) throw new RuntimeException('Customer phone must be 11 digits and start with 013-019.');
        $pdo = db();
        $pdo->beginTransaction();

        // customer
        $customerId = null; $cust = null;
        if ($custPhone !== '') {
            $s = $pdo->prepare('SELECT id, discount_percent, points FROM customers WHERE phone = ? FOR UPDATE'); $s->execute([$custPhone]);
            $cust = $s->fetch() ?: null;
            $customerId = $cust ? (int)$cust['id'] : null;
            if (!$customerId) {
                $pdo->prepare('INSERT INTO customers (name, phone) VALUES (?, ?)')->execute([$custName ?: 'Customer', $custPhone]);
                $customerId = (int)$pdo->lastInsertId();
            }
        }

        $lines = []; $subtotal = 0.0; $needRx = [];
        foreach ($items as $it) {
            $mid = (int)($it['id'] ?? 0); $qty = (int)($it['qty'] ?? 0);
            if ($mid <= 0 || $qty <= 0) continue;
            $ms = $pdo->prepare('SELECT id, brand_name, selling_price, prescription_required FROM medicines WHERE id = ? AND is_active = 1');
            $ms->execute([$mid]);
            $med = $ms->fetch();
            if (!$med) throw new RuntimeException('Medicine not found.');
            if ($med['prescription_required']) $needRx[] = $med['brand_name'];

            // FEFO: first-expiry-first-out, skip expired batches, lock rows
            $bs = $pdo->prepare('SELECT id, quantity, purchase_price FROM medicine_batches
                WHERE medicine_id = ? AND quantity > 0 AND expiry_date >= CURDATE() ORDER BY expiry_date, id FOR UPDATE');
            $bs->execute([$mid]);
            $need = $qty;
            foreach ($bs->fetchAll() as $b) {
                if ($need <= 0) break;
                $take = min($need, (int)$b['quantity']);
                $lines[] = ['medicine_id' => $mid, 'batch_id' => (int)$b['id'], 'qty' => $take,
                            'price' => (float)$med['selling_price'], 'cost' => (float)$b['purchase_price']];
                $need -= $take;
            }
            if ($need > 0) throw new RuntimeException("Not enough stock for {$med['brand_name']} (only " . ($qty - $need) . " available).");
            $subtotal += $qty * (float)$med['selling_price'];
        }
        if (!$lines) throw new RuntimeException('The cart is empty.');
        if ($needRx && $rxRef === '') throw new RuntimeException('Prescription required for: ' . implode(', ', $needRx) . '. Enter the prescription ref / doctor name.');
        if ($needRx && $rxPhotoRequired && ($_FILES['rx_image']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) throw new RuntimeException('Prescription photo is required for: ' . implode(', ', $needRx) . '.');
        if ($remindDays < 0 || $remindDays > 365) throw new RuntimeException('Refill reminder must be between 1 and 365 days.');
        if ($remindDays > 0 && !$customerId) throw new RuntimeException('A refill reminder needs the customer phone number.');

        $subtotal = round($subtotal, 2);
        $discount = $discountType === 'percent' ? round($subtotal * min($discountIn, 100) / 100, 2) : min(round($discountIn, 2), $subtotal);
        // Regular customer discount (set on the Customers page)
        $memberDisc = $cust && $cust['discount_percent'] > 0 ? round($subtotal * (float)$cust['discount_percent'] / 100, 2) : 0.0;
        $discount = min($subtotal, round($discount + $memberDisc, 2));
        // Loyalty points used as money off
        $redeem = 0;
        if ($loyalty && $redeemIn > 0) {
            if (!$cust) throw new RuntimeException('Points can only be used by a saved customer.');
            if ($redeemIn > (int)$cust['points']) throw new RuntimeException('The customer has only ' . (int)$cust['points'] . ' points.');
            $maxByAmount = $pointValue > 0 ? (int)floor(($subtotal - $discount) / $pointValue) : 0;
            $redeem = min($redeemIn, $maxByAmount);
            $discount = min($subtotal, round($discount + $redeem * $pointValue, 2));
        }
        $vat = round(($subtotal - $discount) * $vatPercent / 100, 2);
        $total = round($subtotal - $discount + $vat, 2);
        if ($paidIn !== null && $paidIn + 0.004 < $total) throw new RuntimeException('Full payment is required. Received ' . money($paidIn) . ' but the total is ' . money($total) . '. Due sales are not allowed.');
        $paid = $total;
        $earned = ($loyalty && $customerId) ? (int)floor($total / 100 * $pointsPer100) : 0;
        if ($needRx || ($_FILES['rx_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $rxImage = save_upload('rx_image', 'private', 'rx');
        }

        $pdo->prepare('INSERT INTO sales (invoice_no, customer_id, subtotal, discount, vat, total, paid, payment_method, transaction_id, points_redeemed, points_earned,
            prescription_ref, prescription_image, reminder_date, user_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute(['TMP-' . bin2hex(random_bytes(6)), $customerId, $subtotal, $discount, $vat, $total, $paid, $method, $trx ?: null, $redeem, $earned,
                $rxRef ?: null, $rxImage, $remindDays > 0 ? date('Y-m-d', strtotime("+$remindDays days")) : null, $user['id']]);
        $saleId = (int)$pdo->lastInsertId();
        if ($customerId && ($redeem || $earned)) $pdo->prepare('UPDATE customers SET points = points - ? + ? WHERE id = ?')->execute([$redeem, $earned, $customerId]);
        $invoice = 'INV-' . date('ymd') . '-' . str_pad((string)$saleId, 5, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE sales SET invoice_no = ? WHERE id = ?')->execute([$invoice, $saleId]);

        $ins = $pdo->prepare('INSERT INTO sale_items (sale_id, medicine_id, batch_id, quantity, unit_price, unit_cost, line_total) VALUES (?,?,?,?,?,?,?)');
        $upd = $pdo->prepare('UPDATE medicine_batches SET quantity = quantity - ? WHERE id = ?');
        foreach ($lines as $l) {
            $ins->execute([$saleId, $l['medicine_id'], $l['batch_id'], $l['qty'], $l['price'], $l['cost'], round($l['qty'] * $l['price'], 2)]);
            $upd->execute([$l['qty'], $l['batch_id']]);
        }
        $pdo->commit();
        log_activity('sale', "Sale $invoice total $total");
        register_shutdown_function(function () use ($saleId) { if (function_exists('fastcgi_finish_request')) fastcgi_finish_request(); send_sale_sms($saleId); });
        flash('success', "Sale complete: $invoice");
        redirect("sale_view.php?id=$saleId&print=1");
    } catch (RuntimeException $e) {
        if (db()->inTransaction()) db()->rollBack();
        if ($rxImage) delete_upload($rxImage);
        flash('danger', $e->getMessage());
        $_SESSION['pos_cart'] = post('items');
        redirect('pos.php');
    }
}

$savedCart = $_SESSION['pos_cart'] ?? '[]';
unset($_SESSION['pos_cart']);
$pageTitle = 'New Sale';
require __DIR__ . '/includes/header.php';
?>
<form method="post" id="posForm" enctype="multipart/form-data">
<?= csrf_field() ?>
<input type="hidden" name="items" id="itemsField">
<div class="pos">
  <div>
    <div class="card">
      <div class="search-box">
        <label>Search medicine (brand / generic) or scan a barcode — a scanned barcode is added automatically</label>
        <input id="search" autocomplete="off" autofocus placeholder="Type a name or scan a barcode...">
        <div class="results" id="results" hidden></div>
      </div>
    </div>
    <div class="card table-wrap">
      <table class="cart">
        <thead><tr><th>Medicine</th><th>📍 Rack</th><?php if ($showCost): ?><th class="num">Buying</th><?php endif; ?><th class="num">MRP</th><th>Qty</th><th class="num">Total</th><?php if ($showCost): ?><th class="num">Profit</th><?php endif; ?><th></th></tr></thead>
        <tbody id="cartBody"></tbody>
      </table>
    </div>
  </div>
  <div>
    <div class="card">
      <h3>Customer (optional)</h3>
      <div class="row" style="grid-template-columns:1fr 1fr">
        <div><label>Phone</label><input name="customer_phone" id="cphone" data-check="phone" inputmode="numeric" placeholder="01XXXXXXXXX"></div>
        <div><label>Name</label><input name="customer_name" id="cname"></div>
      </div>
      <div id="custInfo" class="cust-info" hidden></div>
      <?php if ($loyalty): ?>
      <div id="redeemBox" hidden><label>Use points <small class="muted" id="redeemHint"></small></label><input type="number" min="0" step="1" name="redeem_points" id="redeem" value="0"></div>
      <?php endif; ?>
      <div class="row" style="grid-template-columns:1fr 1fr">
        <div><label>Prescription ref / Doctor</label><input name="prescription_ref" id="rx" placeholder="For Rx medicine"></div>
        <div><label>Prescription photo<span id="rxStar" class="req" hidden> *</span></label><input type="file" name="rx_image" id="rxImg" accept="image/*" capture="environment"></div>
      </div>
      <label>Refill reminder SMS</label>
      <select name="reminder_days" id="remind"><option value="0">No reminder</option><?php foreach ([7, 10, 15, 30, 60, 90] as $d): ?><option value="<?= $d ?>">After <?= $d ?> days</option><?php endforeach; ?></select>
    </div>
    <div class="card">
      <div class="row" style="grid-template-columns:1fr 1fr">
        <div><label>Discount</label><input type="number" step="0.01" min="0" name="discount" id="discount" value="0"></div>
        <div><label>Type</label><select name="discount_type" id="dtype"><option value="amount">Tk</option><option value="percent">%</option></select></div>
      </div>
      <table class="summary">
        <tr><td>Subtotal</td><td class="num" id="sSub">0.00</td></tr>
        <tr><td>Discount</td><td class="num" id="sDisc">0.00</td></tr>
        <tr id="rowMember" hidden><td>Customer discount (<span id="memPct">0</span>%)</td><td class="num" id="sMember">0.00</td></tr>
        <tr id="rowPoints" hidden><td>Points used</td><td class="num" id="sPoints">0.00</td></tr>
        <tr><td>VAT (<?= e($vatPercent) ?>%)</td><td class="num" id="sVat">0.00</td></tr>
        <tr class="tot"><td>Total</td><td class="num" id="sTot">0.00</td></tr>
        <?php if ($showCost): ?><tr><td>Est. profit <small class="muted">(after discount)</small></td><td class="num" id="sProfit">0.00</td></tr><?php endif; ?>
      </table>
      <div class="row" style="grid-template-columns:1fr 1fr">
        <div><label>Payment</label><select name="payment_method" id="method">
          <?php foreach (SALE_PAY_METHODS as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></div>
        <div><label>Received</label><input type="number" step="0.01" min="0" name="paid" id="paid"></div>
      </div>
      <div id="trxBox" hidden><label id="trxLbl">Transaction ID</label><input name="transaction_id" id="trx" maxlength="60" autocomplete="off" placeholder="From the receipt / app SMS"></div>
      <p>Change to return: <b id="change">0.00</b> &nbsp; <span id="dueTxt" class="badge red" hidden></span><br><small class="muted">Full payment only. Leave "Received" empty if the exact amount was paid.</small></p>
      <button class="btn lg" style="width:100%" id="submitBtn">✔ Complete sale (F9)</button>
    </div>
  </div>
</div>
</form>
<script>
const VAT = <?= json_encode($vatPercent) ?>;
const LOYALTY = <?= $loyalty ? 'true' : 'false' ?>, POINT_VALUE = <?= json_encode($pointValue) ?>, POINTS_PER_100 = <?= json_encode($pointsPer100) ?>;
const RX_PHOTO_REQ = <?= $rxPhotoRequired ? 'true' : 'false' ?>;
let member = null;
const SHOW_COST = <?= $showCost ? 'true' : 'false' ?>;
const COLS = SHOW_COST ? 8 : 6;
let cart = <?= json_encode(is_array($c = json_decode($savedCart, true)) ? array_values($c) : [], JSON_HEX_TAG | JSON_HEX_AMP) ?>;
const $ = id => document.getElementById(id);
const fmt = n => (Math.round(n * 100) / 100).toFixed(2);
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
let results = [], sel = 0, timer;

$('search').addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(doSearch, 200); });
$('search').addEventListener('keydown', e => {
  if (e.key === 'ArrowDown') { sel = Math.min(sel + 1, results.length - 1); drawResults(); e.preventDefault(); }
  if (e.key === 'ArrowUp') { sel = Math.max(sel - 1, 0); drawResults(); e.preventDefault(); }
  if (e.key === 'Enter') { e.preventDefault(); if (results[sel]) add(results[sel]); else doSearch(true); }
  if (e.key === 'Escape') $('results').hidden = true;
});
async function doSearch(addFirst) {
  const q = $('search').value.trim();
  if (!q) { $('results').hidden = true; return; }
  const r = await fetch('api/medicine_search.php?q=' + encodeURIComponent(q));
  results = await r.json(); sel = 0;
  if (results.length && results[0].exact) return add(results[0]);   // barcode scanned: add at once
  if (addFirst === true && results.length) return add(results[0]);
  drawResults();
}
function drawResults() {
  const box = $('results');
  box.innerHTML = results.length ? results.map((m, i) =>
    `<div class="${i === sel ? 'sel' : ''}${m.alt_of ? ' alt' : ''}" data-i="${i}">${m.alt_of ? '<span class="badge grn">Alternative for ' + esc(m.alt_of) + ' (same generic)</span><br>' : ''}<b>${esc(m.brand_name)}</b> ${esc(m.strength)} ${esc(m.dosage_form)}
      ${m.prescription_required ? '<span class="badge red">Rx</span>' : ''}<br>
      <small class="muted">${esc(m.generic_name)} · MRP <b>${fmt(m.selling_price)}</b>${SHOW_COST ? ' · Buying ' + fmt(m.purchase_price) : ''} · Stock: <b>${m.stock}</b> ${esc(m.unit)} ${m.rack_location ? '· 📍 Rack <b>' + esc(m.rack_location) + '</b>' : ''}</small></div>`).join('')
    : '<div class="muted">Nothing found</div>';
  box.hidden = false;
}
$('results').addEventListener('click', e => { const d = e.target.closest('[data-i]'); if (d) add(results[d.dataset.i]); });
function add(m) {
  if (m.stock <= 0) {
    const alts = results.filter(r => r.alt_of === m.brand_name);
    appConfirm(m.brand_name + ' is out of stock.' + (alts.length ? '\nSame generic in stock: ' + alts.map(a => a.brand_name + ' ' + (a.strength || '') + ' (' + a.stock + ')').join(', ') + '. Pick one from the list.' : '') + '\nDo you want to make a medicine request so it gets ordered?', { okText: 'Request it', cancelText: 'Close' })
      .then(yes => { if (yes) window.open('medicine_requests.php?medicine=' + m.id, '_blank'); });
    return;
  }
  const ex = cart.find(c => c.id === m.id);
  if (ex) { if (ex.qty < m.stock) ex.qty++; } else cart.push({id: m.id, name: m.brand_name + ' ' + (m.strength || ''), price: m.selling_price, cost: m.purchase_price || 0, rack: m.rack_location || '', qty: 1, stock: m.stock, rx: m.prescription_required});
  $('search').value = ''; $('results').hidden = true; $('search').focus(); draw();
}
function draw() {
  const body = $('cartBody');
  if (!cart.length) body.innerHTML = `<tr><td colspan="${COLS + 1}" class="muted">Cart is empty</td></tr>`;
  else body.innerHTML = cart.map((c, i) => `<tr><td>${esc(c.name)} ${c.rx ? '<span class="badge red">Rx</span>' : ''}<br><small class="muted">Stock ${c.stock}</small></td>
    <td><b>${esc(c.rack) || '—'}</b></td>
    ${SHOW_COST ? `<td class="num muted">${fmt(c.cost || 0)}</td>` : ''}
    <td class="num"><b>${fmt(c.price)}</b></td><td><input type="number" min="1" max="${c.stock}" value="${c.qty}" data-q="${i}"></td>
    <td class="num" data-line="${i}">${fmt(c.price * c.qty)}</td>
    ${SHOW_COST ? `<td class="num" data-profit="${i}"></td>` : ''}
    <td><button type="button" class="btn sm red" data-r="${i}">✕</button></td></tr>`).join('');
  $('rxStar').hidden = !(RX_PHOTO_REQ && cart.some(c => c.rx));
  calc();
}
$('cartBody').addEventListener('input', e => { if (e.target.dataset.q !== undefined) { const c = cart[e.target.dataset.q]; c.qty = Math.max(1, Math.min(c.stock, parseInt(e.target.value) || 1)); calc(); } });
$('cartBody').addEventListener('change', draw);
$('cartBody').addEventListener('click', e => { if (e.target.dataset.r !== undefined) { cart.splice(e.target.dataset.r, 1); draw(); } });
['discount', 'dtype', 'paid', 'method'].forEach(id => $(id).addEventListener('input', calc));
if ($('redeem')) $('redeem').addEventListener('input', calc);
// Saved customer: show their discount and points
$('cphone').addEventListener('input', async () => {
  const ph = $('cphone').value.replace(/\D/g, '');
  member = null;
  if (/^01[3-9]\d{8}$/.test(ph)) {
    member = await (await fetch('api/customer_lookup.php?phone=' + ph)).json();
    if (member && !$('cname').value) $('cname').value = member.name;
  }
  $('custInfo').hidden = !member;
  if (member) $('custInfo').innerHTML = '👤 Regular customer' + (member.discount_percent > 0 ? ' · Discount <b>' + member.discount_percent + '%</b>' : '') + (LOYALTY ? ' · Points <b>' + member.points + '</b> (Tk ' + fmt(member.points * POINT_VALUE) + ')' : '');
  else if (/^01[3-9]\d{8}$/.test(ph)) { $('custInfo').hidden = false; $('custInfo').textContent = 'New customer: will be saved with this sale.'; }
  if ($('redeemBox')) { $('redeemBox').hidden = !(member && member.points > 0); if ($('redeemBox').hidden) $('redeem').value = 0; }
  calc();
});
let total = 0;
function calc() {
  const sub = cart.reduce((s, c) => s + c.price * c.qty, 0);
  let d = parseFloat($('discount').value) || 0;
  d = $('dtype').value === 'percent' ? sub * Math.min(d, 100) / 100 : Math.min(d, sub);
  const mem = member && member.discount_percent > 0 ? Math.round(sub * member.discount_percent) / 100 : 0;
  d = Math.min(sub, d + mem);
  $('rowMember').hidden = !mem; $('sMember').textContent = fmt(mem); $('memPct').textContent = member ? member.discount_percent : 0;
  let pts = 0;
  if (LOYALTY && member && $('redeem')) {
    const maxPts = Math.min(member.points, POINT_VALUE > 0 ? Math.floor((sub - d) / POINT_VALUE) : 0);
    let want = Math.max(0, parseInt($('redeem').value) || 0);
    if (want > maxPts) { want = maxPts; $('redeem').value = want; }
    pts = want * POINT_VALUE; d = Math.min(sub, d + pts);
    $('redeemHint').textContent = '(has ' + member.points + ', max ' + maxPts + ' now, 1 point = Tk ' + POINT_VALUE + ')';
  }
  $('rowPoints').hidden = !pts; $('sPoints').textContent = fmt(pts);
  const vat = (sub - d) * VAT / 100;
  total = sub - d + vat;
  $('sSub').textContent = fmt(sub); $('sDisc').textContent = fmt(d); $('sVat').textContent = fmt(vat); $('sTot').textContent = fmt(total);
  cart.forEach((c, i) => {
    const l = document.querySelector(`[data-line="${i}"]`); if (l) l.textContent = fmt(c.price * c.qty);
    const p = document.querySelector(`[data-profit="${i}"]`); if (p) { const v = (c.price - (c.cost || 0)) * c.qty; p.textContent = fmt(v); p.style.color = v < 0 ? '#dc2626' : '#16a34a'; }
  });
  if (SHOW_COST) {
    const profit = cart.reduce((s, c) => s + (c.price - (c.cost || 0)) * c.qty, 0) - d;
    $('sProfit').textContent = fmt(profit); $('sProfit').style.color = profit < 0 ? '#dc2626' : '#16a34a';
    $('sProfit').title = profit < 0 ? 'This sale is at a loss: discount is more than the profit' : '';
  }
  const paidV = $('paid').value === '' ? total : parseFloat($('paid').value) || 0;
  $('change').textContent = fmt(Math.max(0, paidV - total));
  const due = total - paidV;
  $('dueTxt').hidden = due <= 0.004; $('dueTxt').textContent = 'Short by ' + fmt(due) + ' (full payment required)';
}
$('posForm').addEventListener('submit', e => {
  if (!cart.length) { e.preventDefault(); appAlert('The cart is empty. Add a medicine first.'); return; }
  if (cart.some(c => c.rx) && !$('rx').value.trim()) { e.preventDefault(); appAlert('This sale has Rx medicine. Enter the prescription ref.'); $('rx').focus(); return; }
  if (RX_PHOTO_REQ && cart.some(c => c.rx) && !$('rxImg').files.length) { e.preventDefault(); appAlert('This sale has Rx medicine. Take or attach a photo of the prescription.'); return; }
  if ($('remind').value !== '0' && !/^01[3-9]\d{8}$/.test($('cphone').value.replace(/\D/g, ''))) { e.preventDefault(); appAlert('A refill reminder needs the customer phone number.'); $('cphone').focus(); return; }
  // If received more than total, store only total as paid
  const p = parseFloat($('paid').value);
  if (!isNaN(p) && p + 0.004 < total) { e.preventDefault(); appAlert('Received amount is less than the total (' + fmt(total) + '). Due sales are not allowed. Take the full payment.'); return; }
  if (!isNaN(p) && p > total) $('paid').value = fmt(total);
  $('itemsField').value = JSON.stringify(cart.map(c => ({id: c.id, qty: c.qty, name: c.name, price: c.price, cost: c.cost, rack: c.rack, stock: c.stock, rx: c.rx})));
  const m = $('method').value;
  if (TRX_REQ.includes(m) && !$('trx').value.trim()) { e.preventDefault(); appAlert('Enter the ' + $('method').selectedOptions[0].text + ' transaction ID. It is needed to trace this payment later.'); $('trx').focus(); return; }
  $('submitBtn').disabled = true;
});
const TRX_REQ = <?= json_encode(TRX_REQUIRED) ?>;
function trxUi() { const m = $('method').value; $('trxBox').hidden = m === 'cash'; $('trxLbl').textContent = 'Transaction ID' + (TRX_REQ.includes(m) ? ' *' : ' (optional)'); $('trx').required = TRX_REQ.includes(m); }
$('method').addEventListener('change', () => { trxUi(); if (!$('trxBox').hidden) $('trx').focus(); }); trxUi();
document.addEventListener('keydown', e => { if (e.key === 'F9') { e.preventDefault(); $('posForm').requestSubmit(); } });
draw();
</script>
<?php require __DIR__ . '/includes/footer.php';
