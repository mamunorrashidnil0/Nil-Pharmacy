<?php
// Serves private staff images only to people allowed to see them.
require __DIR__ . '/includes/bootstrap.php';
$me = current_user();
if (!$me) { http_response_code(403); exit; }
$type = $_GET['type'] ?? '';
$id = (int)($_GET['id'] ?? 0);
if ($type === 'rx') {
    // Prescription photo of a sale: anyone who can see sales
    if (!can('sales', 'pos')) { http_response_code(403); exit; }
    $st = db()->prepare('SELECT prescription_image FROM sales WHERE id = ?');
    $st->execute([$id]);
    $rel = $st->fetchColumn();
    if (!$rel || !preg_match('#^uploads/private/[A-Za-z0-9_.-]+$#', $rel) || !is_file(__DIR__ . '/' . $rel)) { http_response_code(404); exit; }
    $path = __DIR__ . '/' . $rel;
    header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
    header('Content-Length: ' . filesize($path));
    header('X-Content-Type-Options: nosniff');
    readfile($path);
    exit;
}
$st = db()->prepare('SELECT photo, nid_image FROM users WHERE id = ?');
$st->execute([$id]);
$u = $st->fetch();
if (!$u) { http_response_code(404); exit; }
if ($type === 'photo') {
    $rel = $u['photo'];                       // any logged-in staff can see staff photos
} elseif ($type === 'nid' && (can('users') || $id === (int)$me['id'])) {
    $rel = $u['nid_image'];                   // NID: admin, or the staff member themself
} else {
    http_response_code(403); exit;
}
if (!$rel || !preg_match('#^uploads/private/[A-Za-z0-9_.-]+$#', $rel) || !is_file(__DIR__ . '/' . $rel)) { http_response_code(404); exit; }
$path = __DIR__ . '/' . $rel;
header('Content-Type: ' . (new finfo(FILEINFO_MIME_TYPE))->file($path));
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
