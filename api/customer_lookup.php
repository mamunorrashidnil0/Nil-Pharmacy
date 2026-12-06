<?php
// New Sale: find a customer by phone to show their discount and loyalty points
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json');
if (!can('pos')) { http_response_code(401); echo 'null'; exit; }
$phone = preg_replace('/\D/', '', (string)($_GET['phone'] ?? ''));
if (!valid_phone($phone)) { echo 'null'; exit; }
$st = db()->prepare('SELECT name, discount_percent, points FROM customers WHERE phone = ?');
$st->execute([$phone]);
$c = $st->fetch();
echo $c ? json_encode(['name' => $c['name'], 'discount_percent' => (float)$c['discount_percent'], 'points' => (int)$c['points']]) : 'null';
