<?php
// Shift closing: at the end of a shift the cashier counts the cash drawer and checks it against the sales
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['pos']);
$isAdmin = can('users');

/** Totals for one user's sales between two times. Original paid = paid now + any refund given later. */
function shift_totals(int $uid, string $from, string $to): array
{
    $st = db()->prepare("SELECT s.payment_method m, COUNT(*) n,
        SUM(s.paid + COALESCE((SELECT SUM(r.refund_amount) FROM sale_returns r WHERE r.sale_id = s.id), 0)) amt
      FROM sales s WHERE s.user_id = ? AND s.created_at > ? AND s.created_at <= ? GROUP BY s.payment_method");
    $st->execute([$uid, $from, $to]);
    $t = ['n' => 0] + array_fill_keys(array_keys(SALE_PAY_METHODS), 0.0);
    foreach ($st->fetchAll() as $r) { $t[$r['m']] = round((float)$r['amt'], 2); $t['n'] += (int)$r['n']; }
    $rf = db()->prepare('SELECT COALESCE(SUM(refund_amount),0) FROM sale_returns WHERE user_id = ? AND created_at > ? AND created_at <= ?');
    $rf->execute([$uid, $from, $to]);
    $t['refunds'] = round((float)$rf->fetchColumn(), 2);
    return $t;
}

$last = db()->prepare('SELECT MAX(period_end) FROM shift_closings WHERE user_id = ?');
$last->execute([$user['id']]);
$start = $last->fetchColumn() ?: date('Y-m-d 00:00:00');
$now = date('Y-m-d H:i:s');
$t = shift_totals((int)$user['id'], $start, $now);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $opening = round(max(0, (float)post('opening_cash')), 2);
    if (post('counted_cash') === '' || !is_numeric(post('counted_cash'))) { flash('danger', 'Enter the cash you counted in the drawer.'); redirect('shift_close.php'); }
    $counted = round(max(0, (float)post('counted_cash')), 2);
    $expected = round($opening + $t['cash'] - $t['refunds'], 2);
    $diff = round($counted - $expected, 2);
    db()->prepare('INSERT INTO shift_closings (user_id, period_start, period_end, invoices, opening_cash, cash_sales, cash_refunds, expected_cash, counted_cash, difference,
        bkash, nagad, banglaqr, card, note) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$user['id'], $start, $now, $t['n'], $opening, $t['cash'], $t['refunds'], $expected, $counted, $diff, $t['bkash'], $t['nagad'], $t['banglaqr'], $t['card'], post('note') ?: null]);
    $newId = (int)db()->lastInsertId();
    log_activity('shift_close', 'Shift closed: expected cash ' . $expected . ', counted ' . $counted . ', difference ' . $diff);
    flash($diff == 0.0 ? 'success' : 'warning', 'Shift closed. ' . ($diff == 0.0 ? 'Cash matches exactly.' : ($diff > 0 ? 'Cash is MORE by ' : 'Cash is SHORT by ') . money(abs($diff)) . '.'));
    redirect('shift_close.php?view=' . $newId);
}

$viewId = (int)get('view');
$hist = $isAdmin
    ? db()->query('SELECT sc.*, u.name uname FROM shift_closings sc JOIN users u ON u.id = sc.user_id ORDER BY sc.id DESC LIMIT 50')->fetchAll()
    : (function () use ($user) { $x = db()->prepare('SELECT sc.*, u.name uname FROM shift_closings sc JOIN users u ON u.id = sc.user_id WHERE sc.user_id = ? ORDER BY sc.id DESC LIMIT 50'); $x->execute([$user['id']]); return $x->fetchAll(); })();
$shown = null;
foreach ($hist as $h) if ((int)$h['id'] === $viewId) $shown = $h;

$pageTitle = 'Shift Closing';
require __DIR__ . '/includes/header.php';
?>
<?php if ($shown): ?>
<div class="card shift-slip" style="max-width:520px">
  <h3>Shift closing slip <button type="button" class="btn sm sec no-print" style="float:right" onclick="window.print()">🖨 Print</button></h3>
  <p><b><?= e($shown['uname']) ?></b><br><?= fmt_dt($shown['period_start']) ?> → <?= fmt_dt($shown['period_end']) ?> · <?= (int)$shown['invoices'] ?> invoices</p>
  <table class="summary">
    <tr><td>Opening cash</td><td class="num"><?= money($shown['opening_cash']) ?></td></tr>
    <tr><td>+ Cash sales</td><td class="num"><?= money($shown['cash_sales']) ?></td></tr>
    <tr><td>− Cash refunds</td><td class="num"><?= money($shown['cash_refunds']) ?></td></tr>
    <tr class="tot"><td>Expected cash</td><td class="num"><?= money($shown['expected_cash']) ?></td></tr>
    <tr><td>Counted cash</td><td class="num"><?= money($shown['counted_cash']) ?></td></tr>
    <tr><td><b>Difference</b></td><td class="num"><span class="badge <?= $shown['difference'] == 0 ? 'grn' : 'red' ?>"><?= ($shown['difference'] > 0 ? '+' : '') . money($shown['difference']) ?></span></td></tr>
    <tr><td>bKash</td><td class="num"><?= money($shown['bkash']) ?></td></tr>
    <tr><td>Nagad</td><td class="num"><?= money($shown['nagad']) ?></td></tr>
    <tr><td>Bangla QR</td><td class="num"><?= money($shown['banglaqr']) ?></td></tr>
    <tr><td>Card</td><td class="num"><?= money($shown['card']) ?></td></tr>
  </table>
  <?php if ($shown['note']): ?><p>Note: <?= e($shown['note']) ?></p><?php endif; ?>
  <p class="print-only"><br>Signature: ____________________</p>
</div>
<?php endif; ?>
<div class="grid g2 no-print">
  <div class="card">
    <h3>Close my shift</h3>
    <p class="muted" style="margin-top:0">Sales by <b><?= e($user['name']) ?></b> from <b><?= fmt_dt($start) ?></b> until now · <?= (int)$t['n'] ?> invoices</p>
    <table class="summary">
      <?php foreach (SALE_PAY_METHODS as $k => $l): ?><tr><td><?= e($l) ?></td><td class="num"><?= money($t[$k]) ?></td></tr><?php endforeach; ?>
      <tr><td>Cash refunds given</td><td class="num">− <?= money($t['refunds']) ?></td></tr>
    </table>
    <form method="post"><?= csrf_field() ?>
      <div class="row">
        <div><label>Opening cash in drawer</label><input type="number" step="0.01" min="0" name="opening_cash" id="op" value="0"></div>
        <div><label>Cash counted now *</label><input type="number" step="0.01" min="0" name="counted_cash" id="ct" required></div>
      </div>
      <p>Expected cash: <b id="exp"></b> · Difference: <b id="dif">—</b></p>
      <label>Note</label><input name="note" placeholder="e.g. Tk 500 given to owner"><br><br>
      <button class="btn" data-confirm="Close the shift with these figures?">Close shift</button>
    </form>
  </div>
  <div class="card table-wrap">
    <h3><?= $isAdmin ? 'Shift closings (all staff)' : 'My shift closings' ?></h3>
    <table><tr><th>Closed</th><?php if ($isAdmin): ?><th>Staff</th><?php endif; ?><th class="num">Expected</th><th class="num">Counted</th><th class="num">Difference</th><th></th></tr>
      <?php foreach ($hist as $h): ?><tr><td><?= fmt_dt($h['period_end']) ?></td><?php if ($isAdmin): ?><td><?= e($h['uname']) ?></td><?php endif; ?>
        <td class="num"><?= money($h['expected_cash']) ?></td><td class="num"><?= money($h['counted_cash']) ?></td>
        <td class="num"><span class="badge <?= $h['difference'] == 0 ? 'grn' : 'red' ?>"><?= ($h['difference'] > 0 ? '+' : '') . money($h['difference']) ?></span></td>
        <td class="actions"><a class="btn sm sec" href="?view=<?= $h['id'] ?>">Slip</a></td></tr><?php endforeach; ?>
      <?php if (!$hist): ?><tr><td colspan="6" class="muted">No shifts closed yet.</td></tr><?php endif; ?>
    </table>
  </div>
</div>
<script>
const CASH = <?= json_encode($t['cash'] - $t['refunds']) ?>;
const f = n => n.toFixed(2);
function sc() { const op = parseFloat(document.getElementById('op').value) || 0, ct = document.getElementById('ct').value, exp = op + CASH;
  document.getElementById('exp').textContent = f(exp);
  const d = document.getElementById('dif');
  if (ct === '') { d.textContent = '—'; d.style.color = ''; return; }
  const v = (parseFloat(ct) || 0) - exp; d.textContent = (v > 0 ? '+' : '') + f(v) + (Math.abs(v) < 0.005 ? ' (matches)' : v > 0 ? ' (more)' : ' (short)'); d.style.color = Math.abs(v) < 0.005 ? '#16a34a' : '#dc2626'; }
document.getElementById('op').addEventListener('input', sc); document.getElementById('ct').addEventListener('input', sc); sc();
</script>
<?php require __DIR__ . '/includes/footer.php';
