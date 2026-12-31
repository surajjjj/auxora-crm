<?php
/* What Auxora Control may ask and change here. The signed envelope is in auxora-connect.php. Not in the sale edition. */
declare(strict_types=1);
require_once __DIR__ . '/auxora-connect.php';

function control_folder(): string { return STORE . '/connect'; }
/** Our errors become errors Control can show. */
function control_say(callable $f): callable
{
    return function (array $b) use ($f) {
        try { return $f($b); } catch (ApiError $e) { throw new ConnectError(t($e->key, $e->vars, 'en')); }
    };
}
function control_org(array $b): array { return row('SELECT * FROM orgs WHERE id=?', [(int) ($b['id'] ?? 0)]) ?? throw new ConnectError('This customer is not there any more.'); }
function control_plan(array $b): array { return plan_row((int) ($b['plan_id'] ?? 0)) ?? throw new ConnectError('Choose a plan.'); }
function control_kind(mixed $k): string { return in_array($k, ['trial', 'paid', 'free'], true) ? $k : throw new ConnectError('Choose trial, paid or free.'); }
function control_day(mixed $v): string
{
    $d = substr(trim((string) $v), 0, 10);
    if ($d !== '' && (!preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $d, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]))) throw new ConnectError('Check the date.');
    return $d;
}
function control_text(array $b, string $k, int $n = 190): string { return mb_substr(trim(is_scalar($b[$k] ?? null) ? (string) $b[$k] : ''), 0, $n); }
function control_page(array $b, int $n, string $sql, callable $f): array
{
    $p = max(1, (int) ($b['page'] ?? 1));
    $r = rows("$sql LIMIT " . ($n + 1) . ' OFFSET ' . ($p - 1) * $n);
    return ['rows' => array_map($f, array_slice($r, 0, $n)), 'more' => count($r) > $n];
}
function control_customer(array $o): array
{
    $u = owner_of((int) $o['id']);
    $n = fn(string $t) => (int) val("SELECT COUNT(*) FROM $t WHERE org_id=? AND deleted_at IS NULL", [$o['id']]);
    $s = unjs($o['settings']);
    return ['id' => (string) $o['id'], 'name' => $o['name'], 'owner' => $u['name'] ?? '', 'email' => $u['email'] ?? $o['email'], 'phone' => (string) $o['phone'], 'plan_id' => (string) ($o['plan_id'] ?: ''), 'kind' => $o['kind'], 'status' => $o['state'],
        'ends_at' => org_last_day($o), 'created_at' => $o['created_at'], 'seen_at' => (string) val('SELECT MAX(last_seen) FROM users WHERE org_id=?', [$o['id']]),
        'usage' => ['Business type' => industries()[$s['industry'] ?? 'other']['name'] ?? '', 'Logins' => (int) val('SELECT COUNT(*) FROM users WHERE org_id=? AND active=1', [$o['id']]), 'Leads' => $n('leads'), 'Contacts' => $n('contacts'), 'Deals' => $n('deals')] + (delete_day($o) ? ['Asked to be deleted on' => delete_day($o)] : [])]
        + ((int) $o['id'] === 1 ? ['monthly' => 0] : []);
}
function control_actions(): array
{
    $field = fn($k, $l, $t, $v) => ['key' => $k, 'label' => $l, 'type' => $t, 'value' => $v];
    return [
        'info' => fn($b) => ['product' => 'Auxora CRM', 'version' => VERSION, 'currency' => 'INR'],
        'customers' => fn($b) => control_page($b, 50, 'SELECT * FROM orgs ORDER BY id', control_customer(...)),
        'plans' => fn($b) => control_page($b, 100, 'SELECT * FROM plans ORDER BY month_p, id', fn($p) => ['id' => (string) $p['id'], 'name' => $p['name'], 'month' => $p['month_p'] / 100, 'year' => $p['year_p'] / 100, 'active' => (int) $p['active'],
            'fields' => [$field('about', 'Line under the name', 'text', $p['about']), $field('trial', 'Trial days', 'number', (int) $p['trial']), $field('users', 'Logins', 'number', (int) $p['users']),
                ...array_map(fn($k, $x) => $field($k, $x[0], 'switch', in_array($k, unjs($p['has']), true) ? 1 : 0), array_keys(plan_parts()), plan_parts())]]),
        'payments' => fn($b) => control_page($b, 100, 'SELECT * FROM payments ORDER BY id DESC', fn($p) => ['id' => (string) $p['id'], 'customer_id' => (string) $p['org_id'], 'plan' => $p['plan'], 'period' => $p['period'], 'amount' => $p['amount'] / 100, 'currency' => 'INR', 'method' => $p['method'], 'status' => $p['status'], 'note' => $p['note'], 'at' => $p['at']]),
        'set' => control_say(function ($b) {
            $o = control_org($b);
            $p = isset($b['plan_id']) && $b['plan_id'] !== '' ? control_plan($b) : (plan_row((int) $o['plan_id']) ?? plan_default());
            $s = ($b['status'] ?? $o['state']) === 'suspended' ? 'suspended' : 'active';
            if ((int) $o['id'] === 1 && $s !== 'active') throw new ConnectError('This is your own CRM. It cannot be suspended.');
            tx(function () use ($o, $p, $s, $b) {
                org_until($o, control_kind($b['kind'] ?? $o['kind']), array_key_exists('ends_at', $b) ? control_day($b['ends_at']) : org_last_day($o));
                upd('orgs', ['plan_id' => $p['id'], 'state' => $s], 'id=?', [$o['id']]);
            });
            return ['customer' => control_customer(control_org($b))];
        }),
        'add' => control_say(function ($b) {
            $k = control_kind($b['kind'] ?? 'trial');
            $p = control_plan($b);
            $n = control_text($b, 'name', 120);
            if ($n === '') throw new ConnectError('Enter the business name.');
            $end = control_day($b['ends_at'] ?? '');
            if ($end === '' && $k !== 'free') $end = $k === 'trial' ? date('Y-m-d', strtotime("+{$p['trial']} days")) : month_on(date('Y-m-d'), 1);
            $uid = make_org(['org' => $n, 'name' => control_text($b, 'owner', 120) ?: $n, 'email' => good_email((string) ($b['email'] ?? '')), 'phone' => control_text($b, 'phone', 40), 'industry' => 'other', 'pass' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT)]);
            $id = (int) val('SELECT org_id FROM users WHERE id=?', [$uid]);
            org_until(control_org(['id' => $id]), $k, $end);
            upd('orgs', ['plan_id' => $p['id']], 'id=?', [$id]);
            $l = invite($id);
            if ($k === 'trial') welcome_mail($id, $l);
            return ['customer' => control_customer(control_org(['id' => $id])), 'link' => $l];
        }),
        'pay' => control_say(function ($b) {
            $o = control_org($b);
            $a = $b['amount'] ?? null;
            if (!is_numeric($a) || $a < 0 || $a > 1e8) throw new ConnectError('Check the amount.');
            plan_paid($o, control_plan($b), ($b['period'] ?? '') === 'year' ? 'year' : 'month', (int) round((float) $a * 100), control_text($b, 'method', 40) ?: 'Other', control_text($b, 'note'), control_text($b, 'once', 120));
            return ['customer' => control_customer(control_org($b))];
        }),
        'save_plan' => control_say(function ($b) {
            $id = (int) ($b['id'] ?? 0);
            $o = $id ? (plan_row($id) ?? throw new ConnectError('Choose a plan.')) : ['about' => '', 'trial' => TRIAL_DAYS, 'users' => 0, 'has' => js(array_keys(plan_parts()))];
            $f = is_array($b['fields'] ?? null) ? $b['fields'] : [];
            $n = control_text($b, 'name', 60);
            if ($n === '') throw new ConnectError('Enter the plan name.');
            $m = (float) ($b['month'] ?? 0); $y = (float) ($b['year'] ?? 0);
            if ($m < 0 || $y < 0 || $m > 1e7 || $y > 1e7) throw new ConnectError('Check the price.');
            $num = fn($k) => array_key_exists($k, $f) ? max(0, min(10000, (int) $f[$k])) : (int) $o[$k];
            $has = unjs($o['has']);
            foreach (plan_parts() as $k => $x) if (array_key_exists($k, $f)) { $has = array_values(array_diff($has, [$k])); if (filter_var($f[$k], FILTER_VALIDATE_BOOL)) $has[] = $k; }
            $d = ['name' => $n, 'about' => array_key_exists('about', $f) ? control_text($f, 'about', 120) : $o['about'], 'month_p' => (int) round($m * 100), 'year_p' => (int) round($y * 100), 'active' => empty($b['active']) ? 0 : 1, 'trial' => $num('trial'), 'users' => $num('users'), 'has' => js($has)];
            if ($id) upd('plans', $d, 'id=?', [$id]); else $id = ins('plans', $d);
            return ['id' => (string) $id];
        }),
        'open' => control_say(function ($b) {
            $o = control_org(['id' => ($b['id'] ?? '') ?: 1]);
            $u = owner_of((int) $o['id']) ?? throw new ConnectError('This customer has no owner login.');
            return ['url' => base_url() . '/auxora-connect.php?in=' . auxora_link(control_folder(), ['user' => (int) $u['id'], 'to' => empty($b['id']) ? 'settings/clients' : 'home'])];
        }),
        'setup' => control_say(function ($b) {
            if (is_array($m = $b['mail'] ?? null)) {
                $d = ['host' => control_text($m, 'host'), 'port' => (int) ($m['port'] ?? 465), 'user' => control_text($m, 'user'), 'pass' => (string) ($m['pass'] ?? ''), 'from' => control_text($m, 'from') ?: control_text($m, 'user'), 'name' => control_text($m, 'name', 120)];
                if ($d['host'] === '' || !filter_var($d['from'], FILTER_VALIDATE_EMAIL)) throw new ConnectError('Check the mail account.');
                central_set('mail', js($d));
            }
            if (is_array($l = $b['look'] ?? null)) {
                $c = fn($k) => preg_match('/^#[0-9a-f]{6}$/i', (string) ($l[$k] ?? '')) ? strtolower($l[$k]) : '';
                central_set('look', js(array_filter(['color' => $c('btn') ?: $c('color'), 'theme' => in_array($l['mode'] ?? '', ['light', 'dark'], true) ? $l['mode'] : ''])));
            }
            if (array_key_exists('shop', $b)) {
                $s = (string) $b['shop'];
                if ($s !== '' && !preg_match('~^https://([a-z0-9-]+\.)*auxorasystems\.com/[a-z0-9/_-]*$~', $s) && !cfg('dev')) throw new ConnectError('Check the pay page address.');
                central_set('shop', $s);
            }
            return [];
        }),
    ];
}
