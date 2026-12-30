<?php
/* Auxora Control talks to this address. The owner of Auxora's own company allows or stops it here. */
declare(strict_types=1);
require __DIR__ . '/../app/boot.php';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
if (!function_exists('control_actions') || cfg('demo')) { http_response_code(404); exit; }
$ORG = $ME = null;
$LANG = 'en';
if (isset($_SERVER['HTTP_X_AUXORA_SIGN'])) auxora_connect(central('control'), control_folder(), control_actions());
if (isset($_GET['in'])) { // one-time sign-in from Control
    $d = auxora_use_link(control_folder(), (string) $_GET['in']);
    if ($d) { open_session((int) $d['user']); audit('control_open'); }
    header('Cache-Control: no-store');
    header('Location: /app#/' . ($d ? (string) $d['to'] : 'login'));
    exit;
}
start_session();
if (!$ME || (int) $ORG['id'] !== 1 || empty($ME['is_owner'])) { header('Location: /app'); exit; }
auxora_key_page('Auxora CRM', central('control') !== '', hash_hmac('sha256', 'connect:' . $SID, app_key()), function (string $k) { central_set('control', $k); audit($k === '' ? 'control_off' : 'control_on'); });
