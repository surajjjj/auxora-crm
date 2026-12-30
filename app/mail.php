<?php
/* Mail through the customer's own SMTP account. */
declare(strict_types=1);

function mail_conf(): ?array
{
    $o = unjs($GLOBALS['ORG']['settings'] ?? null)['mail'] ?? null;
    if ($o && !empty($o['host'])) return ['pass' => unseal($o['pass'] ?? '')] + $o;
    return server_mail();
}

/** Auxora's own mail account, for codes and plan reminders: from config.php, else the one the first company (Auxora itself) set in its Settings. */
function server_mail(): ?array
{
    $c = cfg('mail');
    if (is_array($c) && !empty($c['host'])) return $c;
    $o = unjs(val('SELECT settings FROM orgs WHERE id=1') ?: null)['mail'] ?? null;
    if ($o && !empty($o['host'])) return ['pass' => unseal($o['pass'] ?? '')] + $o;
    return own_copy() ? null : (unjs(central('mail')) ?: null); // the account Auxora Control gave to all products
}

/** Stops a mail server setting from reaching machines inside our own network. */
function safe_host(string $host): string
{
    if (cfg('dev')) return $host;
    $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : gethostbyname($host);
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) fail(L('This mail server address cannot be used.'));
    return $ip;
}

function send_mail(string $to, string $subject, string $body, ?array $c = null): void
{
    $c ??= mail_conf() ?? fail(L('No mail account is set yet. The owner can add one in Settings.'));
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) fail(L('This email address is not right.'));
    $port = (int) ($c['port'] ?? 587);
    if (!cfg('dev') && !in_array($port, [25, 465, 587, 2525], true)) fail(L('This mail port cannot be used.'));
    $ip = safe_host((string) $c['host']);
    $ctx = stream_context_create(['ssl' => ['peer_name' => $c['host'], 'SNI_enabled' => true]]);
    $s = @stream_socket_client(($port === 465 ? 'ssl://' : 'tcp://') . "$ip:$port", $no, $err, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$s) fail(L('The mail server did not answer. Check the server name and port.'));
    stream_set_timeout($s, 15);
    $say = function (?string $line, array $ok) use ($s): string {
        if ($line !== null) fwrite($s, $line . "\r\n");
        $r = '';
        while (($l = fgets($s, 1000)) !== false) {
            $r .= $l;
            if (($l[3] ?? ' ') === ' ') break;
        }
        if (!in_array((int) substr($r, 0, 3), $ok, true)) {
            fclose($s);
            fail(L('The mail server refused: {why}'), 422, ['why' => mb_substr(trim(preg_replace('/[^\x20-\x7e]/', ' ', $r)), 0, 160)]);
        }
        return $r;
    };
    $say(null, [220]);
    $cap = $say('EHLO auxora-crm', [250]);
    if ($port !== 465 && stripos($cap, 'STARTTLS') !== false) {
        $say('STARTTLS', [220]);
        if (!@stream_socket_enable_crypto($s, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) fail(L('The mail server could not start a safe connection.'));
        $cap = $say('EHLO auxora-crm', [250]);
    } elseif ($port !== 465 && !cfg('dev')) {
        fail(L('The mail server could not start a safe connection.'));
    }
    if (!empty($c['user'])) {
        $say('AUTH LOGIN', [334]);
        $say(base64_encode((string) $c['user']), [334]);
        $say(base64_encode((string) $c['pass']), [235]);
    }
    $from = (string) ($c['from'] ?? $c['user']);
    if (!filter_var($from, FILTER_VALIDATE_EMAIL)) fail(L('This email address is not right.'));
    $name = mb_encode_mimeheader((string) ($c['name'] ?? $GLOBALS['ORG']['name'] ?? 'Auxora CRM'), 'UTF-8', 'B', '');
    $say("MAIL FROM:<$from>", [250]);
    $say("RCPT TO:<$to>", [250, 251]);
    $say('DATA', [354]);
    $h = ['Date: ' . date('r'), "From: $name <$from>", "To: <$to>", 'Subject: ' . mb_encode_mimeheader(str_replace(["\r", "\n"], ' ', $subject), 'UTF-8', 'B', ''),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($from, '@'), 1) . '>', 'MIME-Version: 1.0', 'Content-Type: text/html; charset=UTF-8', 'Content-Transfer-Encoding: base64'];
    $say(implode("\r\n", $h) . "\r\n\r\n" . chunk_split(base64_encode($body)) . '.', [250]);
    @fwrite($s, "QUIT\r\n");
    fclose($s);
}

/** Plain, branded letter. $lines are already translated. A line in ['code' => '123456'] is shown large. */
function letter(string $title, array $lines, ?array $button = null): string
{
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    $b = unjs($GLOBALS['ORG']['settings'] ?? null)['brand'] ?? [];
    $color = preg_match('/^#[0-9a-f]{6}$/i', $b['color'] ?? '') ? $b['color'] : '#F2B110';
    $dir = lang() === 'ar' ? 'rtl' : 'ltr';
    $h = '';
    foreach ($lines as $l) $h .= is_array($l) ? '<p style="font-size:32px;letter-spacing:6px;font-weight:700;margin:20px 0">' . $e($l['code']) . '</p>' : '<p style="margin:0 0 14px">' . $e($l) . '</p>';
    if ($button) $h .= '<p style="margin:24px 0"><a href="' . $e($button[1]) . '" style="background:' . $color . ';color:' . ink_on($color) . ';padding:12px 20px;border-radius:8px;text-decoration:none;font-weight:600">' . $e($button[0]) . '</a></p>';
    return '<div dir="' . $dir . '" style="background:#eceff2;padding:28px 12px;font:16px/1.55 Arial,sans-serif;color:#17202b"><div style="max-width:520px;margin:auto;background:#fff;border-radius:12px;padding:28px;border-top:6px solid ' . $color . '"><h1 style="font-size:21px;margin:0 0 16px">' . $e($title) . "</h1>$h</div></div>";
}
function ink_on(string $hex): string
{
    [$r, $g, $b] = array_map(fn($x) => ($c = hexdec($x) / 255) <= .03928 ? $c / 12.92 : (($c + .055) / 1.055) ** 2.4, str_split(substr($hex, 1), 2));
    return .2126 * $r + .7152 * $g + .0722 * $b > .3 ? '#17202b' : '#ffffff';
}
