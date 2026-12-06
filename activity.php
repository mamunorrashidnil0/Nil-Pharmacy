<?php
require __DIR__ . '/includes/bootstrap.php';
$user = require_login(['activity']);
$uid = (int)get('user');
$where = $uid ? 'WHERE a.user_id = ?' : ''; $params = $uid ? [$uid] : [];
$c = db()->prepare("SELECT COUNT(*) FROM activity_log a $where"); $c->execute($params);
[$page, $pages, $offset, $per] = paginate((int)$c->fetchColumn(), 50);
$st = db()->prepare("SELECT a.*, u.name uname FROM activity_log a LEFT JOIN users u ON u.id = a.user_id $where ORDER BY a.id DESC LIMIT $per OFFSET $offset");
$st->execute($params); $rows = $st->fetchAll();
$users = db()->query('SELECT id, name FROM users ORDER BY name')->fetchAll();
$pageTitle = 'Activity Log';
require __DIR__ . '/includes/header.php';
?>
<form class="toolbar"><div><label>Staff</label><select name="user" onchange="this.form.submit()"><option value="">All</option>
  <?php foreach ($users as $u): ?><option value="<?= $u['id'] ?>" <?= $uid == $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option><?php endforeach; ?></select></div></form>
<div class="card table-wrap"><table><tr><th>Time</th><th>Staff</th><th>Action</th><th>Details</th><th>IP</th></tr>
  <?php foreach ($rows as $r): ?><tr><td><?= fmt_dt($r['created_at'] ?? null) ?></td><td><?= e($r['uname'] ?? '—') ?></td><td><span class="badge"><?= e($r['action']) ?></span></td><td><?= e($r['details']) ?></td><td><small><?= e($r['ip']) ?></small></td></tr><?php endforeach; ?>
</table><?= pagination_links($page, $pages) ?></div>
<?php require __DIR__ . '/includes/footer.php';
