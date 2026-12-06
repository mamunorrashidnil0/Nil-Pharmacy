<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['medicines', 'pos', 'med_requests']);
$canManage = can('med_requests');
const REQ_STATUS = ['pending' => ['Pending', 'amb'], 'ordered' => ['Ordered', 'blue'], 'received' => ['Received', 'grn'], 'rejected' => ['Rejected', 'red'], 'cancelled' => ['Cancelled', '']];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    try {
        if ($action === 'create') {
            $mid = (int)post('medicine_id') ?: null;
            $name = post('medicine_name');
            if ($mid) {
                $m = db()->prepare('SELECT brand_name, strength FROM medicines WHERE id = ?'); $m->execute([$mid]); $m = $m->fetch();
                if (!$m) $mid = null; else $name = trim($m['brand_name'] . ' ' . $m['strength']);
            }
            if ($name === '') throw new RuntimeException('Enter the medicine name.');
            $qty = max(1, (int)post('quantity'));
            $phone = post('customer_phone');
            if ($phone !== '' && !valid_phone($phone)) throw new RuntimeException('Customer phone must be 11 digits and start with 013-019.');
            db()->prepare('INSERT INTO medicine_requests (medicine_id, medicine_name, quantity, priority, customer_name, customer_phone, note, requested_by) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([$mid, mb_substr($name, 0, 150), $qty, post('priority') === 'urgent' ? 'urgent' : 'normal', post('customer_name') ?: null, $phone ?: null, post('note') ?: null, $user['id']]);
            log_activity('medicine_request', "Requested $qty x $name");
            flash('success', "Request saved: $qty × $name. The pharmacist/admin will see it.");
        } elseif (in_array($action, ['ordered', 'received', 'rejected', 'pending'], true)) {
            if (!$canManage) deny_access();
            $id = (int)post('id');
            db()->prepare('UPDATE medicine_requests SET status = ?, status_note = ?, handled_by = ?, handled_at = NOW() WHERE id = ?')
                ->execute([$action, post('status_note') ?: null, $user['id'], $id]);
            log_activity('medicine_request_update', "Request #$id marked $action");
            flash('success', 'Request marked as ' . REQ_STATUS[$action][0] . '.');
        } elseif ($action === 'cancel') {
            $id = (int)post('id');
            $st = db()->prepare("UPDATE medicine_requests SET status = 'cancelled', handled_by = ?, handled_at = NOW() WHERE id = ? AND status = 'pending' AND (requested_by = ? OR ? = 1)");
            $st->execute([$user['id'], $id, $user['id'], $canManage ? 1 : 0]);
            flash($st->rowCount() ? 'success' : 'warning', $st->rowCount() ? 'Request cancelled.' : 'Only a pending request you made can be cancelled.');
        }
    } catch (RuntimeException $e) {
        flash('danger', $e->getMessage());
    }
    redirect('medicine_requests.php?' . http_build_query(['status' => get('status', 'open'), 'q' => get('q')]));
}

$status = get('status', 'open'); $q = get('q');
$where = []; $params = [];
if ($status === 'open') $where[] = "r.status IN ('pending','ordered')";
elseif (isset(REQ_STATUS[$status])) { $where[] = 'r.status = ?'; $params[] = $status; }
if ($q !== '') { $where[] = '(r.medicine_name LIKE ? OR r.customer_name LIKE ? OR r.customer_phone LIKE ?)'; array_push($params, "%$q%", "%$q%", "%$q%"); }
$w = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$cnt = db()->prepare("SELECT COUNT(*) FROM medicine_requests r $w"); $cnt->execute($params);
[$page, $pages, $offset, $per] = paginate((int)$cnt->fetchColumn(), 30);
$st = db()->prepare("SELECT r.*, u.name req_name, h.name handler_name, m.rack_location,
    (SELECT COALESCE(SUM(b.quantity),0) FROM medicine_batches b WHERE b.medicine_id = r.medicine_id AND b.expiry_date >= CURDATE()) AS stock
  FROM medicine_requests r JOIN users u ON u.id = r.requested_by LEFT JOIN users h ON h.id = r.handled_by LEFT JOIN medicines m ON m.id = r.medicine_id
  $w ORDER BY FIELD(r.status, 'pending', 'ordered', 'received', 'rejected', 'cancelled'), r.priority = 'urgent' DESC, r.created_at DESC LIMIT $per OFFSET $offset");
$st->execute($params);
$rows = $st->fetchAll();
$counts = db()->query('SELECT status, COUNT(*) n FROM medicine_requests GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
// Most requested (still open), so the buyer sees what to order first
$top = db()->query("SELECT medicine_name, medicine_id, SUM(quantity) qty, COUNT(*) times, MAX(priority = 'urgent') urgent FROM medicine_requests
  WHERE status IN ('pending','ordered') GROUP BY medicine_name, medicine_id ORDER BY urgent DESC, times DESC, qty DESC LIMIT 8")->fetchAll();

$pre = null;
if ($pid = (int)get('medicine')) { $m = db()->prepare('SELECT id, brand_name, strength FROM medicines WHERE id = ?'); $m->execute([$pid]); $pre = $m->fetch() ?: null; }
$pageTitle = 'Medicine Requests';
require __DIR__ . '/includes/header.php';
?>
<div class="grid g4">
  <a class="stat amb" href="?status=pending"><div class="lbl">Pending</div><div class="val"><?= (int)($counts['pending'] ?? 0) ?></div></a>
  <a class="stat" href="?status=ordered"><div class="lbl">Ordered</div><div class="val"><?= (int)($counts['ordered'] ?? 0) ?></div></a>
  <a class="stat grn" href="?status=received"><div class="lbl">Received</div><div class="val"><?= (int)($counts['received'] ?? 0) ?></div></a>
  <a class="stat" href="?status=all"><div class="lbl">All requests</div><div class="val"><?= array_sum($counts) ?></div></a>
</div><br>
<div class="grid g2">
  <div class="card">
    <h3>➕ Request a medicine</h3>
    <p class="muted" style="margin-top:0">A customer asked for something we do not have, or stock is running out? Note it here so it gets ordered.</p>
    <form method="post" id="reqForm"><?= csrf_field() ?><input type="hidden" name="action" value="create">
      <div class="search-box">
        <label>Medicine <span class="req">*</span></label>
        <input name="medicine_name" id="reqName" required autocomplete="off" placeholder="Type to search, or write a new medicine name" value="<?= e($pre ? trim($pre['brand_name'] . ' ' . $pre['strength']) : '') ?>">
        <input type="hidden" name="medicine_id" id="reqMid" value="<?= (int)($pre['id'] ?? 0) ?: '' ?>">
        <div class="results" id="reqResults" hidden></div>
        <small class="muted" id="reqHint"><?= $pre ? '✔ From the medicine list' : 'Not in the list? Just type the full name, strength and company.' ?></small>
      </div><br>
      <div class="row">
        <div><label>Quantity needed</label><input type="number" name="quantity" min="1" value="1"></div>
        <div><label>Priority</label><select name="priority"><option value="normal">Normal</option><option value="urgent">🔴 Urgent</option></select></div>
      </div>
      <div class="row">
        <div><label>Customer name (optional)</label><input name="customer_name" placeholder="Who is waiting for it"></div>
        <div><label>Customer phone (optional)</label><input name="customer_phone" data-check="phone" inputmode="numeric" placeholder="01XXXXXXXXX"></div>
      </div>
      <label>Note</label><input name="note" placeholder="e.g. doctor prescribed, needs by Friday"><br><br>
      <button class="btn">Save request</button>
    </form>
  </div>
  <div class="card">
    <h3>📋 Most requested (open)</h3>
    <table><tr><th>Medicine</th><th class="num">Times</th><th class="num">Total qty</th><th></th></tr>
    <?php foreach ($top as $t): ?><tr><td><?= $t['urgent'] ? '<span class="badge red">Urgent</span> ' : '' ?><?= e($t['medicine_name']) ?><?= $t['medicine_id'] ? '' : ' <span class="badge">New item</span>' ?></td>
      <td class="num"><?= (int)$t['times'] ?></td><td class="num"><?= (int)$t['qty'] ?></td>
      <td><?php if ($canManage && can('purchases') && $t['medicine_id']): ?><a class="btn sm sec" href="purchase_new.php?medicine=<?= (int)$t['medicine_id'] ?>">Purchase</a><?php endif; ?></td></tr><?php endforeach; ?>
    <?php if (!$top): ?><tr><td colspan="4" class="muted">No open requests. 👍</td></tr><?php endif; ?></table>
  </div>
</div>
<form class="toolbar">
  <div><label>Status</label><select name="status" onchange="this.form.submit()">
    <?php foreach (['open' => 'Open (pending + ordered)'] + array_map(fn($s) => $s[0], REQ_STATUS) + ['all' => 'All'] as $k => $l): ?><option value="<?= $k ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
  <div><label>Search</label><input name="q" value="<?= e($q) ?>" placeholder="Medicine, customer, phone"></div>
  <button class="btn sec">Search</button>
</form>
<div class="card table-wrap"><table>
  <tr><th>Date</th><th>Medicine</th><th class="num">Qty</th><th>Customer</th><th>Requested by</th><th>Status</th><th>Action</th></tr>
  <?php foreach ($rows as $r): [$sl, $sc] = REQ_STATUS[$r['status']]; ?>
  <tr>
    <td><?= fmt_date($r['created_at']) ?><br><small class="muted"><?= date('h:i A', strtotime($r['created_at'])) ?></small></td>
    <td class="name-col"><?= $r['priority'] === 'urgent' ? '<span class="badge red">Urgent</span> ' : '' ?><b><?= e($r['medicine_name']) ?></b>
      <br><small class="muted"><?= $r['medicine_id'] ? 'In stock now: ' . (int)$r['stock'] . ($r['rack_location'] ? ' · 📍 ' . e($r['rack_location']) : '') : 'Not in medicine list' ?><?= $r['note'] ? ' · ' . e($r['note']) : '' ?></small></td>
    <td class="num"><?= (int)$r['quantity'] ?></td>
    <td class="nowrap"><?= e($r['customer_name'] ?: '—') ?><?= $r['customer_phone'] ? '<br><small class="muted">' . e($r['customer_phone']) . '</small>' : '' ?></td>
    <td class="nowrap"><?= e($r['req_name']) ?></td>
    <td><span class="badge <?= $sc ?>"><?= $sl ?></span><?php if ($r['handler_name'] && $r['status'] !== 'pending'): ?><br><small class="muted">by <?= e($r['handler_name']) ?><?= $r['status_note'] ? ': ' . e($r['status_note']) : '' ?></small><?php endif; ?></td>
    <td class="actions"><div class="row-actions">
      <?php if ($canManage && in_array($r['status'], ['pending', 'ordered'], true)): ?>
        <form method="post" class="inline" action="?<?= e(http_build_query(['status' => $status, 'q' => $q])) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>">
          <input name="status_note" placeholder="note (optional)" style="width:110px;min-width:0;padding:4px 6px">
          <?php if ($r['status'] === 'pending'): ?><button class="btn sm sec" name="action" value="ordered">Ordered</button><?php endif; ?>
          <button class="btn sm" name="action" value="received">Received</button>
          <button class="btn sm red" name="action" value="rejected" data-confirm="Reject this request?">Reject</button>
        </form>
      <?php elseif ($r['status'] === 'pending' && (int)$r['requested_by'] === (int)$user['id']): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn sm sec" name="action" value="cancel" data-confirm="Cancel your request?">Cancel</button></form>
      <?php elseif ($canManage && in_array($r['status'], ['rejected', 'received'], true)): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $r['id'] ?>"><button class="btn sm sec" name="action" value="pending">Reopen</button></form>
      <?php else: ?>—<?php endif; ?>
    </div></td>
  </tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="7" class="muted">No requests here.</td></tr><?php endif; ?>
</table><?= pagination_links($page, $pages) ?></div>
<script>
(function () {
  const input = document.getElementById('reqName'), mid = document.getElementById('reqMid'), box = document.getElementById('reqResults'), hint = document.getElementById('reqHint');
  const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  let t;
  input.addEventListener('input', () => {
    mid.value = ''; hint.textContent = 'Not in the list? Just type the full name, strength and company.';
    clearTimeout(t); t = setTimeout(async () => {
      const q = input.value.trim(); if (q.length < 2) { box.hidden = true; return; }
      const res = await (await fetch('api/medicine_search.php?q=' + encodeURIComponent(q))).json();
      box.innerHTML = res.map(m => `<div data-id="${m.id}" data-name="${esc(m.brand_name + ' ' + (m.strength || ''))}"><b>${esc(m.brand_name)}</b> ${esc(m.strength)} <small class="muted">${esc(m.generic_name)} · stock ${m.stock}</small></div>`).join('')
        || '<div class="muted">Not in the list. It will be saved as a new item.</div>';
      box.hidden = false;
    }, 200);
  });
  box.addEventListener('click', e => { const d = e.target.closest('[data-id]'); if (!d) return; mid.value = d.dataset.id; input.value = d.dataset.name; box.hidden = true; hint.textContent = '✔ From the medicine list'; });
  document.addEventListener('click', e => { if (!e.target.closest('.search-box')) box.hidden = true; });
})();
</script>
<?php require __DIR__ . '/includes/footer.php';
