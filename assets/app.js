// In-app message box, centred on screen (replaces the browser's alert/confirm popups)
window.appDialog = function (message, opts) {
  opts = opts || {};
  return new Promise(function (resolve) {
    const bg = document.createElement('div');
    bg.className = 'modal-bg';
    const icon = opts.type === 'confirm' ? '❓' : (opts.type === 'error' ? '⚠️' : 'ℹ️');
    bg.innerHTML = '<div class="modal" role="dialog" aria-modal="true"><h4>' + icon + ' <span></span></h4><p></p><div class="actions"></div></div>';
    bg.querySelector('h4 span').textContent = opts.title || (opts.type === 'confirm' ? 'Please confirm' : (opts.type === 'error' ? 'Attention' : 'Message'));
    bg.querySelector('p').textContent = message;
    const actions = bg.querySelector('.actions');
    function close(v) { document.removeEventListener('keydown', onKey, true); bg.remove(); resolve(v); }
    if (opts.type === 'confirm') {
      const no = document.createElement('button'); no.className = 'btn sec'; no.type = 'button'; no.textContent = opts.cancelText || 'Cancel';
      no.onclick = function () { close(false); }; actions.appendChild(no);
    }
    const ok = document.createElement('button'); ok.className = 'btn' + (opts.danger ? ' red' : ''); ok.type = 'button'; ok.textContent = opts.okText || 'OK';
    ok.onclick = function () { close(true); }; actions.appendChild(ok);
    bg.addEventListener('click', function (e) { if (e.target === bg) close(false); });
    function onKey(e) { if (e.key === 'Escape') { e.stopPropagation(); close(false); } if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); close(true); } }
    document.addEventListener('keydown', onKey, true);
    document.body.appendChild(bg);
    ok.focus();
  });
};
window.appAlert = function (msg, title) { return appDialog(msg, { type: 'error', title: title }); };
window.appConfirm = function (msg, opts) { return appDialog(msg, Object.assign({ type: 'confirm', okText: 'Yes, continue' }, opts || {})); };

// Confirm before dangerous actions: <button data-confirm="Are you sure?">
document.addEventListener('click', function (e) {
  const el = e.target.closest('[data-confirm]');
  if (!el) return;
  if (el.dataset.confirmed) { delete el.dataset.confirmed; return; }
  e.preventDefault();
  appConfirm(el.getAttribute('data-confirm'), { danger: el.classList.contains('red') }).then(function (yes) {
    if (!yes) return;
    if (el.tagName === 'A') { location.href = el.href; return; }
    if (el.form && el.form.requestSubmit) { el.form.requestSubmit(el); return; }
    el.dataset.confirmed = '1'; el.click();
  });
}, true);

// Eye button: password is visible only while the button is held down
document.querySelectorAll('.pw-wrap .eye').forEach(function (btn) {
  const input = btn.parentElement.querySelector('input');
  const show = function (e) { e.preventDefault(); input.type = 'text'; btn.classList.add('on'); };
  const hide = function () { input.type = 'password'; btn.classList.remove('on'); };
  btn.addEventListener('mousedown', show);
  btn.addEventListener('touchstart', show, { passive: false });
  ['mouseup', 'mouseleave', 'touchend', 'touchcancel', 'blur'].forEach(function (ev) { btn.addEventListener(ev, hide); });
  btn.addEventListener('contextmenu', function (e) { e.preventDefault(); });
  btn.addEventListener('click', function (e) { e.preventDefault(); });
});

// Live password strength check (same rules as password_problems() in PHP)
document.querySelectorAll('input[data-strength]').forEach(function (input) {
  const rules = [
    ['At least 8 characters', function (p) { return p.length >= 8; }],
    ['Uppercase letter (A-Z)', function (p) { return /[A-Z]/.test(p); }],
    ['Lowercase letter (a-z)', function (p) { return /[a-z]/.test(p); }],
    ['Number (0-9)', function (p) { return /[0-9]/.test(p); }],
    ['Symbol (@ # $ ! ...)', function (p) { return /[^A-Za-z0-9]/.test(p); }]
  ];
  const box = document.createElement('div');
  box.className = 'pw-meter';
  box.innerHTML = '<div class="bar"><i></i></div><b class="lbl"></b><ul>' + rules.map(function (r) { return '<li>' + r[0] + '</li>'; }).join('') + '</ul>';
  input.closest('.pw-wrap').after(box);
  const form = input.form;
  const confirmInput = form ? form.querySelector('input[data-match="' + input.name + '"]') : null;
  let matchMsg = null;
  if (confirmInput) {
    matchMsg = document.createElement('small');
    matchMsg.className = 'pw-match';
    confirmInput.closest('.pw-wrap').after(matchMsg);
  }
  function update() {
    const p = input.value;
    let ok = 0;
    box.querySelectorAll('li').forEach(function (li, i) { const pass = rules[i][1](p); li.className = pass ? 'ok' : ''; if (pass) ok++; });
    if (p.length >= 12 && ok === 5) ok = 6;
    const levels = ['', 'Very weak', 'Weak', 'Fair', 'Good', 'Strong', 'Very strong'];
    const colors = ['#e2e8f0', '#dc2626', '#ea580c', '#d97706', '#65a30d', '#16a34a', '#15803d'];
    box.querySelector('i').style.width = (p ? ok / 6 * 100 : 0) + '%';
    box.querySelector('i').style.background = colors[p ? ok : 0];
    box.querySelector('.lbl').textContent = p ? levels[ok] : '';
    box.querySelector('.lbl').style.color = colors[p ? ok : 0];
    input.setCustomValidity(p && ok < 5 ? 'Password is too weak. Meet all the rules below.' : '');
    if (confirmInput) {
      const c = confirmInput.value;
      matchMsg.textContent = c ? (c === p ? '✔ Passwords match' : '✖ Passwords do not match') : '';
      matchMsg.style.color = c === p ? '#16a34a' : '#dc2626';
      confirmInput.setCustomValidity(c && c !== p ? 'Passwords do not match.' : '');
    }
  }
  input.addEventListener('input', update);
  if (confirmInput) confirmInput.addEventListener('input', update);
});

// Live field checks: phone (11 digits), NID (10 digits), email
document.querySelectorAll('input[data-check]').forEach(function (input) {
  const type = input.dataset.check;
  const msg = document.createElement('small');
  msg.className = 'field-msg';
  input.after(msg);
  const tests = {
    phone: [/^01[3-9][0-9]{8}$/, 'Phone must be 11 digits and start with 013-019 (e.g. 01712345678).'],
    nid: [/^[0-9]{10}$/, 'Invalid NID. It must be exactly 10 digits.'],
    email: [/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/, 'Invalid email address.']
  };
  if (type === 'phone' || type === 'nid') input.addEventListener('input', function () { input.value = input.value.replace(/\D/g, '').slice(0, type === 'phone' ? 11 : 10); });
  function check() {
    const v = input.value.trim();
    const bad = v !== '' && !tests[type][0].test(v);
    msg.textContent = bad ? tests[type][1] : '';
    input.setCustomValidity(bad ? tests[type][1] : '');
    input.classList.toggle('invalid', bad);
  }
  input.addEventListener('input', check);
  input.addEventListener('blur', check);
  check();
});

// Auto logout in the browser too, so an idle screen does not keep showing data
(function () {
  const m = document.querySelector('meta[name="idle-timeout"]');
  if (!m) return;
  const ms = parseInt(m.content, 10) * 1000;
  let t;
  function reset() { clearTimeout(t); t = setTimeout(function () { location.href = 'login.php?timeout=1'; }, ms + 2000); }
  ['click', 'keydown', 'mousemove', 'touchstart', 'scroll'].forEach(function (ev) { document.addEventListener(ev, reset, { passive: true }); });
  reset();
})();
