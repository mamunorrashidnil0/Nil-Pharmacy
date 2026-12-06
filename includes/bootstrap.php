<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/backup.php';
require_once __DIR__ . '/sms.php';
require_once __DIR__ . '/lang.php';

if (APP_DEBUG) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_name('NILPHARMA');
    session_start();
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        try {
            $pdo = new PDO(
                'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
                DB_USER,
                DB_PASS,
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
            // Keep MySQL dates (NOW, CURDATE) in the same timezone as PHP
            $pdo->exec("SET time_zone = '" . date('P') . "'");
        } catch (PDOException $e) {
            http_response_code(500);
            exit('<h2>Cannot connect to the database.</h2><p>Make sure MySQL is running in XAMPP and that <code>database/schema.sql</code> has been imported.</p>'
                . (APP_DEBUG ? '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>' : ''));
        }
    }
    return $pdo;
}

/* ---------- small helpers ---------- */

function e($v): string
{
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function setting(string $key, string $default = '', bool $reload = false): string
{
    static $cache = null;
    if ($cache === null || $reload) {
        $cache = db()->query('SELECT `key`, `value` FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
    return (string)($cache[$key] ?? $default);
}

function money($amount): string
{
    return setting('currency', 'Tk') . ' ' . number_format((float)$amount, 2);
}

function flash(string $type, string $msg): void
{
    $_SESSION['flash'][] = ['type' => $type, 'msg' => $msg];
}

function take_flashes(): array
{
    $f = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $f;
}

function post(string $key, $default = '')
{
    $v = $_POST[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

function get(string $key, $default = '')
{
    $v = $_GET[$key] ?? $default;
    return is_string($v) ? trim($v) : $v;
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): void
{
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $t = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!is_string($t) || !hash_equals(csrf_token(), $t)) {
            http_response_code(419);
            exit('Your session expired or the request was invalid. Please reload the page and try again.');
        }
    }
}

/* ---------- auth ---------- */

const ROLE_LABELS = ['admin' => 'Admin', 'pharmacist' => 'Pharmacist', 'cashier' => 'Cashier'];

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (!empty($_SESSION['user_id'])) {
            $st = db()->prepare('SELECT id, name, username, role, is_active, permissions, photo, lang, password_hash IS NOT NULL AS has_password FROM users WHERE id = ?');
            $st->execute([$_SESSION['user_id']]);
            $u = $st->fetch();
            // Disabled by admin, or password reset by admin: log out right away
            if ($u && $u['is_active'] && $u['has_password']) {
                $user = $u;
            } else {
                $_SESSION = [];
            }
        }
    }
    return $user;
}

/* ---------- permissions (menu / feature access) ---------- */

// Every feature an admin can give or take away per staff member.
const PERMISSIONS = [
    'pos'            => ['New Sale', 'Sell medicines and print invoices'],
    'sales'          => ['Sales History', 'See sales invoices'],
    'sales_all'      => ['All staff sales', 'See every staff member\'s sales (otherwise only their own)'],
    'returns'        => ['Return History', 'See returns'],
    'sale_return'    => ['Process returns', 'Take back sold items and refund'],
    'medicines'      => ['Medicines', 'See the medicine list'],
    'medicines_edit' => ['Add / edit medicines', 'Add medicines, change prices, deactivate'],
    'stock'          => ['Stock & Expiry', 'Stock, expiry, write-off / adjust stock'],
    'purchases'      => ['Purchases', 'Receive stock from suppliers'],
    'suppliers'      => ['Suppliers', 'See and edit suppliers'],
    'supplier_pay'   => ['Pay suppliers', 'Record payments to suppliers (without it: sees Pending / Paid only)'],
    'customers'      => ['Customers', 'See customers and their history'],
    'customers_edit' => ['Add / edit customers', 'Add new customers and edit them'],
    'med_requests'   => ['Handle medicine requests', 'Mark requested medicines as ordered, received or rejected'],
    'view_cost'      => ['Buying price & profit', 'See buying prices and profit'],
    'reports'        => ['Reports', 'Sales, profit and stock reports'],
];
// How the access switches are grouped on the Staff page
const PERMISSION_GROUPS = [
    ['🧾', 'Sales', ['pos', 'sales', 'sales_all', 'returns', 'sale_return']],
    ['💊', 'Medicines & stock', ['medicines', 'medicines_edit', 'med_requests', 'stock']],
    ['🚚', 'Purchasing', ['purchases', 'suppliers', 'supplier_pay']],
    ['👥', 'Customers', ['customers', 'customers_edit']],
    ['📊', 'Money & reports', ['view_cost', 'reports']],
];
// Pages only the admin role can ever open (cannot be given to others, so nobody can raise their own access).
const ADMIN_ONLY = ['users', 'settings', 'activity', 'backup'];

const ROLE_DEFAULT_PERMISSIONS = [
    'pharmacist' => ['pos', 'sales', 'sales_all', 'returns', 'sale_return', 'medicines', 'medicines_edit', 'med_requests', 'stock', 'purchases', 'suppliers', 'customers', 'customers_edit', 'view_cost'],
    'cashier'    => ['pos', 'sales', 'returns', 'medicines', 'customers'],
];

/** The permission list a user really has: role default, or the admin's custom list. */
function user_permissions(array $u): array
{
    if ($u['role'] === 'admin') return array_merge(array_keys(PERMISSIONS), ADMIN_ONLY);
    if (!empty($u['permissions'])) {
        $custom = json_decode($u['permissions'], true);
        if (is_array($custom)) return array_values(array_intersect($custom, array_keys(PERMISSIONS)));
    }
    return ROLE_DEFAULT_PERMISSIONS[$u['role']] ?? [];
}

/** True if the logged-in user has ANY of the given permissions. */
function can(string ...$perms): bool
{
    $u = current_user();
    if (!$u) return false;
    return (bool)array_intersect($perms, user_permissions($u));
}

function deny_access(): never
{
    http_response_code(403);
    require __DIR__ . '/header.php';
    echo '<div class="card"><h2>Access denied</h2><p>You do not have permission to open this page. Ask the admin if you need it.</p><a class="btn" href="dashboard.php">Go to dashboard</a></div>';
    require __DIR__ . '/footer.php';
    exit;
}

/** Requires login, and (if given) ANY of the listed permissions. */
function require_login(array $perms = []): array
{
    $u = current_user();
    if (!$u) {
        flash('warning', 'Please log in first.');
        redirect('login.php');
    }
    // Auto logout after N minutes without activity (Settings > session timeout, default 30)
    $timeout = max(1, (int)setting('session_timeout_minutes', '30')) * 60;
    if (isset($_SESSION['last_seen']) && time() - $_SESSION['last_seen'] > $timeout) {
        end_login_session('timeout', $_SESSION['last_seen']);
        $_SESSION = [];
        session_regenerate_id(true);
        flash('warning', 'You were logged out after ' . ($timeout / 60) . ' minutes of inactivity. Please log in again.');
        redirect('login.php');
    }
    $_SESSION['last_seen'] = time();
    if (!empty($_SESSION['login_session_id'])) {
        db()->prepare('UPDATE login_sessions SET last_activity_at = NOW() WHERE id = ?')->execute([$_SESSION['login_session_id']]);
    }
    if ($perms && !can(...$perms)) deny_access();
    // Automatic backup runs after the page has been sent (see includes/backup.php)
    register_shutdown_function(function () {
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        maybe_auto_backup();
        maybe_send_reminders();
    });
    verify_csrf();
    return $u;
}

function has_role(string ...$roles): bool
{
    $u = current_user();
    return $u && in_array($u['role'], $roles, true);
}

function log_activity(string $action, string $details = ''): void
{
    $st = db()->prepare('INSERT INTO activity_log (user_id, action, details, ip) VALUES (?, ?, ?, ?)');
    $st->execute([$_SESSION['user_id'] ?? null, $action, mb_substr($details, 0, 500), $_SERVER['REMOTE_ADDR'] ?? null]);
}

/* ---------- stock helpers ---------- */

// Sellable stock = non-expired batches only
function stock_sql(): string
{
    return '(SELECT COALESCE(SUM(b.quantity),0) FROM medicine_batches b WHERE b.medicine_id = m.id AND b.expiry_date >= CURDATE())';
}

function paginate(int $total, int $perPage = 25): array
{
    $page  = max(1, (int)get('page', 1));
    $pages = max(1, (int)ceil($total / $perPage));
    $page  = min($page, $pages);
    return [$page, $pages, ($page - 1) * $perPage, $perPage];
}

function pagination_links(int $page, int $pages): string
{
    if ($pages <= 1) return '';
    $q = $_GET;
    $html = '<div class="pagination">';
    for ($i = 1; $i <= $pages; $i++) {
        if ($pages > 12 && abs($i - $page) > 3 && $i !== 1 && $i !== $pages) {
            if ($i === 2 || $i === $pages - 1) $html .= '<span>…</span>';
            continue;
        }
        $q['page'] = $i;
        $html .= '<a class="' . ($i === $page ? 'active' : '') . '" href="?' . e(http_build_query($q)) . '">' . $i . '</a>';
    }
    return $html . '</div>';
}

/* ---------- login sessions (login / logout time) ---------- */

function start_login_session(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['last_seen'] = time();
    db()->prepare('INSERT INTO login_sessions (user_id, login_at, last_activity_at, ip, user_agent) VALUES (?, NOW(), NOW(), ?, ?)')
        ->execute([$userId, $_SERVER['REMOTE_ADDR'] ?? null, mb_substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255)]);
    $_SESSION['login_session_id'] = (int)db()->lastInsertId();
    db()->prepare('UPDATE users SET last_login_at = NOW(), failed_logins = 0, locked_until = NULL WHERE id = ?')->execute([$userId]);
    log_activity('login', 'Logged in');
}

function end_login_session(string $reason, ?int $at = null): void
{
    if (empty($_SESSION['login_session_id'])) return;
    db()->prepare('UPDATE login_sessions SET logout_at = ?, logout_reason = ? WHERE id = ? AND logout_at IS NULL')
        ->execute([date('Y-m-d H:i:s', $at ?? time()), $reason, $_SESSION['login_session_id']]);
    $uid = $_SESSION['user_id'] ?? null;
    db()->prepare('INSERT INTO activity_log (user_id, action, details, ip) VALUES (?, ?, ?, ?)')
        ->execute([$uid, 'logout', $reason === 'timeout' ? 'Auto logout (inactive)' : 'Logged out', $_SERVER['REMOTE_ADDR'] ?? null]);
}

/** Logout time to show: real logout, or the moment an abandoned session timed out. */
/** [logout timestamp or null if still active, was it automatic] */
function session_logout_time(array $s): array
{
    if ($s['logout_at']) return [strtotime($s['logout_at']), $s['logout_reason'] === 'timeout'];
    $timeout = max(1, (int)setting('session_timeout_minutes', '30')) * 60;
    $last = strtotime($s['last_activity_at'] ?? $s['login_at']);
    return time() - $last > $timeout ? [$last + $timeout, true] : [null, false];
}

function session_logout_label(array $s): string
{
    [$t, $auto] = session_logout_time($s);
    return $t ? date('d M Y, h:i A', $t) . ($auto ? ' (auto)' : '') : 'Active now';
}

/* ---------- validation ---------- */

// Bangladeshi mobile: 11 digits, starts with 013-019
function valid_phone(string $p): bool { return (bool)preg_match('/^01[3-9][0-9]{8}$/', $p); }
function valid_nid(string $n): bool { return (bool)preg_match('/^[0-9]{10}$/', $n); }
function valid_email(string $e): bool { return filter_var($e, FILTER_VALIDATE_EMAIL) !== false; }
function valid_username(string $u): bool { return (bool)preg_match('/^[a-zA-Z0-9_.]{3,50}$/', $u); }

/** Returns the list of rules the password fails (empty = strong enough). Same rules as assets/app.js. */
function password_problems(string $p): array
{
    $out = [];
    if (strlen($p) < 8) $out[] = 'at least 8 characters';
    if (!preg_match('/[A-Z]/', $p)) $out[] = 'an uppercase letter';
    if (!preg_match('/[a-z]/', $p)) $out[] = 'a lowercase letter';
    if (!preg_match('/[0-9]/', $p)) $out[] = 'a number';
    if (!preg_match('/[^A-Za-z0-9]/', $p)) $out[] = 'a symbol (e.g. @ # $ !)';
    return $out;
}

function password_error(string $p, string $p2, array $avoid = []): ?string
{
    if ($probs = password_problems($p)) return 'Password is too weak. It needs ' . implode(', ', $probs) . '.';
    foreach ($avoid as $a) {
        if ($a !== '' && strlen($a) >= 3 && stripos($p, $a) !== false) return 'Password must not contain your username or name.';
    }
    if ($p !== $p2) return 'The two passwords do not match.';
    return null;
}

/** Password input with press-and-hold eye button and (optionally) live strength meter. */
function password_input(string $name, string $label, bool $meter = false, string $extra = ''): string
{
    return '<label>' . e($label) . '</label><div class="pw-wrap"><input type="password" name="' . e($name) . '" ' . $extra
        . ($meter ? ' data-strength' : '') . ' autocomplete="new-password"><button type="button" class="eye" tabindex="-1" title="Press and hold to show password">👁</button></div>';
}

/* ---------- email (SMTP) + OTP ---------- */

function smtp_configured(): bool
{
    return setting('smtp_host') !== '' && setting('smtp_user') !== '' && setting('smtp_pass') !== '';
}

/** Minimal SMTP client (STARTTLS on 587 or SSL on 465). Works with Gmail app passwords. */
function send_mail(string $to, string $subject, string $text): void
{
    if (!smtp_configured()) throw new RuntimeException('Email (SMTP) is not configured. Ask the admin to fill it in under Settings.');
    $host = setting('smtp_host'); $port = (int)setting('smtp_port', '587'); $secure = setting('smtp_secure', 'tls');
    $user = setting('smtp_user'); $from = $user; $fromName = setting('smtp_from_name', setting('pharmacy_name', 'Nil Pharmacy'));
    $remote = ($secure === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
    $fp = @stream_socket_client($remote, $errno, $errstr, 15);
    if (!$fp) throw new RuntimeException("Could not connect to mail server ($errstr).");
    stream_set_timeout($fp, 15);
    $read = function () use ($fp) { $data = ''; while (($line = fgets($fp, 515)) !== false) { $data .= $line; if (isset($line[3]) && $line[3] === ' ') break; } return $data; };
    $cmd = function (string $c, array $ok) use ($fp, $read) { fwrite($fp, $c . "\r\n"); $r = $read();
        if (!in_array((int)substr($r, 0, 3), $ok, true)) throw new RuntimeException('Mail server error: ' . trim($r)); return $r; };
    $read();
    $cmd('EHLO localhost', [250]);
    if ($secure === 'tls') {
        $cmd('STARTTLS', [220]);
        if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT | STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT)) throw new RuntimeException('TLS failed.');
        $cmd('EHLO localhost', [250]);
    }
    $cmd('AUTH LOGIN', [334]);
    $cmd(base64_encode($user), [334]);
    $cmd(base64_encode(setting('smtp_pass')), [235]);
    $cmd('MAIL FROM:<' . $from . '>', [250]);
    $cmd('RCPT TO:<' . $to . '>', [250, 251]);
    $cmd('DATA', [354]);
    $headers = 'From: =?UTF-8?B?' . base64_encode($fromName) . "?= <$from>\r\nTo: <$to>\r\nSubject: =?UTF-8?B?" . base64_encode($subject)
        . "?=\r\nDate: " . date('r') . "\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
    $body = preg_replace('/^\./m', '..', str_replace("\n", "\r\n", str_replace("\r\n", "\n", $text)));
    $cmd($headers . "\r\n" . $body . "\r\n.", [250]);
    $cmd('QUIT', [221]);
    fclose($fp);
}

/** Creates a 6-digit OTP (valid 10 minutes), emails it, and returns a note for the screen. */
function send_otp(array $user, string $purpose): string
{
    $recent = db()->prepare('SELECT COUNT(*) FROM password_otps WHERE user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
    $recent->execute([$user['id']]);
    if ((int)$recent->fetchColumn() >= 5) throw new RuntimeException('Too many codes requested. Please wait 15 minutes.');
    $code = (string)random_int(100000, 999999);
    db()->prepare('UPDATE password_otps SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$user['id']]);
    db()->prepare('INSERT INTO password_otps (user_id, purpose, code_hash, expires_at) VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL 10 MINUTE))')
        ->execute([$user['id'], $purpose, password_hash($code, PASSWORD_DEFAULT)]);
    $what = $purpose === 'setup' ? 'set up your password' : 'reset your password';
    $msg = "Hello {$user['name']},\n\nYour " . setting('pharmacy_name', 'Nil Pharmacy') . " verification code to $what is:\n\n    $code\n\n"
         . "It expires in 10 minutes. If you did not ask for this, ignore this email and tell your admin.\n";
    if (!smtp_configured() && APP_DEBUG) {
        // Local testing only: no mail server yet, so show the code on screen.
        return "DEVELOPMENT MODE: email is not configured, so the code is shown here: $code. Set up email in Settings before going live.";
    }
    try {
        send_mail($user['email'], 'Your verification code: ' . $code, $msg);
    } catch (RuntimeException $ex) {
        if (!APP_DEBUG) throw $ex;
        return "DEVELOPMENT MODE: sending email failed ({$ex->getMessage()}), so the code is shown here: $code.";
    }
    return 'We sent a 6-digit code to ' . mask_email($user['email']) . '. It expires in 10 minutes.';
}

function verify_otp(int $userId, string $purpose, string $code): bool
{
    $st = db()->prepare('SELECT * FROM password_otps WHERE user_id = ? AND purpose = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1');
    $st->execute([$userId, $purpose]);
    $otp = $st->fetch();
    if (!$otp || $otp['attempts'] >= 5) return false;
    if (!password_verify($code, $otp['code_hash'])) {
        db()->prepare('UPDATE password_otps SET attempts = attempts + 1 WHERE id = ?')->execute([$otp['id']]);
        return false;
    }
    db()->prepare('UPDATE password_otps SET used_at = NOW() WHERE id = ?')->execute([$otp['id']]);
    return true;
}

function mask_email(string $e): string
{
    [$a, $d] = array_pad(explode('@', $e, 2), 2, '');
    return mb_substr($a, 0, 2) . str_repeat('*', max(1, mb_strlen($a) - 2)) . '@' . $d;
}

/* ---------- supplier payments ---------- */

const PAY_METHODS_SUPPLIER = ['cash' => 'Cash', 'bank' => 'Bank transfer', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'cheque' => 'Cheque'];

function supplier_pay_label(string $m): string
{
    return $m === 'return' ? 'Expiry return (credit)' : (PAY_METHODS_SUPPLIER[$m] ?? $m);
}

/**
 * Pays a supplier. With $purchaseId the money goes to that purchase; otherwise it clears the
 * oldest unpaid purchases first. Returns the amount actually applied. Call inside a transaction.
 */
function pay_supplier(int $supplierId, float $amount, string $method, ?string $ref, int $userId, ?int $purchaseId = null): float
{
    $pdo = db();
    if (!isset(PAY_METHODS_SUPPLIER[$method]) && $method !== 'return') $method = 'cash';  // 'return' = credit from an expiry return
    $sql = 'SELECT id, total_amount - paid_amount AS due FROM purchases WHERE supplier_id = ? AND total_amount > paid_amount';
    $params = [$supplierId];
    if ($purchaseId) { $sql .= ' AND id = ?'; $params[] = $purchaseId; }
    $st = $pdo->prepare($sql . ' ORDER BY purchase_date, id FOR UPDATE');
    $st->execute($params);
    $left = round($amount, 2);
    foreach ($st->fetchAll() as $p) {
        if ($left <= 0) break;
        $pay = min($left, (float)$p['due']);
        $pdo->prepare('UPDATE purchases SET paid_amount = paid_amount + ? WHERE id = ?')->execute([$pay, $p['id']]);
        $pdo->prepare('INSERT INTO supplier_payments (supplier_id, purchase_id, amount, method, reference, user_id) VALUES (?,?,?,?,?,?)')
            ->execute([$supplierId, $p['id'], $pay, $method, $ref ?: null, $userId]);
        $left = round($left - $pay, 2);
    }
    return round($amount - $left, 2);
}

/* ---------- uploads (staff photo, NID image, favicon) ---------- */

const UPLOAD_MAX_BYTES = 3 * 1024 * 1024;

/**
 * Saves an uploaded image after checking its real type. Returns the path relative to the app folder,
 * or null when no file was chosen. Throws RuntimeException with a readable message on a bad file.
 */
function save_upload(string $field, string $folder, string $prefix, array $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp']): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) return null;
    if ($f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('Upload failed. Try a smaller file (max 3 MB).');
    if ($f['size'] > UPLOAD_MAX_BYTES) throw new RuntimeException('File is too large. Max 3 MB.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset($types[$mime])) throw new RuntimeException('Only ' . strtoupper(implode(', ', array_unique($types))) . ' images are allowed.');
    if (!in_array($mime, ['image/x-icon', 'image/vnd.microsoft.icon'], true) && @getimagesize($f['tmp_name']) === false) throw new RuntimeException('That file is not a valid image.');
    $dir = __DIR__ . '/../uploads/' . $folder;
    if (!is_dir($dir) && !mkdir($dir, 0775, true)) throw new RuntimeException('Cannot create the uploads folder.');
    $name = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $types[$mime];
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) throw new RuntimeException('Could not save the uploaded file.');
    return "uploads/$folder/$name";
}

function delete_upload(?string $rel): void
{
    if (!$rel || !preg_match('#^uploads/(private|public)/[A-Za-z0-9_.-]+$#', $rel)) return;
    $path = __DIR__ . '/../' . $rel;
    if (is_file($path)) @unlink($path);
}

/** Supplier payment status badge for a purchase: Paid / Partially paid / Pending. */
function pay_status_badge($total, $paid): string
{
    if ((float)$paid + 0.004 >= (float)$total) return '<span class="badge grn">Paid</span>';
    if ((float)$paid > 0) return '<span class="badge amb">Partially paid</span>';
    return '<span class="badge red">Pending</span>';
}

/* ---------- date display ---------- */

/** "06 Dec 2028" (never wraps). Empty → dash. */
function fmt_date($d): string
{
    if (!$d || !strtotime((string)$d)) return '<span class="muted">—</span>';
    return '<span class="nowrap">' . date('d M Y', strtotime((string)$d)) . '</span>';
}

/** "06 Dec 2026, 09:35 PM" (never wraps). Empty → dash. */
function fmt_dt($d): string
{
    if (!$d || !strtotime((string)$d)) return '<span class="muted">—</span>';
    return '<span class="nowrap">' . date('d M Y, h:i A', strtotime((string)$d)) . '</span>';
}

/** URL of the pharmacy icon uploaded at setup / in Settings ('' if none). Used for the browser tab, sidebar and login page. */
function favicon_url(): string
{
    $f = setting('favicon');
    return $f !== '' ? $f . '?v=' . substr(md5(setting('favicon_ver', '1')), 0, 6) : '';
}

/* ---------- sale payment methods ---------- */
const SALE_PAY_METHODS = ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'banglaqr' => 'Bangla QR', 'card' => 'Card'];
/** Methods where the transaction ID must be entered (for tracing the payment later). bKash / Nagad: optional. */
const TRX_REQUIRED = ['banglaqr', 'card'];

function pay_method_label(?string $m): string
{
    return SALE_PAY_METHODS[$m ?? ''] ?? strtoupper((string)$m);
}

/** "Card · Trx 12345" style text for a sale. */
function sale_payment_text(array $s): string
{
    return pay_method_label($s['payment_method']) . (!empty($s['transaction_id']) ? ' · Trx ' . $s['transaction_id'] : '');
}
