<?php
ob_start('translate_html');   // Bangla screen text (see includes/lang.php)
$__u = current_user();
$__page = basename($_SERVER['SCRIPT_NAME']);
$__nav = [
    ['dashboard.php', 'Dashboard', '🏠', null],
    ['pos.php', 'New Sale', '🧾', 'pos'],
    ['sales.php', 'Sales History', '📜', 'sales'],
    ['returns.php', 'Return History', '↩️', 'returns'],
    ['shift_close.php', 'Shift Closing', '💵', 'pos'],
    ['medicines.php', 'Medicines', '💊', 'medicines'],
    ['medicine_requests.php', 'Medicine Requests', '📝', ['medicines', 'pos', 'med_requests']],
    ['stock.php', 'Stock & Expiry', '📦', 'stock'],
    ['purchases.php', 'Purchases', '🚚', 'purchases'],
    ['purchase_order.php', 'Purchase Order', '📋', 'purchases'],
    ['suppliers.php', 'Suppliers', '🏭', 'suppliers'],
    ['customers.php', 'Customers', '👥', 'customers'],
    ['reports.php', 'Reports', '📊', 'reports'],
    ['users.php', 'Staff', '🧑‍⚕️', 'users'],
    ['settings.php', 'Settings', '⚙️', 'settings'],
    ['sms.php', 'SMS', '✉️', 'settings'],
    ['backup.php', 'Backup', '💾', 'backup'],
    ['activity.php', 'Activity Log', '🕒', 'activity'],
];
$__active = [
    'medicine_form.php' => 'medicines.php', 'purchase_new.php' => 'purchases.php', 'purchase_view.php' => 'purchases.php',
    'sale_view.php' => 'sales.php', 'sale_return.php' => 'returns.php', 'customer_view.php' => 'customers.php', 'supplier_view.php' => 'suppliers.php', 'supplier_return.php' => 'stock.php',
][$__page] ?? $__page;
?><!DOCTYPE html>
<html lang="<?= current_lang() ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="csrf" content="<?= e(csrf_token()) ?>">
<?php if ($__u): ?><meta name="idle-timeout" content="<?= max(1, (int)setting('session_timeout_minutes', '30')) * 60 ?>"><?php endif; ?>
<title><?= e(($pageTitle ?? 'Dashboard') . ' | ' . setting('pharmacy_name', 'Nil Pharmacy')) ?></title>
<?php if (favicon_url() !== ''): ?><link rel="icon" href="<?= e(favicon_url()) ?>"><?php endif; ?>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php if ($__u): ?>
<div class="layout">
  <aside class="sidebar" id="sidebar">
    <a class="brand" href="dashboard.php"><?php if (favicon_url() !== ''): ?><img src="<?= e(favicon_url()) ?>" alt=""><?php endif; ?><span><?= e(setting('pharmacy_name', 'Nil Pharmacy')) ?></span></a>
    <nav>
      <?php foreach ($__nav as [$href, $label, $icon, $perm]):
          if ($perm && !can(...(array)$perm)) continue;
          $__badge = '';
          if ($href === 'medicine_requests.php' && can('med_requests')) {
              try { $__n = (int)db()->query("SELECT COUNT(*) FROM medicine_requests WHERE status = 'pending'")->fetchColumn(); } catch (PDOException $__e) { $__n = 0; }
              if ($__n) $__badge = ' <span class="nav-badge">' . $__n . '</span>';
          } ?>
        <a href="<?= $href ?>" class="<?= $__active === $href ? 'active' : '' ?>"><span><?= $icon ?></span> <?= $label ?><?= $__badge ?></a>
      <?php endforeach; ?>
    </nav>
  </aside>
  <div class="main">
    <header class="topbar">
      <button class="menu-btn" onclick="document.getElementById('sidebar').classList.toggle('open')">☰</button>
      <h1><?= e($pageTitle ?? '') ?></h1>
      <div class="user-box">
        <span class="me"><?= $__u['photo'] ? '<img class="avatar" src="file.php?type=photo&id=' . (int)$__u['id'] . '" alt="">' : '<span class="avatar ph">' . e(mb_strtoupper(mb_substr($__u['name'], 0, 1))) . '</span>' ?> <?= e($__u['name']) ?> <small class="badge"><?= e(ROLE_LABELS[$__u['role']] ?? $__u['role']) ?></small></span>
        <form method="post" action="lang_switch.php" class="inline lang-switch"><?= csrf_field() ?><button class="link" name="lang" value="<?= current_lang() === 'bn' ? 'en' : 'bn' ?>" title="Language / ভাষা"><?= current_lang() === 'bn' ? 'English' : 'বাংলা' ?></button></form>
        <a href="profile.php">Profile</a>
        <form method="post" action="logout.php" class="inline"><?= csrf_field() ?><button class="link">Logout</button></form>
      </div>
    </header>
    <main class="content">
<?php else: ?>
<div class="auth-wrap<?= !empty($wideAuth) ? ' wide' : '' ?>">
<form method="post" action="lang_switch.php" class="auth-lang"><?= csrf_field() ?><button class="link" name="lang" value="<?= current_lang() === 'bn' ? 'en' : 'bn' ?>"><?= current_lang() === 'bn' ? 'English' : 'বাংলা' ?></button></form>
<?php endif; ?>
<?php foreach (take_flashes() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
<?php endforeach; ?>
