<?php
// Auto purchase order: low stock + pending medicine requests, grouped by supplier, ready to print/PDF or send on WhatsApp
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['purchases']);
$supFilter = (int)get('supplier');

// Medicines at or below reorder level
$low = db()->query('SELECT m.id, m.brand_name, m.strength, m.dosage_form, m.unit, m.reorder_level, m.purchase_price, m.rack_location,
    ' . stock_sql() . ' AS stock,
    (SELECT b.supplier_id FROM medicine_batches b WHERE b.medicine_id = m.id AND b.supplier_id IS NOT NULL ORDER BY b.id DESC LIMIT 1) AS supplier_id
  FROM medicines m WHERE m.is_active = 1 HAVING stock <= m.reorder_level')->fetchAll();
// Pending / not yet ordered requests
$reqs = db()->query("SELECT r.medicine_id, r.medicine_name, SUM(r.quantity) qty, MAX(r.priority = 'urgent') urgent FROM medicine_requests r
  WHERE r.status = 'pending' GROUP BY r.medicine_id, r.medicine_name")->fetchAll();

$items = [];   // key => item
foreach ($low as $m) {
    $need = max((int)$m['reorder_level'] * 2 - (int)$m['stock'], (int)$m['reorder_level'], 1);
    $items['m' . $m['id']] = ['medicine_id' => (int)$m['id'], 'name' => trim($m['brand_name'] . ' ' . $m['strength']), 'form' => $m['dosage_form'], 'unit' => $m['unit'],
        'stock' => (int)$m['stock'], 'reorder' => (int)$m['reorder_level'], 'qty' => $need, 'cost' => (float)$m['purchase_price'],
        'supplier_id' => $m['supplier_id'] ? (int)$m['supplier_id'] : 0, 'why' => (int)$m['stock'] <= 0 ? 'Out of stock' : 'Low stock', 'urgent' => false];
}
foreach ($reqs as $r) {
    $key = $r['medicine_id'] ? 'm' . $r['medicine_id'] : 'n' . md5(mb_strtolower($r['medicine_name']));
    if (isset($items[$key])) {
        $items[$key]['qty'] += (int)$r['qty'];
        $items[$key]['why'] .= ' + requested';
        $items[$key]['urgent'] = $items[$key]['urgent'] || $r['urgent'];
        continue;
    }
    $sup = 0; $cost = 0; $stock = 0; $unit = '';
    if ($r['medicine_id']) {
        $m = db()->prepare('SELECT m.purchase_price, m.unit, ' . stock_sql() . ' stock,
            (SELECT b.supplier_id FROM medicine_batches b WHERE b.medicine_id = m.id AND b.supplier_id IS NOT NULL ORDER BY b.id DESC LIMIT 1) sid FROM medicines m WHERE m.id = ?');
        $m->execute([$r['medicine_id']]);
        if ($row = $m->fetch()) { $sup = (int)$row['sid']; $cost = (float)$row['purchase_price']; $stock = (int)$row['stock']; $unit = $row['unit']; }
    }
    $items[$key] = ['medicine_id' => (int)$r['medicine_id'], 'name' => $r['medicine_name'], 'form' => '', 'unit' => $unit, 'stock' => $stock, 'reorder' => 0,
        'qty' => (int)$r['qty'], 'cost' => $cost, 'supplier_id' => $sup, 'why' => 'Customer request', 'urgent' => (bool)$r['urgent']];
}

$sups = db()->query('SELECT id, name, contact_person, phone FROM suppliers WHERE is_active = 1 ORDER BY name')->fetchAll();
$supById = array_column($sups, null, 'id');
$groups = [];
foreach ($items as $it) {
    $sid = isset($supById[$it['supplier_id']]) ? $it['supplier_id'] : 0;
    if ($supFilter && $sid !== $supFilter) continue;
    $groups[$sid][] = $it;
}
uksort($groups, fn($a, $b) => ($a === 0) <=> ($b === 0) ?: strcmp($supById[$a]['name'] ?? '', $supById[$b]['name'] ?? ''));
foreach ($groups as &$g) usort($g, fn($a, $b) => [$b['urgent'], $a['name']] <=> [$a['urgent'], $b['name']]);
unset($g);

$pageTitle = 'Purchase Order';
require __DIR__ . '/includes/header.php';
?>
<div class="toolbar no-print">
  <form class="toolbar" style="margin:0"><div><label>Supplier</label><select name="supplier" onchange="this.form.submit()"><option value="0">All suppliers</option>
    <?php foreach ($sups as $s): ?><option value="<?= $s['id'] ?>" <?= $supFilter === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['name']) ?></option><?php endforeach; ?></select></div></form>
  <button class="btn sec" type="button" onclick="window.print()">🖨 Print / Save as PDF</button>
</div>
<p class="muted no-print">This list is made automatically from medicines at or below their reorder level and from pending medicine requests, grouped by the supplier who last supplied each medicine. Change the quantities if needed, then print it (choose "Save as PDF" to get a PDF) or send it to the supplier on WhatsApp.</p>
<?php if (!$groups): ?><div class="card"><p class="muted">Nothing to order right now. All medicines are above their reorder level and there are no pending requests.</p></div><?php endif; ?>
<?php foreach ($groups as $sid => $list): $sp = $supById[$sid] ?? null; $total = 0; ?>
<div class="card po" data-supplier="<?= e($sp['name'] ?? '') ?>" data-phone="<?= e($sp['phone'] ?? '') ?>">
  <div class="po-head">
    <div><h3 style="margin:0"><?= $sp ? e($sp['name']) : 'Supplier not known yet' ?></h3>
      <small class="muted"><?= $sp ? e(trim(($sp['contact_person'] ?? '') . ' · ' . ($sp['phone'] ?? ''), ' ·')) : 'These were never bought from a supplier in this app. Choose a supplier when ordering.' ?></small></div>
    <div class="print-only" style="text-align:right"><b><?= e(setting('pharmacy_name')) ?></b><br><small><?= e(setting('address')) ?> <?= e(setting('phone')) ?></small><br><small>Purchase order · <?= date('d M Y') ?></small></div>
    <?php if ($sp && $sp['phone']): ?><button type="button" class="btn sm no-print wa">📲 Send on WhatsApp</button><?php endif; ?>
  </div>
  <table>
    <tr><th>Medicine</th><th class="no-print">Why</th><th class="num no-print">In stock</th><th class="num">Order qty</th><th class="num">Est. rate</th><th class="num">Est. amount</th></tr>
    <?php foreach ($list as $it): $total += $it['qty'] * $it['cost']; ?>
    <tr data-name="<?= e($it['name']) ?>" data-unit="<?= e($it['unit']) ?>" data-cost="<?= $it['cost'] ?>">
      <td><b><?= e($it['name']) ?></b> <?= $it['urgent'] ? '<span class="badge red">Urgent</span>' : '' ?><br><small class="muted"><?= e($it['form']) ?></small></td>
      <td class="no-print"><small><?= e($it['why']) ?></small></td>
      <td class="num no-print"><?= $it['stock'] ?><?= $it['reorder'] ? '<br><small class="muted">reorder at ' . $it['reorder'] . '</small>' : '' ?></td>
      <td class="num"><input type="number" min="0" class="poq" value="<?= (int)$it['qty'] ?>" style="width:90px;min-width:0;text-align:right"> <small><?= e($it['unit']) ?></small></td>
      <td class="num"><?= $it['cost'] > 0 ? money($it['cost']) : '—' ?></td>
      <td class="num line"><?= $it['cost'] > 0 ? money($it['qty'] * $it['cost']) : '—' ?></td>
    </tr>
    <?php endforeach; ?>
    <tr class="tot"><td colspan="3" class="no-print"></td><td colspan="2" class="num"><b>Estimated total</b></td><td class="num"><b class="ptotal"><?= money($total) ?></b></td></tr>
  </table>
</div>
<?php endforeach; ?>
<script>
const CUR = <?= json_encode(setting('currency', 'Tk')) ?>;
const fmtT = n => CUR + ' ' + n.toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g, ',');
document.querySelectorAll('.po').forEach(po => {
  const recalc = () => { let t = 0; po.querySelectorAll('tr[data-name]').forEach(tr => { const q = parseInt(tr.querySelector('.poq').value) || 0, c = parseFloat(tr.dataset.cost) || 0; tr.querySelector('.line').textContent = c > 0 ? fmtT(q * c) : '—'; t += q * c; }); po.querySelector('.ptotal').textContent = fmtT(t); };
  po.addEventListener('input', recalc);
  const wa = po.querySelector('.wa');
  if (wa) wa.addEventListener('click', () => {
    const lines = [...po.querySelectorAll('tr[data-name]')].map(tr => ({ n: tr.dataset.name, q: parseInt(tr.querySelector('.poq').value) || 0, u: tr.dataset.unit })).filter(l => l.q > 0);
    if (!lines.length) { appAlert('All quantities are 0.'); return; }
    const text = 'Purchase order from ' + <?= json_encode(setting('pharmacy_name')) ?> + ' (' + new Date().toLocaleDateString('en-GB') + ')\n\n'
      + lines.map((l, i) => (i + 1) + '. ' + l.n + ' - ' + l.q + ' ' + l.u).join('\n') + '\n\nPlease confirm availability and delivery date. Thank you.';
    let ph = po.dataset.phone.replace(/\D/g, ''); if (ph.startsWith('0')) ph = '88' + ph;
    window.open('https://wa.me/' + ph + '?text=' + encodeURIComponent(text), '_blank');
  });
});
</script>
<?php require __DIR__ . '/includes/footer.php';
