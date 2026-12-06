<?php
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json');
$u = current_user();
if (!$u || !can('users')) { http_response_code(403); echo '{}'; exit; }
$name = trim((string)($_GET['u'] ?? '')); $except = (int)($_GET['except'] ?? 0);
$st = db()->prepare('SELECT name, role FROM users WHERE username = ? AND id <> ?');
$st->execute([$name, $except]);
$row = $st->fetch();
echo json_encode(['taken' => (bool)$row, 'role' => $row ? (ROLE_LABELS[$row['role']] ?? $row['role']) : null, 'name' => $row['name'] ?? null]);
