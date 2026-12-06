<?php
/**
 * SMS through any Bangladeshi SMS gateway (e.g. sms.net.bd, BulkSMSBD, Alpha SMS, MiM SMS).
 * The gateway is set in SMS settings as a URL template with {to} and {message}, sent by GET or POST.
 */

function sms_enabled(): bool
{
    return setting('sms_enabled') === '1' && trim(setting('sms_api_url')) !== '';
}

/** 01XXXXXXXXX → 8801XXXXXXXXX (most gateways accept this form). */
function sms_number(string $phone): string
{
    $p = preg_replace('/\D/', '', $phone);
    return str_starts_with($p, '880') ? $p : '88' . $p;
}

/** Fills {placeholders} in an SMS template. */
function sms_fill(string $tpl, array $vars): string
{
    $vars += ['pharmacy' => setting('pharmacy_name', 'Nil Pharmacy')];
    return trim(strtr($tpl, array_combine(array_map(fn($k) => '{' . $k . '}', array_keys($vars)), array_values($vars))));
}

/** Sends one SMS and writes it to the SMS log. Returns true when the gateway answered with HTTP 2xx. */
function send_sms(string $phone, string $message, string $kind = 'sale', ?int $saleId = null): bool
{
    $message = mb_substr($message, 0, 480);
    $ok = false; $resp = '';
    try {
        if (!sms_enabled()) throw new RuntimeException('SMS is turned off or the gateway is not set.');
        if (!function_exists('curl_init')) throw new RuntimeException('The PHP curl extension is off (php.ini: extension=curl).');
        $to = sms_number($phone);
        $url = setting('sms_api_url');
        $method = setting('sms_method', 'GET') === 'POST' ? 'POST' : 'GET';
        $ch = curl_init();
        if ($method === 'GET') {
            curl_setopt($ch, CURLOPT_URL, strtr($url, ['{to}' => rawurlencode($to), '{message}' => rawurlencode($message)]));
        } else {
            curl_setopt($ch, CURLOPT_URL, strtr($url, ['{to}' => rawurlencode($to), '{message}' => rawurlencode($message)]));
            curl_setopt($ch, CURLOPT_POST, true);
            $body = setting('sms_post_body');
            curl_setopt($ch, CURLOPT_POSTFIELDS, strtr($body, ['{to}' => rawurlencode($to), '{message}' => rawurlencode($message)]));
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/x-www-form-urlencoded']);
        }
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10]);
        $res = curl_exec($ch);
        if ($res === false) { $resp = 'Network error: ' . curl_error($ch); }
        else {
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            $resp = "HTTP $code: " . mb_substr(trim((string)$res), 0, 200);
            $ok = $code >= 200 && $code < 300;
        }
        curl_close($ch);
    } catch (Throwable $e) {
        $resp = $e->getMessage();
    }
    try {
        db()->prepare('INSERT INTO sms_log (phone, message, kind, sale_id, status, response) VALUES (?,?,?,?,?,?)')
            ->execute([$phone, $message, $kind, $saleId, $ok ? 'sent' : 'failed', mb_substr($resp, 0, 255)]);
    } catch (Throwable $e) {}
    return $ok;
}

/** SMS for a finished sale (invoice + points). */
function send_sale_sms(int $saleId): void
{
    if (!sms_enabled() || setting('sms_on_sale') !== '1') return;
    $st = db()->prepare('SELECT s.*, c.name cname, c.phone cphone, c.points cpoints FROM sales s JOIN customers c ON c.id = s.customer_id WHERE s.id = ?');
    $st->execute([$saleId]);
    $s = $st->fetch();
    if (!$s || !$s['cphone']) return;
    $pts = setting('loyalty_enabled') === '1' && $s['points_earned'] > 0 ? " You earned {$s['points_earned']} points (balance {$s['cpoints']})." : '';
    send_sms($s['cphone'], sms_fill(setting('sms_sale_template'), [
        'name' => $s['cname'], 'invoice' => $s['invoice_no'], 'total' => number_format((float)$s['total'], 2), 'points' => $pts,
    ]), 'sale', $saleId);
}

/** Sends refill reminders that are due today (runs after page loads, at most every 10 minutes). */
function maybe_send_reminders(): void
{
    try {
        if (!sms_enabled() || setting('sms_reminders') !== '1') return;
        if (time() - (int)setting('sms_reminder_check', '0', true) < 600) return;
        save_setting('sms_reminder_check', (string)time());
        $st = db()->query("SELECT s.id, s.invoice_no, c.name, c.phone FROM sales s JOIN customers c ON c.id = s.customer_id
            WHERE s.reminder_date IS NOT NULL AND s.reminder_date <= CURDATE() AND s.reminder_sent_at IS NULL AND c.phone IS NOT NULL LIMIT 20");
        foreach ($st->fetchAll() as $r) {
            $ok = send_sms($r['phone'], sms_fill(setting('sms_reminder_template'), ['name' => $r['name'], 'invoice' => $r['invoice_no']]), 'reminder', (int)$r['id']);
            if ($ok) db()->prepare('UPDATE sales SET reminder_sent_at = NOW() WHERE id = ?')->execute([$r['id']]);
        }
    } catch (Throwable $e) {}
}
