<?php
/* Rent: plans, trial, payments and the clients of Auxora. Company 1 is Auxora's own. This file is not in the sale edition. */
declare(strict_types=1);

const RENT_HELP = 'support@auxorasystems.com';
const FOREVER = '2099-12-31 18:29:59';

/** Things a plan can switch on or off: key => [name, calls that need it]. */
function plan_parts(): array
{
    return ['reports' => [L('Reports'), ['reports']], 'bulk' => [L('Bulk upload'), ['import_read', 'import_run']], 'forms' => [L('Web forms'), ['form_save']], 'app' => [L('Android app'), []]];
}
function plan_row(int $id): ?array { return row('SELECT * FROM plans WHERE id=?', [$id]); }
function plan_default(): array
{
    return row('SELECT * FROM plans WHERE active=1 ORDER BY month_p, id LIMIT 1') ?? row('SELECT * FROM plans ORDER BY id LIMIT 1') ?? throw new RuntimeException('No plan');
}
/** The plan the signed-in company is on. Null means no limits: Auxora itself. */
function my_plan(): ?array
{
    $o = $GLOBALS['ORG'] ?? null;
    if (!$o || (int) $o['id'] === 1 || cfg('demo')) return null;
    return plan_row((int) $o['plan_id']) ?? plan_default();
}
function plan_off(): array
{
    $p = my_plan();
    return $p ? array_values(array_diff(array_keys(plan_parts()), unjs($p['has']))) : [];
}
function plan_check(string $call): void
{
    foreach (plan_off() as $k) if (in_array($call, plan_parts()[$k][1], true)) fail(L('Your plan does not have this. The owner can choose another plan in Settings.'), 402);
}
/** One more login: is there room in the plan? */
function plan_room(): void
{
    $n = (int) (my_plan()['users'] ?? 0);
    if ($n && (int) val('SELECT COUNT(*) FROM users WHERE org_id=? AND active=1', [org_id()]) >= $n) fail(L('Your plan has room for {n} logins. Choose a bigger plan or switch a login off.'), 402, ['n' => $n]);
}

/* ---------- time ---------- */

function org_zone(array $o): DateTimeZone { try { return new DateTimeZone($o['tz'] ?: 'Asia/Kolkata'); } catch (Throwable) { return new DateTimeZone('Asia/Kolkata'); } }
function org_ends(array $o): string { return max((string) $o['trial_ends'], (string) $o['paid_until']); }
/** Last day of the plan as the client sees it, '' when it has no end. */
function org_last_day(array $o): string
{
    $e = org_ends($o);
    return $e >= FOREVER ? '' : (new DateTimeImmutable($e ?: now(), new DateTimeZone('UTC')))->setTimezone(org_zone($o))->format('Y-m-d');
}
function org_days(array $o): int
{
    $d = org_last_day($o);
    $z = org_zone($o);
    return $d === '' ? 0 : (int) (new DateTimeImmutable('today', $z))->diff(new DateTimeImmutable($d, $z))->format('%r%a');
}
/** Sets kind and last day together. The plan runs to the end of that day in the client's time zone. */
function org_until(array $o, string $kind, string $day): void
{
    $e = $day === '' ? FOREVER : (new DateTimeImmutable("$day 23:59:59", org_zone($o)))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    upd('orgs', ['kind' => $kind, 'trial_ends' => $e, 'paid_until' => $kind === 'trial' ? null : $e], 'id=?', [$o['id']]);
}
/** Same day n months on; the 31st becomes the last day of a short month. */
function month_on(string $day, int $n): string
{
    $d = new DateTimeImmutable($day);
    $m = $d->modify('first day of this month')->modify("+$n month");
    return $m->format('Y-m-') . str_pad((string) min((int) $d->format('j'), (int) $m->format('t')), 2, '0', STR_PAD_LEFT);
}
/** Days left are kept: the same days on the same plan or from a trial, days of equal value on another plan. */
function carry(array $o, array $p): int
{
    $d = max(0, org_days($o));
    if (!$d || $o['kind'] !== 'paid' || (int) $o['plan_id'] === (int) $p['id']) return $d;
    $was = (int) (plan_row((int) $o['plan_id'])['month_p'] ?? 0);
    return (int) $p['month_p'] > 0 ? intdiv($d * $was, (int) $p['month_p']) : $d;
}
function paid_day(array $o, array $p, string $per): string
{
    return (new DateTimeImmutable(month_on((new DateTimeImmutable('now', org_zone($o)))->format('Y-m-d'), $per === 'year' ? 12 : 1)))->modify('+' . carry($o, $p) . ' days')->format('Y-m-d');
}

/* ---------- kept from Auxora Control: key, mail account, look, pay page ---------- */

function central(string $k): string { return unseal(val('SELECT v FROM central WHERE k=?', [$k]) ?: ''); }
function central_set(string $k, string $v): void
{
    tx(function () use ($k, $v) { q('DELETE FROM central WHERE k=?', [$k]); if ($v !== '') q('INSERT INTO central (k, v) VALUES (?,?)', [$k, seal($v)]); });
}
function pay_page(): string { return central('shop'); }

/* ---------- mail to clients, from Auxora's own account ---------- */

/** Goes out after the answer, so nobody waits for the mail server. */
function mail_after(array $org, string $to, callable $text): void
{
    static $on = false;
    $GLOBALS['RENT_MAIL'][] = [$org, $to, $text];
    if (!$on) { $on = true; register_shutdown_function('mail_now'); }
}
function mail_now(): void
{
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    $c = server_mail();
    foreach ($GLOBALS['RENT_MAIL'] ?? [] as [$org, $to, $text]) try {
        if (!$c) break;
        $GLOBALS['ORG'] = null;
        $GLOBALS['LANG'] = isset(langs_ready()[$org['lang']]) ? $org['lang'] : 'en';
        [$title, $lines, $button] = $text();
        send_mail($to, $title, letter($title, $lines, $button), $c);
    } catch (Throwable $e) { error_log('rent mail: ' . $e->getMessage()); }
    $GLOBALS['RENT_MAIL'] = [];
}
function owner_of(int $org): ?array
{
    return row('SELECT u.* FROM users u JOIN roles r ON r.id=u.role_id AND r.org_id=u.org_id WHERE u.org_id=? AND u.active=1 AND r.is_owner=1 ORDER BY u.id LIMIT 1', [$org]);
}
function welcome_mail(int $org, string $link = ''): void
{
    $o = row('SELECT * FROM orgs WHERE id=?', [$org]);
    $u = owner_of($org);
    mail_after($o, $u['email'], fn() => [t('Your Auxora CRM is ready'), array_merge([t('Hello {name}', ['name' => $u['name']]),
        t('{org} now has its own CRM. It is free until {date}. You do not need a card.', ['org' => $o['name'], 'date' => (new DateTimeImmutable(org_last_day($o) ?: 'now'))->format('d M Y')]),
        t('You sign in with {email}.', ['email' => $u['email']])], $link ? [t('Press the button and choose your password. The button works for 7 days.')] : []),
        $link ? [t('Choose my password'), $link] : [t('Open Auxora CRM'), base_url() . '/app']]);
}

/* ---------- a new client from Control or the website ---------- */

function invite(int $org): string
{
    $key = bin2hex(random_bytes(24));
    $u = owner_of($org);
    q("DELETE FROM codes WHERE kind='invite' AND user_id=?", [$u['id']]);
    ins('codes', ['ticket' => hash('sha256', $key), 'kind' => 'invite', 'user_id' => $u['id'], 'code' => '-', 'data' => js(['org' => $org]), 'expires_at' => now(7 * 86400)]);
    return base_url() . '/app#/welcome/' . $key;
}
/** The link from Control or the website: the owner picks the business type and a password, and is in. */
function c_welcome(array $in): array
{
    throttle('code-ip:' . ip(), 30, 900);
    $key = (string) ($in['key'] ?? '');
    $c = row("SELECT * FROM codes WHERE ticket=? AND kind='invite' AND expires_at>?", [hash('sha256', $key), now()]) ?? fail(L('This link was used or is too old. Use "Forgot password" to get in.'), 410);
    $org = (int) unjs($c['data'])['org'];
    $u = row('SELECT * FROM users WHERE id=? AND org_id=? AND active=1', [$c['user_id'], $org]) ?? fail(L('This login is switched off.'), 403);
    if (!isset($in['password'])) return ['org' => val('SELECT name FROM orgs WHERE id=?', [$org]), 'email' => $u['email']];
    $hash = good_pass((string) $in['password']);
    $kind = isset(industries()[$in['industry'] ?? '']) ? (string) $in['industry'] : 'other';
    if (!q('DELETE FROM codes WHERE id=?', [$c['id']])->rowCount()) fail(L('This link was used or is too old. Use "Forgot password" to get in.'), 410);
    upd('users', ['pass' => $hash, 'lang' => lang()], 'id=?', [$u['id']]);
    set_user((int) $u['id']);
    if (!val('SELECT id FROM deals WHERE org_id=? LIMIT 1', [$org]) && !val('SELECT id FROM leads WHERE org_id=? LIMIT 1', [$org])) set_kinds([$kind], $kind);
    return ['step' => 'in'] + open_session((int) $u['id']);
}
/** Business types the company of $ORG may use. Only Auxora calls this. */
function set_kinds(array $k, string $now = ''): void
{
    tx(function () use ($k, $now) {
        $is = org_set('industry', 'other');
        $to = $now ?: (in_array($is, $k, true) ? $is : $k[0]);
        if ($to !== $is) {
            apply_industry($to, $GLOBALS['ORG']['lang']);
            $s = unjs(val('SELECT settings FROM orgs WHERE id=?', [org_id()]));
            unset($s['companies']);
            upd('orgs', ['settings' => js($s)], 'id=?', [org_id()]);
            $GLOBALS['ORG']['settings'] = js($s);
        }
        save_org_set(['kinds' => $k]);
    });
}

/* ---------- the client's own plan page ---------- */

function plan_public(array $p): array
{
    return ['id' => (int) $p['id'], 'name' => $p['name'], 'about' => $p['about'], 'month' => $p['month_p'] / 100, 'year' => $p['year_p'] / 100, 'trial' => (int) $p['trial'], 'users' => (int) $p['users'], 'has' => array_values(array_intersect(array_keys(plan_parts()), unjs($p['has'])))];
}
/** Open to everybody: the rent plans, for the landing page. */
function c_prices(): array
{
    if (cfg('demo')) return ['plans' => []];
    return ['plans' => array_map('plan_public', rows('SELECT * FROM plans WHERE active=1 AND month_p>0 ORDER BY month_p, id')), 'parts' => array_map(fn($x) => $x[0], plan_parts()), 'shop' => pay_page()];
}
function c_account(array $in): array
{
    owner_only();
    $o = $GLOBALS['ORG'];
    if (cfg('demo')) fail(L('This is switched off in the demo.'), 403);
    $own = (int) $o['id'] === 1;
    if (isset($in['plan_id'])) { // during the trial any plan can be tried
        $p = plan_row((int) $in['plan_id']);
        if (!$p || !$p['active'] || $own) fail(L('Choose from the list.'));
        if ($o['kind'] !== 'trial' || !org_open()) fail(L('This plan starts when it is paid.'), 409);
        upd('orgs', ['plan_id' => $p['id']], 'id=?', [$o['id']]);
        audit('plan', 'settings', 0, $p['name']);
        $o = $GLOBALS['ORG'] = row('SELECT * FROM orgs WHERE id=?', [$o['id']]);
    }
    return ['own' => $own, 'delete_on' => delete_day($o), 'delete_days' => $own ? 0 : DELETE_DAYS, 'kind' => $o['kind'], 'state' => $o['state'], 'last' => org_last_day($o), 'days' => org_days($o), 'open' => org_open(), 'plan_id' => (int) (my_plan()['id'] ?? 0), 'parts' => array_map(fn($x) => $x[0], plan_parts()),
        'users' => (int) val('SELECT COUNT(*) FROM users WHERE org_id=? AND active=1', [$o['id']]),
        'plans' => $own ? [] : array_map(fn($p) => plan_public($p) + ['until' => ['month' => paid_day($o, $p, 'month'), 'year' => paid_day($o, $p, 'year')]], rows('SELECT * FROM plans WHERE active=1 ORDER BY month_p, id')),
        'paid' => array_map(fn($x) => ['amount' => $x['amount'] / 100] + $x, rows('SELECT id, plan, period, amount, method, status, at, until_day FROM payments WHERE org_id=? ORDER BY id DESC LIMIT 60', [$o['id']])),
        'shop' => $own ? '' : pay_page(), 'help' => RENT_HELP];
}

/* ---------- deleting the account: asked by an owner, done after 30 days, can be taken back until then ---------- */

const DELETE_DAYS = 30;

function delete_day(array $o): string { return empty($o['delete_on']) ? '' : (new DateTimeImmutable($o['delete_on'], new DateTimeZone('UTC')))->setTimezone(org_zone($o))->format('Y-m-d'); }
function owners_of(int $org): array
{
    return rows('SELECT u.* FROM users u JOIN roles r ON r.id=u.role_id AND r.org_id=u.org_id WHERE u.org_id=? AND u.active=1 AND r.is_owner=1 ORDER BY u.id', [$org]);
}
function c_account_delete(array $in): array
{
    owner_only();
    if (cfg('demo')) fail(L('This is switched off in the demo.'), 403);
    $o = $GLOBALS['ORG'];
    if ((int) $o['id'] === 1) fail(L('This is the account of Auxora itself. It cannot be deleted.'), 403);
    throttle('pass:' . $GLOBALS['ME']['id'], 8, 900);
    if (!password_verify((string) ($in['password'] ?? ''), $GLOBALS['ME']['pass'])) fail(L('Your present password is not right.'), 422, [], ['field' => 'password']);
    if (q('UPDATE orgs SET delete_on=? WHERE id=? AND delete_on IS NULL', [now(DELETE_DAYS * 86400), $o['id']])->rowCount()) {
        $o = $GLOBALS['ORG'] = row('SELECT * FROM orgs WHERE id=?', [$o['id']]);
        audit('delete_asked', 'settings', 0, $o['name']);
        $who = $GLOBALS['ME']['name'];
        foreach (owners_of((int) $o['id']) as $u) mail_after($o, $u['email'], fn() => [t('Your Auxora CRM account will be deleted'), [t('Hello {name}', ['name' => $u['name']]), t('{who} asked to delete the account of {org}. On {date} all its records, files and logins are deleted for good.', ['who' => $who, 'org' => $o['name'], 'date' => (new DateTimeImmutable(delete_day($o)))->format('d M Y')]), t('Changed your mind? Sign in before that day and press "Keep my account".')], [t('Open Auxora CRM'), base_url() . '/app#/settings/plan']]);
    }
    return ['delete_on' => delete_day($o)];
}
function c_account_keep(): array
{
    owner_only();
    if (q('UPDATE orgs SET delete_on=NULL WHERE id=? AND delete_on IS NOT NULL', [org_id()])->rowCount()) audit('delete_stopped', 'settings', 0, $GLOBALS['ORG']['name']);
    return ['delete_on' => ''];
}
/** Deletes one company for good. Only when its day has come; company 1 never. Payment lines stay for the books, without a link to the account. */
function org_erase(int $id): bool
{
    if ($id <= 1) return false;
    $done = tx(function () use ($id) {
        $o = row('SELECT * FROM orgs WHERE id=? AND delete_on IS NOT NULL AND delete_on<=?' . (is_mysql() ? ' FOR UPDATE' : ''), [$id, now()]);
        if (!$o) return false;
        foreach (rows('SELECT id, note FROM payments WHERE org_id=?', [$id]) as $p) upd('payments', ['org_id' => 0, 'note' => mb_substr($o['name'] . ($p['note'] ? ' · ' . $p['note'] : ''), 0, 190)], 'id=?', [$p['id']]);
        foreach (['sessions', 'codes', 'done_calls'] as $t) q("DELETE FROM $t WHERE user_id IN (SELECT id FROM users WHERE org_id=?)", [$id]);
        foreach (array_diff(tables(), ['orgs', 'plans', 'central', 'payments', 'done_calls']) as $t) q("DELETE FROM $t WHERE org_id=?", [$id]);
        q('DELETE FROM orgs WHERE id=?', [$id]);
        return true;
    });
    if ($done && is_dir($d = STORE . "/files/$id")) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) $f->isDir() && !$f->isLink() ? rmdir($f->getPathname()) : unlink($f->getPathname());
        rmdir($d);
    }
    return $done;
}

function plan_paid(array $o, array $p, string $per, int $amount, string $how, string $note, string $once): void
{
    if ($once !== '' && val('SELECT id FROM payments WHERE once_key=?', [$once])) return;
    tx(function () use ($o, $p, $per, $amount, $how, $note, $once) {
        // One company at a time, so two payments at the same moment both count.
        $o = row('SELECT * FROM orgs WHERE id=?' . (is_mysql() ? ' FOR UPDATE' : ''), [$o['id']]);
        $day = paid_day($o, $p, $per);
        ins('payments', ['org_id' => $o['id'], 'plan_id' => $p['id'], 'plan' => $p['name'], 'period' => $per, 'amount' => $amount, 'method' => $how, 'status' => 'paid', 'note' => $note, 'once_key' => $once ?: null, 'at' => now(), 'until_day' => $day]);
        org_until($o, 'paid', $day);
        upd('orgs', ['plan_id' => $p['id'], 'state' => 'active', 'delete_on' => null], 'id=?', [$o['id']]); // who pays wants to stay
        $u = owner_of((int) $o['id']);
        if ($u) mail_after($o, $u['email'], fn() => [t('Your {plan} plan is active', ['plan' => $p['name']]), [t('Hello {name}', ['name' => $u['name']]), t('We received {amount} for {org}. The plan is active until {date}.', ['amount' => '₹' . number_format($amount / 100, $amount % 100 ? 2 : 0), 'org' => $o['name'], 'date' => (new DateTimeImmutable($day))->format('d M Y')])], [t('Open Auxora CRM'), base_url() . '/app']]);
    });
}

/* ---------- Auxora's own list of clients ---------- */

function auxora_only(): void
{
    if ((int) ($GLOBALS['ORG']['id'] ?? 0) !== 1 || cfg('demo')) fail(L('This page does not exist.'), 404);
    owner_only();
}
function c_clients(array $in): array
{
    auxora_only();
    $w = trim((string) ($in['q'] ?? ''));
    $p = max(1, (int) ($in['page'] ?? 1));
    $sql = 'FROM orgs o WHERE o.id>1' . ($w !== '' ? " AND (o.name LIKE ? ESCAPE '!' OR o.email LIKE ? ESCAPE '!')" : '');
    $a = $w !== '' ? [like($w), like($w)] : [];
    $names = array_column(rows('SELECT id, name FROM plans'), 'name', 'id');
    return ['total' => (int) val("SELECT COUNT(*) $sql", $a), 'all' => array_map(fn($x) => $x['name'], industries()), 'control' => central('control') !== '', 'mail' => server_mail() !== null, 'shop' => pay_page() !== '',
        'rows' => array_map(function ($o) use ($names) {
            $s = unjs($o['settings']);
            return ['id' => (int) $o['id'], 'name' => $o['name'], 'email' => $o['email'], 'kind' => $o['kind'], 'state' => $o['state'], 'last' => org_last_day($o), 'days' => org_days($o), 'plan' => $names[$o['plan_id']] ?? '', 'industry' => $s['industry'] ?? 'other', 'kinds' => array_values($s['kinds'] ?? [])];
        }, rows("SELECT o.* $sql ORDER BY o.id DESC LIMIT 50 OFFSET " . ($p - 1) * 50, $a))];
}
function c_client_kinds(array $in): array
{
    auxora_only();
    $k = array_values(array_intersect(array_keys(industries()), array_map('strval', (array) ($in['kinds'] ?? []))));
    if (!$k) fail(L('Choose at least one business type.'));
    $me = $GLOBALS['ORG'];
    $o = row('SELECT * FROM orgs WHERE id=? AND id>1', [(int) ($in['id'] ?? 0)]) ?? fail(L('This record is not there, or you may not see it.'), 404);
    $GLOBALS['ORG'] = $o;
    try { set_kinds($k); } finally { $GLOBALS['ORG'] = $me; }
    audit('client_kinds', 'settings', (int) $o['id'], $o['name'], ['kinds' => [implode(', ', unjs($o['settings'])['kinds'] ?? []), implode(', ', $k)]]);
    return [];
}
