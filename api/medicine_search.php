<?php
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json');
if (!can('pos', 'medicines', 'purchases')) { http_response_code(401); echo '[]'; exit; }
$q = trim((string)($_GET['q'] ?? ''));
if ($q === '') { echo '[]'; exit; }
$st = db()->prepare('SELECT m.id, m.brand_name, m.generic_name, m.strength, m.dosage_form, m.unit, m.selling_price, m.purchase_price, m.prescription_required, m.rack_location,
    ' . stock_sql() . ' AS stock
  FROM medicines m
  WHERE m.is_active = 1 AND (m.barcode = ? OR m.brand_name LIKE ? OR m.generic_name LIKE ?)
  ORDER BY (m.barcode = ?) DESC, (m.brand_name LIKE ?) DESC, m.brand_name LIMIT 20');
$st->execute([$q, "%$q%", "%$q%", $q, "$q%"]);
$rows = $st->fetchAll();
$showCost = can('view_cost');
foreach ($rows as &$r) { if ($showCost) $r['purchase_price'] = (float)$r['purchase_price']; else unset($r['purchase_price']); $r['id'] = (int)$r['id']; $r['stock'] = (int)$r['stock']; $r['selling_price'] = (float)$r['selling_price']; $r['prescription_required'] = (int)$r['prescription_required']; }
echo json_encode($rows);
