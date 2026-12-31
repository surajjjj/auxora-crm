<?php
/* Front door: /api/<name>, public forms and the app page. */
declare(strict_types=1);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if (PHP_SAPI === 'cli-server' && $path !== '/' && is_file(__DIR__ . $path)) return false;
require __DIR__ . '/../app/boot.php';
if (DEMO_KIND) $path = substr($path, strlen('/demo/' . DEMO_KIND));

const OPEN_API = ['me', 'words', 'login', 'login_code', 'demo_login', 'logout', 'forgot', 'reset', 'signup', 'signup_code', 'welcome', 'prices', 'form_submit'];
// Still allowed when the trial or plan is over: reading, printing, downloading and the person's own login.
const READ_API = ['me', 'words', 'logout', 'changes', 'list', 'get', 'timeline', 'search', 'pick', 'board', 'calendar', 'dashboard', 'reports', 'log', 'people', 'settings', 'notices', 'sessions', 'session_end', 'prefs', 'profile', 'password', 'two_step', 'view_save', 'view_delete', 'account', 'account_delete', 'account_keep', 'clients', 'client_kinds', 'licence', 'save_licence', 'delete_licence'];

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
if (is_https()) header('Strict-Transport-Security: max-age=31536000');

$ORG = $ME = null;
$want = (string) ($_SERVER['HTTP_X_LANG'] ?? $_GET['lang'] ?? '');

if (preg_match('~^/f/([a-f0-9]{24})$~', $path, $m)) {
    $LANG = isset(langs_ready()[$want]) ? $want : 'en';
    form_page($m[1]);
}

if (preg_match('~^/api/([a-z_]+)$~', $path, $m)) {
    $name = $m[1];
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    try {
        $LANG = isset(langs_ready()[$want]) ? $want : 'en';
        start_session();
        if ($ME) $LANG = isset(langs_ready()[$ME['lang'] ?? '']) ? $ME['lang'] : ($ORG['lang'] ?? 'en');
        if ($_SERVER['REQUEST_METHOD'] === 'GET') { // downloads
            if (!$ME) fail(L('Please sign in.'), 401);
            if (!in_array($name, ['file', 'export', 'export_all', 'sample', 'log'], true)) fail(L('This page does not exist.'), 404);
            ("g_$name")();
        }
        // The header cannot be sent by another website's form, and the cookie is SameSite=Strict.
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || ($_SERVER['HTTP_X_CRM'] ?? '') !== '1' || !function_exists("c_$name")) fail(L('This page does not exist.'), 404);
        if (!in_array($name, OPEN_API, true)) {
            if (!$ME) fail(L('Please sign in.'), 401);
            $looks = ($name === 'targets' || $name === 'translations');
            $in0 = $looks ? unjs((string) file_get_contents('php://input')) : [];
            if (!in_array($name, READ_API, true) && !($looks && !isset($in0['amounts']) && !isset($in0['set'])) && !org_open()) fail(own_copy() ? L('This copy has no working licence. You can still read, print and download everything.') : ($ORG['state'] === 'suspended' ? L('This account is paused. You can still read, print and download everything.') : L('Your plan has ended. You can still read, print and download everything.')), 402);
            if (!own_copy()) plan_check($name);
        }
        $in = str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/') ? [] : unjs((string) file_get_contents('php://input'));
        if (cfg('demo') && !in_array($name, READ_API, true) && !in_array($name, OPEN_API, true)) throttle('demo-write:' . ip(), 300, 900);
        $rid = (string) ($_SERVER['HTTP_X_REQUEST_ID'] ?? '');
        $run = fn() => ("c_$name")($in);
        $r = ['ok' => true] + (in_array($name, ONCE_API, true) && preg_match('/^[A-Za-z0-9-]{16,64}$/', $rid) ? once($name, $rid, $run) : $run());
    } catch (ApiError $e) {
        http_response_code($e->status);
        $r = ['ok' => false, 'error' => t($e->key, $e->vars)] + $e->extra;
    } catch (Throwable $e) {
        error_log((string) $e);
        http_response_code(500);
        $r = ['ok' => false, 'error' => t('Something went wrong on the server. Nothing was changed.')] + (cfg('dev') ? ['trace' => (string) $e] : []);
    }
    header('Content-Type: application/json; charset=utf-8');
    echo js($r);
    exit;
}

if ($path === '/auxora-connect' && is_file(__DIR__ . '/auxora-connect.php')) { header('Location: /auxora-connect.php'); exit; }
if (str_starts_with($path, '/api/') || str_starts_with($path, '/assets/')) { http_response_code(404); exit; }

// Landing page and browser demo: only on Auxora's own address. A bought copy opens the program at once.
if ($path === '/demo' && is_dir(__DIR__ . '/demo')) { header('Location: /demo/'); exit; }
$page = ['/privacy' => 'privacy.html', '/delete-account' => 'delete-account.html'][$path] ?? 'index.html';
// The stores ask for the privacy and the delete page without a login.
$plain = $path === '/demo/' ? 'demo' : (cfg('landing') && ($page !== 'index.html' || $path === '/' && !isset($_COOKIE['crm'])) ? 'site' : '');
if ($plain && is_file(__DIR__ . "/$plain/$page")) {
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; object-src 'none'; base-uri 'none'; frame-ancestors 'none'");
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    readfile(__DIR__ . "/$plain/$page");
    exit;
}

header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
$v = fn($f) => "/assets/$f?v=" . (@filemtime(__DIR__ . "/assets/$f") ?: VERSION);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title>Auxora CRM</title>
<link rel="icon" href="/assets/icon.svg" type="image/svg+xml">
<link rel="stylesheet" href="<?= $v('fonts.css') ?>">
<link rel="stylesheet" href="<?= $v('app.css') ?>">
</head>
<body><div id="app"></div><script src="<?= $v('app.js') ?>"></script></body>
</html>
