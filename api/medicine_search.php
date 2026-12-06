<?php
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json');
if (!can('pos', 'medicines', 'purchases')) { http_response_code(401); echo '[]'; exit; }
$q = trim((string)($_GET['q'] ?? ''));
if ($q === '') { echo '[]'; exit; }
$st = db()->prepare('SELECT m.id, m.barcode, m.brand_name, m.generic_name, m.strength, m.dosage_form, m.unit, m.selling_price, m.purchase_price, m.prescription_required, m.rack_location,
    ' . stock_sql() . ' AS stock
  FROM medicines m
  WHERE m.is_active = 1 AND (m.barcode = ? OR m.brand_name LIKE ? OR m.generic_name LIKE ?)
  ORDER BY (m.barcode = ?) DESC, (m.brand_name LIKE ?) DESC, m.brand_name LIMIT 20');
$st->execute([$q, "%$q%", "%$q%", $q, "$q%"]);
$rows = $st->fetchAll();
$showCost = can('view_cost');
$alt = db()->prepare('SELECT m.id, m.brand_name, m.generic_name, m.strength, m.dosage_form, m.unit, m.selling_price, m.purchase_price, m.prescription_required, m.rack_location,
    ' . stock_sql() . ' AS stock FROM medicines m
  WHERE m.is_active = 1 AND m.id <> ? AND m.generic_name = ? AND (m.strength <=> ?) HAVING stock > 0 ORDER BY stock DESC LIMIT 5');
$out = [];
foreach ($rows as $r) {
    $r['exact'] = $r['barcode'] !== null && $r['barcode'] !== '' && strcasecmp($r['barcode'], $q) === 0 ? 1 : 0;
    unset($r['barcode']);
    $out[] = $r;
    // Out of stock: suggest other brands with the same generic and strength
    if ((int)$r['stock'] <= 0 && $r['generic_name']) {
        $alt->execute([$r['id'], $r['generic_name'], $r['strength']]);
        foreach ($alt->fetchAll() as $a) { $a['alt_of'] = $r['brand_name']; $a['exact'] = 0; $out[] = $a; }
    }
}
$rows = $out;
foreach ($rows as &$r) { if ($showCost) $r['purchase_price'] = (float)$r['purchase_price']; else unset($r['purchase_price']); $r['id'] = (int)$r['id']; $r['stock'] = (int)$r['stock']; $r['selling_price'] = (float)$r['selling_price']; $r['prescription_required'] = (int)$r['prescription_required']; }
echo json_encode($rows);
