<?php
require __DIR__ . '/includes/bootstrap.php';
$me = require_login(['users']);

$form = ['name' => '', 'username' => '', 'role' => 'cashier', 'email' => '', 'phone' => '', 'nid' => '', 'address' => ''];
$editRow = null;
$errors = [];
$editId = (int)get('edit');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = post('action');
    $id = (int)post('id');
    if ($action === 'save') {
        foreach ($form as $k => $_) $form[$k] = post($k);
        if ($form['name'] === '') $errors[] = 'Full name is required.';
        if (!valid_username($form['username'])) $errors[] = 'Username must be 3-50 letters, numbers, dot or underscore (no spaces).';
        if (!isset(ROLE_LABELS[$form['role']])) $errors[] = 'Choose a role.';
        if ($form['phone'] === '') $errors[] = 'Contact number is required.';
        elseif (!valid_phone($form['phone'])) $errors[] = 'Contact number must be 11 digits and start with 013-019 (e.g. 01712345678).';
        if ($form['email'] === '') $errors[] = 'Email is required.';
        elseif (!valid_email($form['email'])) $errors[] = 'Invalid email address.';
        if ($form['nid'] !== '' && !valid_nid($form['nid'])) $errors[] = 'Invalid NID. It must be exactly 10 digits.';
        if ($id === (int)$me['id'] && $form['role'] !== 'admin') $errors[] = 'You cannot remove your own admin role.';
        // Duplicate checks with clear messages
        $dup = db()->prepare('SELECT username, role, email, nid FROM users WHERE id <> ? AND (username = ? OR email = ? OR (nid IS NOT NULL AND nid = ?))');
        $dup->execute([$id, $form['username'], $form['email'], $form['nid'] ?: '__none__']);
        foreach ($dup->fetchAll() as $d) {
            if (strcasecmp($d['username'], $form['username']) === 0) {
                $errors[] = 'Username "' . $form['username'] . '" is already taken' . ($d['role'] === $form['role'] ? ' by another ' . ROLE_LABELS[$d['role']] : ' (used by a ' . ROLE_LABELS[$d['role']] . ')') . '. Choose a different username.';
            }
            if (strcasecmp($d['email'], $form['email']) === 0) $errors[] = 'This email is already used by another staff.';
            if ($form['nid'] !== '' && $d['nid'] === $form['nid']) $errors[] = 'This NID is already used by another staff.';
        }
        // Menu / feature access: role default, or a custom list
        $perms = null;
        if ($form['role'] !== 'admin' && post('perm_mode') === 'custom') {
            $chosen = array_values(array_intersect((array)($_POST['perms'] ?? []), array_keys(PERMISSIONS)));
            $perms = json_encode($chosen);
        }
        // Optional photo and NID image (only the admin can change them)
        $newPhoto = $newNid = null;
        if (!$errors) {
            try {
                $newPhoto = save_upload('photo', 'private', 'photo');
                $newNid = save_upload('nid_image', 'private', 'nid', ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp']);
            } catch (RuntimeException $ex) { $errors[] = $ex->getMessage(); delete_upload($newPhoto); }
        }
        if (!$errors) {
            $vals = [$form['name'], $form['username'], $form['email'], $form['phone'], $form['nid'] ?: null, $form['address'] ?: null, $form['role'], $perms];
            $old = null;
            if ($id) { $o = db()->prepare('SELECT photo, nid_image FROM users WHERE id = ?'); $o->execute([$id]); $old = $o->fetch(); }
            $photo = $newPhoto ?? (post('remove_photo') ? null : ($old['photo'] ?? null));
            $nidImg = $newNid ?? (post('remove_nid_image') ? null : ($old['nid_image'] ?? null));
            if ($old && $old['photo'] !== $photo) delete_upload($old['photo']);
            if ($old && $old['nid_image'] !== $nidImg) delete_upload($old['nid_image']);
            array_push($vals, $photo, $nidImg);
            if ($id === 0) {
                $vals[] = $me['id'];
                db()->prepare('INSERT INTO users (name, username, email, phone, nid, address, role, permissions, photo, nid_image, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')->execute($vals);
                log_activity('user_create', "Created {$form['role']} {$form['username']}");
                flash('success', "Staff added. Tell {$form['name']} to open the login page, enter username \"{$form['username']}\" and verify their email to set their own password.");
            } else {
                $vals[] = $id;
                db()->prepare('UPDATE users SET name=?, username=?, email=?, phone=?, nid=?, address=?, role=?, permissions=?, photo=?, nid_image=? WHERE id=?')->execute($vals);
                log_activity('user_update', "Updated staff #$id {$form['username']}");
                flash('success', 'Staff details updated.');
            }
            redirect('users.php');
        }
        $editId = $id;
    } elseif ($action === 'toggle' && $id !== (int)$me['id']) {
        db()->prepare('UPDATE users SET is_active = 1 - is_active WHERE id = ?')->execute([$id]);
        log_activity('user_toggle', "Enabled/disabled staff #$id");
        flash('success', 'Account status changed.');
        redirect('users.php');
    } elseif ($action === 'reset' && $id !== (int)$me['id']) {
        db()->prepare('UPDATE users SET password_hash = NULL, failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$id]);
        db()->prepare("UPDATE login_sessions SET logout_at = NOW(), logout_reason = 'manual' WHERE user_id = ? AND logout_at IS NULL")->execute([$id]);
        log_activity('user_password_reset', "Forced password reset for staff #$id");
        flash('success', 'Password cleared and the staff was logged out. On next login they must verify their email and set a new password.');
        redirect('users.php');
    } elseif ($action === 'unlock') {
        db()->prepare('UPDATE users SET failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$id]);
        flash('success', 'Account unlocked.');
        redirect('users.php');
    }
}

$users = db()->query('SELECT u.*, (SELECT MAX(login_at) FROM login_sessions s WHERE s.user_id = u.id) last_in,
    (SELECT logout_at FROM login_sessions s WHERE s.user_id = u.id ORDER BY id DESC LIMIT 1) last_out
  FROM users u ORDER BY u.is_active DESC, FIELD(u.role, \'admin\', \'pharmacist\', \'cashier\'), u.name')->fetchAll();
foreach ($users as $u) if ((int)$u['id'] === $editId) $editRow = $u;
if ($editRow && !$errors) foreach ($form as $k => $_) $form[$k] = (string)$editRow[$k];
// Access checkboxes: what to show ticked
$permMode = $_SERVER['REQUEST_METHOD'] === 'POST' ? (post('perm_mode') === 'custom' ? 'custom' : 'default') : (($editRow && $editRow['permissions'] !== null) ? 'custom' : 'default');
$checked = $_SERVER['REQUEST_METHOD'] === 'POST' ? (array)($_POST['perms'] ?? [])
    : ($editRow ? user_permissions($editRow) : (ROLE_DEFAULT_PERMISSIONS[$form['role']] ?? []));
$historyId = (int)get('history');
$history = [];
if ($historyId) {
    $h = db()->prepare('SELECT s.*, u.name FROM login_sessions s JOIN users u ON u.id = s.user_id WHERE s.user_id = ? ORDER BY s.id DESC LIMIT 100');
    $h->execute([$historyId]);
    $history = $h->fetchAll();
}
$pageTitle = 'Staff';
require __DIR__ . '/includes/header.php';
?>
<?php if ($historyId): ?>
<div class="card table-wrap">
  <h3>Login history: <?= e($history[0]['name'] ?? '') ?> <a class="btn sm sec" href="users.php" style="float:right">Close</a></h3>
  <table><tr><th>Login time</th><th>Logout time</th><th>Duration</th><th>IP</th><th>Device</th></tr>
  <?php foreach ($history as $s): $out = session_logout_label($s); $end = session_logout_time($s)[0] ?? time(); $mins = (int)round(($end - strtotime($s['login_at'])) / 60); ?>
    <tr><td><?= fmt_dt($s['login_at'] ?? null) ?></td><td class="nowrap"><?= e($out) ?></td><td><?= intdiv($mins, 60) ?>h <?= $mins % 60 ?>m</td><td><?= e($s['ip']) ?></td><td><small class="muted"><?= e(mb_substr((string)$s['user_agent'], 0, 60)) ?></small></td></tr>
  <?php endforeach; if (!$history): ?><tr><td colspan="5" class="muted">No logins yet.</td></tr><?php endif; ?></table>
</div>
<?php endif; ?>
<div class="card">
  <h3><?= $editId ? 'Edit staff: ' . e($form['name']) : 'Add new staff' ?></h3>
  <?php foreach ($errors as $er): ?><div class="alert alert-danger"><?= e($er) ?></div><?php endforeach; ?>
  <form method="post" id="staffForm" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= $editId ?>">
    <div class="row">
      <div><label>Full name <span class="req">*</span></label><input name="name" required value="<?= e($form['name']) ?>"></div>
      <div><label>Username <span class="req">*</span></label><input name="username" id="uname" required pattern="[a-zA-Z0-9_.]{3,50}" value="<?= e($form['username']) ?>"><small class="field-msg" id="unameMsg"></small></div>
      <div><label>Role <span class="req">*</span></label><select name="role" id="roleSel">
        <?php foreach (ROLE_LABELS as $k => $l): ?><option value="<?= $k ?>" <?= $form['role'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
      </select></div>
    </div>
    <div class="row">
      <div><label>Contact number <span class="req">*</span></label><input name="phone" required data-check="phone" inputmode="numeric" placeholder="01XXXXXXXXX" value="<?= e($form['phone']) ?>"></div>
      <div><label>Email <span class="req">*</span></label><input type="email" name="email" required data-check="email" placeholder="e.g. name@example.com" value="<?= e($form['email']) ?>"></div>
      <div><label>NID</label><input name="nid" data-check="nid" inputmode="numeric" placeholder="e.g. 1234567890" value="<?= e($form['nid']) ?>"></div>
      <div><label>Address</label><input name="address" placeholder="e.g. House 12, Road 5, Dhanmondi, Dhaka" value="<?= e($form['address']) ?>"></div>
    </div>
    <div class="row">
      <div><label>Photo (optional, JPG/PNG, max 3 MB)</label><input type="file" name="photo" accept="image/jpeg,image/png,image/webp">
        <?php if (!empty($editRow['photo'])): ?><div style="margin-top:6px"><img class="avatar lg" src="file.php?type=photo&id=<?= $editId ?>" alt=""> <label style="display:inline"><input type="checkbox" name="remove_photo" value="1"> Remove</label></div><?php endif; ?></div>
      <div><label>NID image (optional, JPG/PNG, max 3 MB)</label><input type="file" name="nid_image" accept="image/jpeg,image/png,image/webp">
        <?php if (!empty($editRow['nid_image'])): ?><div style="margin-top:6px"><a href="file.php?type=nid&id=<?= $editId ?>" target="_blank"><img class="thumb" src="file.php?type=nid&id=<?= $editId ?>" alt="NID"></a> <label style="display:inline"><input type="checkbox" name="remove_nid_image" value="1"> Remove</label></div><?php endif; ?></div>
    </div>
    <div id="permBox" class="access">
      <div class="access-head">
        <div><h3>🔐 Menu access</h3><small class="muted" id="accessCount"></small></div>
        <div class="seg" id="permControlsSeg">
          <input type="radio" name="perm_mode" id="pm_default" value="default" <?= $permMode === 'default' ? 'checked' : '' ?>><label for="pm_default">Role default</label>
          <input type="radio" name="perm_mode" id="pm_custom" value="custom" <?= $permMode === 'custom' ? 'checked' : '' ?>><label for="pm_custom">Custom</label>
        </div>
      </div>
      <div class="access-note" id="adminNote">👑 Admins always have full access to everything.</div>
      <div id="permControls">
        <div class="access-note" id="defaultNote">Using the standard access for this role. Choose <b>Custom</b> to switch features on or off for this person.</div>
        <div class="access-tools" id="customTools"><button type="button" class="btn sm sec" data-all="1">Turn all on</button> <button type="button" class="btn sm sec" data-all="0">Turn all off</button> <button type="button" class="btn sm sec" id="resetDefault">Reset to role default</button></div>
        <div class="access-grid">
          <?php foreach (PERMISSION_GROUPS as [$icon, $title, $keys]): ?>
          <div class="access-group">
            <div class="access-group-title"><?= $icon ?> <?= e($title) ?></div>
            <?php foreach ($keys as $k): [$l, $d] = PERMISSIONS[$k]; ?>
            <label class="access-row">
              <span><b><?= e($l) ?></b><small><?= e($d) ?></small></span>
              <input type="checkbox" class="switch" name="perms[]" value="<?= $k ?>" <?= in_array($k, $checked, true) ? 'checked' : '' ?>>
            </label>
            <?php endforeach; ?>
          </div>
          <?php endforeach; ?>
        </div>
        <p class="muted" style="margin-bottom:0">Dashboard is always on. Staff, Settings, Backup and Activity Log are admin-only and cannot be given to other roles.</p>
      </div>
    </div>
    <button class="btn"><?= $editId ? 'Update' : 'Add staff' ?></button>
    <?php if ($editId): ?><a class="btn sec" href="users.php">Cancel</a><?php endif; ?>
  </form>
  <p class="muted">The admin never sets or sees staff passwords. After you add a staff member, they open the login page, enter their username, get a code on their email and create their own password.</p>
</div>
<div class="card table-wrap">
  <table>
    <tr><th>Name</th><th>Username</th><th>Role</th><th>Contact</th><th>NID</th><th>Last login / logout</th><th>Status</th><th></th></tr>
    <?php foreach ($users as $u): $self = (int)$u['id'] === (int)$me['id']; $locked = $u['locked_until'] && strtotime($u['locked_until']) > time(); ?>
    <tr>
      <td style="white-space:nowrap"><?= $u['photo'] ? '<img class="avatar" src="file.php?type=photo&id=' . (int)$u['id'] . '" alt="">' : '<span class="avatar ph">' . e(mb_strtoupper(mb_substr($u['name'], 0, 1))) . '</span>' ?> <b><?= e($u['name']) ?></b></td><td><?= e($u['username']) ?></td>
      <td><span class="badge blue"><?= e(ROLE_LABELS[$u['role']]) ?></span><br><small class="muted"><?= $u['role'] === 'admin' ? 'Full access' : ($u['permissions'] === null ? 'Default access' : 'Custom access (' . count(user_permissions($u)) . ')') ?></small></td>
      <td><?= e($u['phone']) ?><br><small class="muted"><?= e($u['email']) ?></small></td>
      <td><?= e($u['nid'] ?: '—') ?><?= $u['nid_image'] ? ' <a href="file.php?type=nid&id=' . (int)$u['id'] . '" target="_blank" title="View NID image">🪪</a>' : '' ?></td>
      <td><small>In: <?= fmt_dt($u['last_in'] ?? null) ?><br>Out: <?= $u['last_in'] ? ($u['last_out'] ? fmt_dt($u['last_out']) : 'Active / not logged out') : '—' ?></small></td>
      <td><?= !$u['is_active'] ? '<span class="badge red">Disabled</span>' : ($u['password_hash'] === null ? '<span class="badge amb">Waiting for first login</span>' : ($locked ? '<span class="badge red">Locked</span>' : '<span class="badge grn">Active</span>')) ?></td>
      <td class="actions"><div class="row-actions">
        <a class="btn sm sec" href="?edit=<?= $u['id'] ?>">Edit</a>
        <a class="btn sm sec" href="?history=<?= $u['id'] ?>">Logins</a>
        <?php if (!$self): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= $u['id'] ?>">
          <button class="btn sm <?= $u['is_active'] ? 'red' : '' ?>" data-confirm="<?= $u['is_active'] ? 'Disable this account? They will be logged out.' : 'Enable this account?' ?>"><?= $u['is_active'] ? 'Disable' : 'Enable' ?></button></form>
        <?php if ($u['password_hash'] !== null): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= $u['id'] ?>">
          <button class="btn sm sec" data-confirm="Clear this staff's password? They must verify their email and set a new one.">Reset password</button></form>
        <?php endif; ?>
        <?php if ($locked): ?>
        <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="unlock"><input type="hidden" name="id" value="<?= $u['id'] ?>"><button class="btn sm sec">Unlock</button></form>
        <?php endif; endif; ?>
      </div></td>
    </tr>
    <?php endforeach; ?>
  </table>
</div>
<script>
(function () {
  const defaults = <?= json_encode(ROLE_DEFAULT_PERMISSIONS) ?>;
  const role = document.getElementById('roleSel'), box = document.getElementById('permControls'), access = document.getElementById('permBox');
  const boxes = [...document.querySelectorAll('input[name="perms[]"]')];
  const total = boxes.length;
  function mode() { return document.querySelector('input[name="perm_mode"]:checked').value; }
  function count() {
    const on = boxes.filter(b => b.checked).length;
    document.getElementById('accessCount').textContent = role.value === 'admin' ? 'Full access' : on + ' of ' + total + ' features on';
  }
  function setDefaults() { boxes.forEach(b => b.checked = (defaults[role.value] || []).includes(b.value)); }
  function sync() {
    const isAdmin = role.value === 'admin', isDefault = mode() === 'default';
    document.getElementById('adminNote').hidden = !isAdmin;
    box.hidden = isAdmin;
    document.getElementById('permControlsSeg').hidden = isAdmin;
    access.classList.toggle('locked', isDefault);
    document.getElementById('defaultNote').hidden = !isDefault;
    document.getElementById('customTools').hidden = isDefault;
    if (isDefault) setDefaults();
    count();
  }
  // In "Role default" the switches only show what the role gets; clicking one moves to Custom
  boxes.forEach(b => b.addEventListener('click', e => {
    if (mode() === 'default') { document.getElementById('pm_custom').checked = true; sync(); }
    count();
  }));
  document.querySelectorAll('[data-all]').forEach(btn => btn.addEventListener('click', () => { boxes.forEach(b => b.checked = btn.dataset.all === '1'); count(); }));
  document.getElementById('resetDefault').addEventListener('click', () => { setDefaults(); count(); });
  role.addEventListener('change', sync);
  document.querySelectorAll('input[name="perm_mode"]').forEach(r => r.addEventListener('change', sync));
  sync();
})();
(function () {
  const input = document.getElementById('uname'), msg = document.getElementById('unameMsg'); let t;
  input.addEventListener('input', function () { clearTimeout(t); t = setTimeout(async function () {
    const v = input.value.trim(); if (v.length < 3) { msg.textContent = ''; input.setCustomValidity(''); return; }
    const r = await (await fetch('api/check_username.php?u=' + encodeURIComponent(v) + '&except=<?= $editId ?>')).json();
    msg.style.color = r.taken ? '#dc2626' : '#16a34a';
    msg.textContent = r.taken ? 'Already taken by ' + r.name + ' (' + r.role + ')' : '✔ Available';
    input.setCustomValidity(r.taken ? 'Username already taken' : '');
  }, 250); });
})();
</script>
<?php require __DIR__ . '/includes/footer.php';
