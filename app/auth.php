<?php
/* Sign-in, 2-step code, forgot password, sessions, sign-up. */
declare(strict_types=1);

const TRIAL_DAYS = 14;

function set_user(int $id): void
{
    $u = row('SELECT u.*, r.name role_name, r.is_owner, r.perms role_perms FROM users u JOIN roles r ON r.id=u.role_id AND r.org_id=u.org_id WHERE u.id=? AND u.active=1', [$id]);
    if (!$u) return;
    $GLOBALS['ME'] = $u;
    $GLOBALS['ORG'] = row('SELECT * FROM orgs WHERE id=?', [$u['org_id']]);
}

/** Finds the person from the cookie (web) or the Bearer token (phone app). */
function start_session(): void
{
    $tok = preg_match('/^Bearer ([a-f0-9]{64})$/', $_SERVER['HTTP_AUTHORIZATION'] ?? '', $m) ? $m[1] : (string) ($_COOKIE['crm'] ?? '');
    if (strlen($tok) !== 64) return;
    $s = row('SELECT * FROM sessions WHERE token=? AND expires_at>?', [hash('sha256', $tok), now()]);
    if (!$s) return;
    set_user((int) $s['user_id']);
    $GLOBALS['SID'] = (int) $s['id'];
    if ($s['seen_at'] < now(-300)) {
        upd('sessions', ['seen_at' => now(), 'ip' => ip()], 'id=?', [$s['id']]);
        upd('users', ['last_seen' => now()], 'id=?', [$s['user_id']]);
    }
}

function open_session(int $uid): array
{
    $tok = bin2hex(random_bytes(32));
    $app = ($_SERVER['HTTP_X_CRM_APP'] ?? '') !== '';
    $days = $app ? 60 : 14;
    set_user($uid);
    if (!isset($GLOBALS['ME'])) fail(L('This login is switched off.'), 403);
    if ($app && !own_copy() && in_array('app', plan_off(), true)) fail(L('Your plan does not have this. The owner can choose another plan in Settings.'), 402);
    $GLOBALS['SID'] = ins('sessions', ['user_id' => $uid, 'token' => hash('sha256', $tok), 'kind' => $app ? 'app' : 'web', 'device' => mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 190),
        'ip' => ip(), 'created_at' => now(), 'seen_at' => now(), 'expires_at' => now($days * 86400)]);
    upd('users', ['last_seen' => now()], 'id=?', [$uid]);
    audit('login');
    if ($app) return ['token' => $tok];
    setcookie('crm', $tok, ['expires' => time() + $days * 86400, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict', 'secure' => is_https()]);
    return [];
}

/** Makes a 6 digit code, mails it, returns the ticket that goes with it. */
function send_code(string $kind, string $email, ?int $uid, array $data, string $title, string $line): string
{
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $ticket = bin2hex(random_bytes(24));
    send_mail($email, t($title), letter(t($title), [t($line), ['code' => $code], t('This code works for 10 minutes. If you did not ask for it, change your password.')]));
    q('DELETE FROM codes WHERE expires_at<?', [now()]);
    ins('codes', ['ticket' => $ticket, 'kind' => $kind, 'user_id' => $uid, 'code' => password_hash($code, PASSWORD_DEFAULT), 'data' => js($data), 'expires_at' => now(600)]);
    return $ticket;
}
function use_code(string $kind, string $ticket, string $code): array
{
    $c = row('SELECT * FROM codes WHERE ticket=? AND kind=? AND expires_at>?', [$ticket, $kind, now()]);
    if (!$c || $c['tries'] >= 5) fail(L('This code is no longer valid. Ask for a new one.'));
    // Count the try first, so tries sent at the same moment cannot slip past the limit.
    if (!q('UPDATE codes SET tries=tries+1 WHERE id=? AND tries<5', [$c['id']])->rowCount()) fail(L('This code is no longer valid. Ask for a new one.'));
    if (!password_verify(trim($code), $c['code'])) fail(L('That code is not right.'));
    if (!q('DELETE FROM codes WHERE id=?', [$c['id']])->rowCount()) fail(L('This code is no longer valid. Ask for a new one.'));
    return $c;
}
function good_pass(string $p): string
{
    if (mb_strlen($p) < 10 || !preg_match('/\d/', $p) || !preg_match('/\pL/u', $p)) fail(L('Use at least 10 characters with a letter and a number.'), 422, [], ['field' => 'password']);
    return password_hash($p, PASSWORD_DEFAULT);
}
function good_email(string $e): string
{
    $e = mb_strtolower(trim($e));
    return filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : fail(L('This email address is not right.'), 422, [], ['field' => 'email']);
}

function c_login(array $in): array
{
    $email = mb_strtolower(trim((string) ($in['email'] ?? '')));
    throttle('login:' . $email, 10, 900);
    throttle('login-ip:' . ip(), 40, 900);
    $u = row('SELECT * FROM users WHERE email=?', [$email]);
    // Same work and same words whether or not the email is known.
    $ok = password_verify((string) ($in['password'] ?? ''), $u['pass'] ?? '$2y$10$usesomesillystringfore7hnbRJHxXVLeakoG8K30oukPsA.ztMG');
    if (!$u || !$ok || !$u['active']) {
        if ($u) ins('audit', ['org_id' => $u['org_id'], 'user_id' => $u['id'], 'act' => 'login_failed', 'ip' => ip(), 'at' => now()]);
        fail(L('Email or password is not right.'), 401);
    }
    q('DELETE FROM attempts WHERE what=?', [hash('sha256', 'login:' . $email)]);
    $GLOBALS['ORG'] = row('SELECT * FROM orgs WHERE id=?', [$u['org_id']]);
    $must = !empty(unjs($GLOBALS['ORG']['settings'])['two_step_all']);
    if (($u['two_step'] || $must) && !cfg('demo')) {
        return ['step' => 'code', 'ticket' => send_code('login', $u['email'], (int) $u['id'], [], L('Your sign-in code'), L('Use this code to finish signing in to Auxora CRM.'))];
    }
    return ['step' => 'in'] + open_session((int) $u['id']);
}
/** One tap into the public demo, for the phone app. The demo is filled again every night. */
function c_demo_login(array $in): array
{
    if (!cfg('demo')) fail(L('This page does not exist.'), 404);
    if (($_SERVER['HTTP_X_CRM_APP'] ?? '') === '') fail(L('This page does not exist.'), 404);
    throttle('demo-ip:' . ip(), 60, 900);
    $who = ['owner' => 'owner', 'manager' => 'manager', 'sales' => 'arjun', 'viewer' => 'viewer'][$in['role'] ?? 'owner'] ?? fail(L('Choose from the list.'));
    return ['step' => 'in'] + open_session((int) val('SELECT id FROM users WHERE email=?', ["$who@kestrel.example"]));
}
function c_login_code(array $in): array
{
    throttle('code-ip:' . ip(), 30, 900);
    $c = use_code('login', (string) ($in['ticket'] ?? ''), (string) ($in['code'] ?? ''));
    return ['step' => 'in'] + open_session((int) $c['user_id']);
}
function c_logout(): array
{
    if (!empty($GLOBALS['SID'])) {
        audit('logout');
        q('DELETE FROM sessions WHERE id=?', [$GLOBALS['SID']]);
    }
    setcookie('crm', '', ['expires' => 1, 'path' => '/', 'httponly' => true, 'samesite' => 'Strict']);
    return [];
}
function c_forgot(array $in): array
{
    if (cfg('demo')) fail(L('This is switched off in the demo.'), 403);
    $email = good_email((string) ($in['email'] ?? ''));
    throttle('forgot:' . $email, 4, 3600);
    throttle('forgot-ip:' . ip(), 20, 3600);
    $u = row('SELECT * FROM users WHERE email=? AND active=1', [$email]);
    if (!$u) return ['ticket' => bin2hex(random_bytes(24))];
    $GLOBALS['ORG'] = row('SELECT * FROM orgs WHERE id=?', [$u['org_id']]);
    try {
        return ['ticket' => send_code('reset', $email, (int) $u['id'], [], L('Reset your password'), L('Use this code to set a new password for Auxora CRM.'))];
    } catch (ApiError $e) {
        // Do not tell a stranger which emails have an account.
        error_log('forgot: ' . $e->key);
        return ['ticket' => bin2hex(random_bytes(24))];
    }
}
function c_reset(array $in): array
{
    throttle('code-ip:' . ip(), 30, 900);
    $hash = good_pass((string) ($in['password'] ?? ''));
    $c = use_code('reset', (string) ($in['ticket'] ?? ''), (string) ($in['code'] ?? ''));
    upd('users', ['pass' => $hash], 'id=?', [$c['user_id']]);
    q('DELETE FROM sessions WHERE user_id=?', [$c['user_id']]);
    set_user((int) $c['user_id']);
    audit('password_reset');
    $GLOBALS['ME'] = null;
    return [];
}

/* ---------- sign-up (rent edition) ---------- */

/** Nobody has an account yet, and this browser holds the key from config.php (setup_key), so no stranger can take the first one. */
function first_account(): bool
{
    $k = (string) cfg('setup_key', '');
    return !val('SELECT id FROM orgs LIMIT 1') && ($k === '' || hash_equals($k, (string) ($_COOKIE['setup'] ?? '')));
}

function c_signup(array $in): array
{
    if (cfg('demo') || cfg('signup') === false || (own_copy() && val('SELECT id FROM orgs LIMIT 1'))) fail(L('Sign-up is closed here.'), 403);
    throttle('signup-ip:' . ip(), 10, 3600);
    $d = ['org' => trim((string) ($in['org'] ?? '')), 'name' => trim((string) ($in['name'] ?? '')), 'phone' => mb_substr(trim((string) ($in['phone'] ?? '')), 0, 40),
        'email' => good_email((string) ($in['email'] ?? '')), 'lang' => isset(langs_ready()[$in['lang'] ?? '']) ? $in['lang'] : 'en', 'tz' => tz()->getName()];
    if ($d['org'] === '' || mb_strlen($d['org']) > 150) fail(L('Write the name of your company.'), 422, [], ['field' => 'org']);
    $may = kinds_open();
    $d['industry'] = isset($may[$in['industry'] ?? '']) ? $in['industry'] : (isset($may['other']) ? 'other' : array_key_first($may));
    if ($d['name'] === '' || mb_strlen($d['name']) > 120) fail(L('Write your name.'), 422, [], ['field' => 'name']);
    $d['pass'] = good_pass((string) ($in['password'] ?? ''));
    if (val('SELECT id FROM users WHERE email=?', [$d['email']])) fail(L('This email already has a login. Sign in or reset the password.'), 422, [], ['field' => 'email']);
    if (mail_conf()) return ['step' => 'code', 'ticket' => send_code('signup', $d['email'], null, $d, L('Confirm your email'), L('Use this code to open your Auxora CRM account.'))];
    $own = first_account(); // the first account is Auxora's own: 5 years, every trade, and its mail account serves the sign-ups
    if (!cfg('dev') && !$own) fail(L('Sign-up needs a mail account on this server. Please contact support.'));
    $uid = make_org($d);
    if ($own && !cfg('dev')) q("UPDATE orgs SET kind='free', paid_until=? WHERE id=1", [gmdate('Y-m-d H:i:s', strtotime('+5 years'))]);
    $r = open_session($uid);
    if ($own && !cfg('dev')) save_org_set(['kinds' => array_keys(industries())]);
    return ['step' => 'in'] + $r;
}
function c_signup_code(array $in): array
{
    throttle('code-ip:' . ip(), 30, 900);
    $c = use_code('signup', (string) ($in['ticket'] ?? ''), (string) ($in['code'] ?? ''));
    $r = open_session(make_org(unjs($c['data'])));
    if (!own_copy()) welcome_mail(org_id());
    return ['step' => 'in'] + $r;
}

/** New organisation with its owner, roles and first pipeline. Returns the owner's id. */
function make_org(array $d): int
{
    if (val('SELECT id FROM users WHERE email=?', [$d['email']])) fail(L('This email already has a login. Sign in or reset the password.'));
    return tx(function () use ($d) {
        $org = ins('orgs', ['name' => $d['org'], 'email' => $d['email'], 'phone' => $d['phone'] ?? '', 'lang' => $d['lang'] ?? 'en', 'tz' => $d['tz'] ?? 'Asia/Kolkata',
            'trial_ends' => now(TRIAL_DAYS * 86400), 'settings' => js(['scoring' => default_scoring(), 'langs' => array_keys(langs_ready())]), 'created_at' => now()]);
        $was = $GLOBALS['ORG'] ?? null;
        $GLOBALS['ORG'] = row('SELECT * FROM orgs WHERE id=?', [$org]);
        $first = 0;
        foreach (default_roles() as [$n, $own, $p]) {
            $id = add('roles', ['name' => t($n, [], $d['lang'] ?? 'en'), 'is_owner' => $own, 'perms' => js($p)]);
            $first = $first ?: $id;
        }
        apply_industry($d['industry'] ?? 'other', $d['lang'] ?? 'en');
        save_org_set(['kinds' => own_copy() ? array_keys(cfg('kinds') ? kinds_open() : industries()) : [$d['industry'] ?? 'other']]); // only this trade, until Auxora opens more
        $uid = add('users', ['role_id' => $first, 'name' => $d['name'], 'email' => $d['email'], 'phone' => $d['phone'] ?? '', 'pass' => $d['pass'], 'lang' => $d['lang'] ?? 'en', 'created_at' => now()]);
        if (!own_copy()) { $p = plan_default(); org_until($GLOBALS['ORG'], 'trial', (new DateTimeImmutable('now', org_zone($GLOBALS['ORG'])))->modify("+$p[trial] days")->format('Y-m-d')); upd('orgs', ['plan_id' => $p['id']], 'id=?', [$org]); }
        $GLOBALS['ORG'] = $was;
        return $uid;
    });
}

/* ---------- plan ---------- */

function plan_ends(): string
{
    $o = $GLOBALS['ORG'];
    return max((string) $o['trial_ends'], (string) $o['paid_until']);
}
/** False when the trial or plan is over: then the account can read, print and download only. */
function org_open(): bool
{
    return cfg('demo') || (own_copy() ? licence_ok() : ($GLOBALS['ORG']['state'] ?? 'active') === 'active' && plan_ends() >= now());
}
