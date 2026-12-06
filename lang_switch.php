<?php
// Switch the screen language between English and Bangla
require __DIR__ . '/includes/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $lang = post('lang') === 'bn' ? 'bn' : 'en';
    $_SESSION['lang'] = $lang;
    if ($u = current_user()) db()->prepare('UPDATE users SET lang = ? WHERE id = ?')->execute([$lang, $u['id']]);
}
// Go back to the same page (only within this app)
$back = 'dashboard.php';
$ref = parse_url((string)($_SERVER['HTTP_REFERER'] ?? ''));
if (($ref['host'] ?? '') . (isset($ref['port']) ? ':' . $ref['port'] : '') === ($_SERVER['HTTP_HOST'] ?? '') && !empty($ref['path'])) {
    $page = basename($ref['path']);
    if (preg_match('/^[a-z_]+\.php$/', $page)) $back = $page . (isset($ref['query']) ? '?' . $ref['query'] : '');
}
if (!current_user() && !in_array(basename(strtok($back, '?')), ['login.php', 'forgot_password.php', 'first_login.php', 'password_otp.php', 'setup.php'], true)) $back = 'login.php';
redirect($back);
