<?php
require __DIR__ . '/includes/bootstrap.php';
$count = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($count === 0) redirect('setup.php');
redirect(current_user() ? 'dashboard.php' : 'login.php');
