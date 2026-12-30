<?php
/* List, open, save, delete, bulk change: one engine for every module. */
declare(strict_types=1);

/* ---------- reading ---------- */

/** Column for a field name that came from the browser. Only names from the module description pass. */
function col(string $m, string $f, string $a = 'r'): string
{
    $d = fields_of($m)[$f] ?? fail(L('This filter is not known.'));
    return isset($d[2]['own']) ? jx(substr($f, 2), "$a.custom") : "$a.$f";
}

/** One filter {f, op, v} as SQL. */
function filter_sql(string $m, array $x): array
{
    $f = (string) ($x['f'] ?? '');
    $op = (string) ($x['op'] ?? 'is');
    $v = $x['v'] ?? '';
    $c = col($m, $f);
    $type = fields_of($m)[$f][1];
    if (is_array($v)) $v = array_slice(array_values(array_filter($v, 'is_scalar')), 0, 100);
    if ($type === 'user') $v = is_array($v) ? array_map(fn($i) => $i === 'me' ? $GLOBALS['ME']['id'] : $i, $v) : ($v === 'me' ? $GLOBALS['ME']['id'] : $v);
    if ($op === 'empty') return ["($c IS NULL OR $c='')", []];
    if ($op === 'filled') return ["($c IS NOT NULL AND $c<>'')", []];
    if ($type === 'tags') {
        $o = array_map(fn($s) => "$c LIKE ? ESCAPE '!'", (array) $v);
        return $o ? ['(' . implode(' OR ', $o) . ')', array_map(fn($s) => '%,' . trim(like((string) $s), '%') . ',%', (array) $v)] : ['1=1', []];
    }
    if ($op === 'when') { // named periods, in the person's own time
        [$a, $b] = match ($v) {
            'overdue' => [null, 'now'], 'today' => ['today', 'tomorrow'], 'tomorrow' => ['tomorrow', 'tomorrow +1 day'], 'next7' => ['today', 'today +8 days'],
            'last7' => ['today -7 days', 'tomorrow'], 'last30' => ['today -30 days', 'tomorrow'], 'month' => ['first day of this month 00:00', 'first day of next month 00:00'],
            'lastmonth' => ['first day of last month 00:00', 'first day of this month 00:00'], 'nextmonth' => ['first day of next month 00:00', 'first day of next month 00:00 +1 month'],
            default => fail(L('This filter is not known.')),
        };
        $g = $type === 'date' ? 'local_date' : 'local';
        if ($a === null) return $type === 'date' ? ["$c < ?", [local_date()]] : ["$c < ?", [now()]];
        return ["($c >= ? AND $c < ?)", [$g($a), $g($b)]];
    }
    if (is_array($v)) return $v ? [($op === 'not' ? "($c IS NULL OR $c NOT IN (" . marks($v) . '))' : "$c IN (" . marks($v) . ')'), $v] : ['1=1', []];
    if (in_array($type, ['money', 'int'], true)) $v = is_numeric($v) ? $v + 0 : fail(L('Write a number.'));
    // Own fields live in JSON and have no column type, so numbers are made numbers on both sides.
    [$num, $q] = in_array($type, ['money', 'int', 'bool'], true) && str_starts_with($f, 'x_') ? ["($c+0)", '(?+0)'] : [$c, '?'];
    return match ($op) {
        'is' => ["$num=$q", [$v]], 'not' => ["($num<>$q OR $c IS NULL)", [$v]], 'has' => ["$c LIKE ? ESCAPE '!'", [like((string) $v)]],
        'more' => ["$num>=$q", [$v]], 'less' => ["$num<=$q", [$v]], 'from' => ["$c>=?", [$v]], 'to' => ["$c<=?", [$v]],
        default => fail(L('This filter is not known.')),
    };
}

/** WHERE for a list request: wall + bin + words searched + filters. */
function list_where(string $m, array $in): array
{
    [$w, $p] = wall($m, 'r');
    $w .= empty($in['bin']) ? ' AND r.deleted_at IS NULL' : ' AND r.deleted_at IS NOT NULL';
    $s = trim((string) ($in['q'] ?? ''));
    if ($s !== '') {
        [$sw, $sp] = search_sql($m, $s);
        $w .= " AND $sw";
        $p = [...$p, ...$sp];
    }
    foreach (array_slice((array) ($in['filters'] ?? []), 0, 20) as $x) {
        [$fw, $fp] = filter_sql($m, (array) $x);
        $w .= " AND $fw";
        $p = [...$p, ...$fp];
    }
    if (!empty($in['ids'])) {
        $ids = array_map('intval', array_slice((array) $in['ids'], 0, 5000));
        $w .= ' AND r.id IN (' . marks($ids) . ')';
        $p = [...$p, ...$ids];
    }
    return [$w, $p];
}
function search_sql(string $m, string $s): array
{
    $o = array_map(fn($c) => "r.$c LIKE ? ESCAPE '!'", mod($m)['search']);
    $p = array_fill(0, count($o), like($s));
    $d = phone_key($s);
    if (strlen($d) >= 4 && isset(mod($m)['fields']['phone'])) {
        $o[] = 'r.phone_key LIKE ?';
        $p[] = "%$d%";
    }
    return ['(' . implode(' OR ', $o) . ')', $p];
}

/** Adds the names behind ids, so the screen never shows a bare number. */
function with_names(string $m, array $list): array
{
    $want = [];
    foreach (fields_of($m) as $f => $d) if ($d[1] === 'ref') foreach ($list as $r) if (!empty($r[$f])) $want[$d[2]['ref']][] = (int) $r[$f];
    if ($m === 'activities') foreach ($list as $r) if ($r['module'] && isset(modules()[$r['module']])) $want[$r['module']][] = (int) $r['record_id'];
    $names = [];
    foreach ($want as $t => $ids) {
        $ids = array_values(array_unique($ids));
        $c = $t === 'activities' ? 'subject' : 'name';
        foreach (rows("SELECT id, $c n FROM $t WHERE org_id=? AND id IN (" . marks($ids) . ')', [org_id(), ...$ids]) as $x) $names[$t][$x['id']] = $x['n'];
    }
    foreach ($list as &$r) {
        $own = unjs($r['custom'] ?? null);
        unset($r['custom'], $r['org_id'], $r['phone_key']);
        foreach ($own as $k => $v) $r["x_$k"] = $v;
        foreach (fields_of($m) as $f => $d) {
            if ($d[1] === 'ref' && !empty($r[$f])) $r['names'][$f] = $names[$d[2]['ref']][$r[$f]] ?? '';
            if ($d[1] === 'tags') $r[$f] = array_values(array_filter(explode(',', (string) ($r[$f] ?? ''))));
        }
        if ($m === 'activities' && $r['module']) $r['names']['record_id'] = $names[$r['module']][$r['record_id']] ?? '';
    }
    return $list;
}

function c_list(array $in): array
{
    $m = (string) ($in['module'] ?? '');
    mod($m);
    need($m);
    [$w, $p] = list_where($m, $in);
    $per = max(1, min(200, (int) ($in['per'] ?? 50)));
    $page = max(1, (int) ($in['page'] ?? 1));
    $sort = (string) ($in['sort'] ?? mod($m)['sort']);
    $c = col($m, $sort);
    $dir = ($in['dir'] ?? (in_array($sort, ['created_at', 'score', 'value'], true) ? 'desc' : 'asc')) === 'desc' ? 'DESC' : 'ASC';
    $total = (int) val("SELECT COUNT(*) FROM $m r WHERE $w", $p);
    $list = rows("SELECT r.* FROM $m r WHERE $w ORDER BY ($c IS NULL), $c $dir, r.id DESC LIMIT $per OFFSET " . ($page - 1) * $per, $p);
    $out = ['rows' => with_names($m, $list), 'total' => $total, 'page' => $page, 'per' => $per];
    if (in_array($m, ['leads', 'deals'], true)) $out['sum'] = (float) val("SELECT SUM(r.value) FROM $m r WHERE $w", $p);
    if ($m === 'deals') $out['rows'] = with_risk($out['rows']);
    if (in_array($m, ['leads', 'contacts', 'companies'], true) && $out['rows']) $out['rows'] = with_next($m, $out['rows']);
    return $out;
}

/** The next open activity of each record. */
function with_next(string $m, array $list): array
{
    $ids = array_column($list, 'id');
    $next = [];
    foreach (rows("SELECT record_id, kind, subject, due_at FROM activities WHERE org_id=? AND module=? AND status='open' AND deleted_at IS NULL AND due_at IS NOT NULL AND record_id IN (" . marks($ids) . ') ORDER BY due_at DESC', [org_id(), $m, ...$ids]) as $a) $next[$a['record_id']] = $a;
    foreach ($list as &$r) $r['next'] = $next[$r['id']] ?? null;
    return $list;
}

function c_get(array $in): array
{
    $m = (string) ($in['module'] ?? '');
    $r = rec($m, $in['id'] ?? 0, 'see', !empty($in['bin']));
    $raw = $r;
    $r = with_names($m, [$r])[0];
    if ($m === 'deals') $r = with_risk([$r])[0];
    if (isset(mod($m)['fields']['name'])) $r = with_next($m, [$r])[0];
    $rel = [];
    $link = function (string $t, string $c) use (&$rel, $r) {
        if (!can($t)) return;
        [$w, $p] = wall($t);
        $rel[$t] = with_names($t, rows("SELECT * FROM $t WHERE $w AND deleted_at IS NULL AND $c=? ORDER BY id DESC LIMIT 50", [...$p, $r['id']]));
    };
    if ($m === 'companies') {
        $link('contacts', 'company_id');
        $link('deals', 'company_id');
        [$w, $p] = wall('companies');
        $rel['children'] = rows("SELECT id, name, city FROM companies WHERE $w AND deleted_at IS NULL AND parent_id=? ORDER BY name LIMIT 50", [...$p, $r['id']]);
        $r['health'] = health($raw);
    }
    if ($m === 'contacts') {
        $link('deals', 'contact_id');
        [$w, $p] = wall('contacts');
        $rel['children'] = rows("SELECT id, name, title FROM contacts WHERE $w AND deleted_at IS NULL AND reports_to=? ORDER BY name LIMIT 50", [...$p, $r['id']]);
    }
    if ($m === 'leads') $r['why'] = score_lead($raw)[1];
    $rel['files'] = rows('SELECT f.id, f.name, f.size, f.at, f.user_id FROM files f WHERE f.org_id=? AND f.module=? AND f.record_id=? ORDER BY f.id DESC', [org_id(), $m, $r['id']]);
    return ['row' => $r, 'rel' => $rel];
}

/** Company health out of 100, with the reasons, from facts already in the program. */
function health(array $c): array
{
    $o = org_id();
    $last = val("SELECT MAX(done_at) FROM activities WHERE org_id=? AND status='done' AND deleted_at IS NULL AND ((module='companies' AND record_id=?) OR (module='deals' AND record_id IN (SELECT id FROM deals WHERE org_id=? AND company_id=?)) OR (module='contacts' AND record_id IN (SELECT id FROM contacts WHERE org_id=? AND company_id=?)))", [$o, $c['id'], $o, $c['id'], $o, $c['id']]);
    $d = row("SELECT SUM(CASE WHEN status='won' THEN value ELSE 0 END) won, SUM(CASE WHEN status='open' THEN 1 ELSE 0 END) open_n, SUM(CASE WHEN status='won' THEN 1 ELSE 0 END) won_n FROM deals WHERE org_id=? AND company_id=? AND deleted_at IS NULL", [$o, $c['id']]);
    $days = $last ? intdiv(time() - strtotime($last), 86400) : null;
    $why = [
        [L('Talked to in the last 30 days'), 40, $days !== null && $days <= 30],
        [L('Talked to in the last 90 days'), 15, $days !== null && $days <= 90],
        [L('Has bought before'), 25, $d['won_n'] > 0],
        [L('Has an open deal'), 20, $d['open_n'] > 0],
    ];
    return ['score' => array_sum(array_map(fn($w) => $w[2] ? $w[1] : 0, $why)), 'why' => $why, 'won' => (float) $d['won'], 'last' => $last];
}

/* ---------- writing ---------- */

/** Last ten digits, so +91 98200 11111 and 09820011111 are the same number. */
function phone_key(?string $s): string
{
    return substr(preg_replace('/\D/', '', (string) $s), -10);
}

/** Checks and cleans one value. Returns what goes into the database. */
function clean(string $m, string $f, array $d, mixed $v): mixed
{
    [$label, $type, $x] = $d;
    $bad = fn(string $k, array $vars = []) => fail($k, 422, ['field' => t($label)] + $vars, ['field' => $f]);
    if ($type === 'bool') return in_array($v, [true, 1, '1', 'true', 'yes', 'Yes', 'on'], true) ? 1 : 0;
    if ($type === 'tags') {
        $a = array_values(array_unique(array_filter(array_map(fn($s) => mb_substr(trim(str_replace(',', ' ', (string) $s)), 0, 40), is_array($v) ? $v : explode(',', (string) $v)))));
        return $a ? mb_strlen($s = ',' . implode(',', array_slice($a, 0, 20)) . ',') > 500 ? $bad(L('{field}: too long.')) : $s : null;
    }
    if (is_array($v)) $bad(L('{field}: not right.'));
    $v = is_string($v) ? trim($v) : $v;
    if ($v === '' || $v === null) return !empty($x['req']) ? $bad(L('{field} is needed.')) : null;
    switch ($type) {
        case 'email':
            $v = mb_strtolower((string) $v);
            return filter_var($v, FILTER_VALIDATE_EMAIL) && strlen($v) <= 190 ? $v : $bad(L('This email address is not right.'));
        case 'phone':
            return preg_match('/^[+\d][\d\s().\-\/]{4,30}$/', (string) $v) ? $v : $bad(L('This phone number is not right.'));
        case 'url':
            $v = preg_match('~^https?://~i', (string) $v) ? $v : "https://$v";
            return filter_var($v, FILTER_VALIDATE_URL) && strlen($v) <= 255 ? $v : $bad(L('This web address is not right.'));
        case 'money':
            $v = str_replace([',', ' ', '₹'], '', (string) $v);
            return is_numeric($v) && $v >= 0 && $v < 1e13 ? round((float) $v, 2) : $bad(L('{field}: write a number.'));
        case 'int':
            if (!is_numeric($v)) $bad(L('{field}: write a number.'));
            $v = (int) $v;
            return $v < ($x['min'] ?? -2147483648) || $v > ($x['maxv'] ?? 2147483647) ? $bad(L('{field}: this number is outside the limit.')) : $v;
        case 'date':
            $t = DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $v, 0, 10));
            return $t && $t->format('Y-m-d') === substr((string) $v, 0, 10) ? $t->format('Y-m-d') : $bad(L('{field}: this date is not right.'));
        case 'datetime':
            try {
                $t = new DateTimeImmutable((string) $v, new DateTimeZone('UTC'));
            } catch (Throwable) {
                $bad(L('{field}: this date is not right.'));
            }
            return $t->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        case 'select':
            $o = isset($x['list']) ? array_map('strval', array_keys(lists()[$x['list']])) : ($x['opts'] ?? []);
            return in_array((string) $v, $o, true) ? $v : $bad(L('{field}: choose from the list.'));
        case 'user':
            return val('SELECT id FROM users WHERE id=? AND org_id=?', [(int) $v, org_id()]) ?? $bad(L('{field}: choose from the list.'));
        case 'ref':
            return val("SELECT id FROM {$x['ref']} WHERE id=? AND org_id=? AND deleted_at IS NULL", [(int) $v, org_id()]) ?? $bad(L('{field}: choose from the list.'));
        case 'pipeline':
        case 'stage':
            return val("SELECT id FROM {$type}s WHERE id=? AND org_id=?", [(int) $v, org_id()]) ?? $bad(L('{field}: choose from the list.'));
        case 'module':
            return isset(modules()[$v]) && $v !== 'activities' ? $v : $bad(L('{field}: choose from the list.'));
        case 'link':
            return (int) $v;
        case 'long':
            return mb_strlen((string) $v) <= 20000 ? (string) $v : $bad(L('{field}: too long.'));
        default:
            return mb_strlen((string) $v) <= ($x['max'] ?? 190) ? (string) $v : $bad(L('{field}: too long.'));
    }
}

/** Creates or changes a record. Used by the form, import, web form and convert, so rules live in one place. */
function save_rec(string $m, array $in, ?array $old = null, bool $quiet = false): int
{
    $set = [];
    $own = $old ? unjs($old['custom']) : [];
    $changes = [];
    foreach (fields_of($m) as $f => $d) {
        if (!empty($d[2]['ro'])) continue;
        $given = array_key_exists($f, $in);
        if (!$given && !$old && isset($d[2]['default'])) { $in[$f] = $d[2]['default']; $given = true; }
        if (!$given) {
            if (!$old && !empty($d[2]['req']) && !in_array($d[1], ['pipeline', 'stage'], true)) clean($m, $f, $d, null);
            continue;
        }
        if (in_array($d[1], ['pipeline', 'stage'], true) && !$in[$f]) continue;
        $v = clean($m, $f, $d, $in[$f]);
        if (isset($d[2]['own'])) {
            $k = substr($f, 2);
            if ($old && (string) ($own[$k] ?? '') !== (string) $v) $changes[$f] = [$own[$k] ?? null, $v];
            $own[$k] = $v;
        } else {
            if ($old && (string) $old[$f] !== (string) $v && !(is_numeric($v) && (float) $old[$f] === (float) $v)) $changes[$f] = [$old[$f], $v];
            $set[$f] = $v;
        }
    }
    if (array_key_exists('phone', $set)) $set['phone_key'] = phone_key($set['phone']) ?: null;
    $me = $GLOBALS['ME']['id'] ?? null;
    $set['custom'] = js($own ?: new stdClass());
    $set['updated_at'] = now();
    // A person may hand a record only to somebody they can see, unless they see everything.
    if (!empty($set['owner_id']) && $me && ($old['owner_id'] ?? null) != $set['owner_id'] && scope($m) !== 'all') {
        if (!in_array((int) $set['owner_id'], scope($m) === 'team' ? team_ids() : [(int) $me], true)) fail(L('You can give records only to your own team.'), 403, [], ['field' => 'owner_id']);
    }
    if ($m === 'deals') $set = deal_rules($set, $old);
    if ($m === 'activities') $set = activity_rules($set, $old);
    foreach ([['companies', 'parent_id'], ['contacts', 'reports_to']] as [$t, $c]) {
        if ($m === $t && $old && !empty($set[$c])) {
            for ($i = 0, $up = (int) $set[$c]; $up && $i < 30; $i++) {
                if ($up === (int) $old['id']) fail(L('This would make a circle.'), 422, [], ['field' => $c]);
                $up = (int) val("SELECT $c FROM $t WHERE id=? AND org_id=?", [$up, org_id()]);
            }
        }
    }
    if ($m === 'leads') {
        if ($old && $old['status'] === 'converted') $set['status'] = 'converted';
        elseif (($set['status'] ?? '') === 'converted') fail(L('Use the Convert button to convert a lead.'), 422, [], ['field' => 'status']);
        $set['score'] = score_lead($set + ($old ?? []))[0];
    }
    return tx(function () use ($m, $set, $old, $me, $changes, $quiet) {
        if ($old) {
            $id = (int) $old['id'];
            put($m, $id, $set + ['rev' => $old['rev'] + 1]);
            if ($changes) audit('change', $m, $id, (string) ($set['name'] ?? $set['subject'] ?? $old['name'] ?? $old['subject'] ?? ''), $changes);
        } else {
            if (empty($set['owner_id'])) {
                // The sharing rules may not hand a lead to somebody whose records this person cannot see.
                $to = $m === 'leads' ? (next_owner() ?? $me) : $me;
                $set['owner_id'] = !$me || $to === $me || scope($m) === 'all' || (scope($m) === 'team' && in_array((int) $to, team_ids(), true)) ? $to : $me;
            }
            $id = add($m, $set + ['created_by' => $me, 'created_at' => now()]);
            if ($m === 'deals') add('deal_moves', ['deal_id' => $id, 'to_id' => $set['stage_id'], 'user_id' => $me, 'value' => $set['value'] ?? 0, 'at' => now()]);
            audit('add', $m, $id, (string) ($set['name'] ?? $set['subject'] ?? ''));
        }
        if (!$quiet && !empty($set['owner_id']) && ($old['owner_id'] ?? null) != $set['owner_id']) {
            notify((int) $set['owner_id'], L('{who} gave you: {what}'), ['who' => $GLOBALS['ME']['name'] ?? t('Web form'), 'what' => $set['name'] ?? $set['subject'] ?? ''], "$m/$id");
        }
        return $id;
    });
}

/** Records with the same email or phone. Shows only a name when the person may not open it. */
function twins(string $m, array $in, int $not = 0): array
{
    if (!in_array($m, ['leads', 'contacts', 'companies'], true)) return [];
    $e = mb_strtolower(trim((string) ($in['email'] ?? '')));
    $ph = phone_key((string) ($in['phone'] ?? ''));
    $o = [];
    $p = [];
    if ($e) { $o[] = 'email=?'; $p[] = $e; }
    if (strlen($ph) >= 7) { $o[] = 'phone_key=?'; $p[] = $ph; }
    if ($m === 'companies' && !empty($in['name'])) { $o[] = 'LOWER(name)=?'; $p[] = mb_strtolower(trim((string) $in['name'])); }
    if (!$o) return [];
    $out = [];
    foreach ($m === 'leads' ? ['leads', 'contacts'] : [$m] as $t) {
        foreach (rows("SELECT id, name, email, phone, owner_id FROM $t WHERE org_id=? AND deleted_at IS NULL AND id<>? AND (" . implode(' OR ', $o) . ') LIMIT 5', [org_id(), $t === $m ? $not : 0, ...$p]) as $r) {
            [$w, $wp] = can($t) ? wall($t) : ['1=0', []];
            $see = (bool) val("SELECT id FROM $t WHERE id=? AND $w", [$r['id'], ...$wp]);
            $out[] = $see ? ['module' => $t, 'open' => 1] + $r : ['module' => $t, 'open' => 0, 'id' => 0, 'name' => $r['name'], 'owner_id' => $r['owner_id']];
        }
    }
    return $out;
}

function c_save(array $in): array
{
    $m = (string) ($in['module'] ?? '');
    mod($m);
    $id = (int) ($in['id'] ?? 0);
    $old = $id ? rec($m, $id, 'edit') : null;
    if (!$id) need($m, 'add');
    $d = (array) ($in['data'] ?? []);
    if ($old && isset($in['rev']) && (int) $in['rev'] !== (int) $old['rev']) fail(L('Somebody else changed this record. Open it again to see the new version.'), 409);
    if (empty($in['force'])) {
        $new = $old ? array_filter(['email' => ($d['email'] ?? '') !== ($old['email'] ?? '') ? $d['email'] ?? '' : '', 'phone' => phone_key($d['phone'] ?? '') !== ($old['phone_key'] ?? '') ? $d['phone'] ?? '' : '']) : $d;
        if ($tw = twins($m, $new, $id)) return ['dup' => $tw];
    }
    $id = save_rec($m, $d, $old);
    return ['id' => $id] + c_get(['module' => $m, 'id' => $id]);
}

function c_delete(array $in): array
{
    $m = (string) ($in['module'] ?? '');
    $n = 0;
    foreach (array_slice((array) ($in['ids'] ?? []), 0, 1000) as $id) {
        $r = rec($m, (int) $id, 'delete');
        put($m, (int) $r['id'], ['deleted_at' => now(), 'updated_at' => now()]);
        audit('delete', $m, (int) $r['id'], (string) ($r['name'] ?? $r['subject']));
        $n++;
    }
    return ['done' => $n];
}
function c_restore(array $in): array
{
    $m = (string) ($in['module'] ?? '');
    $n = 0;
    foreach (array_slice((array) ($in['ids'] ?? []), 0, 1000) as $id) {
        $r = rec($m, (int) $id, 'delete', true);
        put($m, (int) $r['id'], ['deleted_at' => null, 'updated_at' => now()]);
        audit('restore', $m, (int) $r['id'], (string) ($r['name'] ?? $r['subject']));
        $n++;
    }
    return ['done' => $n];
}

/** Same change on many records: owner, status, tags. */
function c_bulk(array $in): array
{
    $m = (string) ($in['module'] ?? '');
    $set = array_intersect_key((array) ($in['set'] ?? []), array_flip(['owner_id', 'status', 'source', 'kind', 'priority', 'industry']));
    $tags = array_filter((array) ($in['tags'] ?? []));
    if (!$set && !$tags) fail(L('Choose what to change.'));
    $n = 0;
    tx(function () use ($in, $m, $set, $tags, &$n) {
        foreach (array_slice((array) ($in['ids'] ?? []), 0, 1000) as $id) {
            $r = rec($m, (int) $id, 'edit');
            $d = $set;
            if ($tags) $d['tags'] = array_merge(explode(',', (string) $r['tags']), $tags);
            save_rec($m, $d, $r, true);
            $n++;
        }
        if (!empty($set['owner_id'])) notify((int) $set['owner_id'], L('{who} gave you {n} records'), ['who' => $GLOBALS['ME']['name'], 'n' => $n], $m);
    });
    return ['done' => $n];
}

/* ---------- timeline, notes, files ---------- */

function c_timeline(array $in): array
{
    $m = (string) ($in['module'] ?? '');
    $id = (int) rec($m, $in['id'] ?? 0)['id'];
    $o = org_id();
    $out = [];
    foreach (rows('SELECT id, user_id, body, pinned, at FROM notes WHERE org_id=? AND module=? AND record_id=? ORDER BY id DESC LIMIT 200', [$o, $m, $id]) as $r) $out[] = ['t' => 'note'] + $r;
    foreach (rows('SELECT id, user_id, name, size, at FROM files WHERE org_id=? AND module=? AND record_id=? ORDER BY id DESC LIMIT 100', [$o, $m, $id]) as $r) $out[] = ['t' => 'file'] + $r;
    foreach (rows('SELECT id, user_id, act, changes, at FROM audit WHERE org_id=? AND module=? AND record_id=? ORDER BY id DESC LIMIT 200', [$o, $m, $id]) as $r) $out[] = ['t' => 'log', 'changes' => unjs($r['changes'])] + $r;
    if ($m === 'deals') foreach (rows('SELECT id, user_id, from_id, to_id, at FROM deal_moves WHERE org_id=? AND deal_id=? AND from_id IS NOT NULL ORDER BY id DESC LIMIT 100', [$o, $id]) as $r) $out[] = ['t' => 'move'] + $r;
    $open = [];
    if (can('activities')) {
        [$w, $p] = wall('activities');
        $w .= ' AND deleted_at IS NULL';
        $on = [['(module=? AND record_id=?)'], [$m, $id]];
        if ($m === 'companies') $on = [['(module=? AND record_id=?)', "(module='deals' AND record_id IN (SELECT id FROM deals WHERE org_id=? AND company_id=?))", "(module='contacts' AND record_id IN (SELECT id FROM contacts WHERE org_id=? AND company_id=?))"], [$m, $id, $o, $id, $o, $id]];
        foreach (with_names('activities', rows("SELECT * FROM activities WHERE $w AND (" . implode(' OR ', $on[0]) . ') ORDER BY due_at LIMIT 300', [...$p, ...$on[1]])) as $r) {
            if ($r['status'] === 'open') $open[] = $r;
            else $out[] = ['t' => 'done', 'at' => $r['done_at'], 'user_id' => $r['owner_id']] + $r;
        }
    }
    usort($out, fn($a, $b) => [$b['pinned'] ?? 0, $b['at'], $b['id']] <=> [$a['pinned'] ?? 0, $a['at'], $a['id']]);
    return ['open' => $open, 'past' => $out];
}
function c_note_save(array $in): array
{
    $m = (string) ($in['module'] ?? '');
    $r = rec($m, $in['record_id'] ?? 0, 'edit');
    $b = trim((string) ($in['body'] ?? ''));
    if ($b === '' || mb_strlen($b) > 20000) fail(L('Write the note first.'));
    if (!empty($in['id'])) {
        $n = own_line('notes', $in['id'], $m, (int) $r['id']);
        put('notes', (int) $n['id'], ['body' => $b, 'pinned' => empty($in['pinned']) ? 0 : 1]);
        return ['id' => (int) $n['id']];
    }
    put($m, (int) $r['id'], ['updated_at' => now()]);
    return ['id' => add('notes', ['module' => $m, 'record_id' => $r['id'], 'user_id' => $GLOBALS['ME']['id'], 'body' => $b, 'pinned' => empty($in['pinned']) ? 0 : 1, 'at' => now()])];
}
/** A note or file: its writer may change it, and so may anybody with the delete right. */
function own_line(string $t, int|string $id, string $m, int $rid): array
{
    $n = find($t, $id);
    if (!$n || $n['module'] !== $m || (int) $n['record_id'] !== $rid) fail(L('This record is not there, or you may not see it.'), 404);
    if ($n['user_id'] != $GLOBALS['ME']['id'] && !can($m, 'delete')) fail(L('You do not have the right to do this.'), 403);
    return $n;
}
function c_note_delete(array $in): array
{
    $m = (string) ($in['module'] ?? '');
    $r = rec($m, $in['record_id'] ?? 0, 'edit');
    drop('notes', (int) own_line('notes', (int) ($in['id'] ?? 0), $m, (int) $r['id'])['id']);
    audit('note_deleted', $m, (int) $r['id'], (string) ($r['name'] ?? $r['subject']));
    return [];
}

const FILE_TYPES = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'heic', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'csv', 'txt', 'zip', 'mp3', 'm4a', 'wav', 'mp4', 'odt', 'ods'];

function c_file_add(array $in): array
{
    if (cfg('demo')) fail(L('This is switched off in the demo.'), 403);
    $m = (string) ($_POST['module'] ?? '');
    $r = rec($m, $_POST['record_id'] ?? 0, 'edit');
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) fail(L('The file did not arrive. It may be too big.'));
    if ($f['size'] > 20 * 1048576) fail(L('A file can be up to 20 MB.'));
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, FILE_TYPES, true)) fail(L('This kind of file is not allowed.'));
    $dir = 'files/' . org_id() . '/' . gmdate('Ym');
    if (!is_dir(STORE . "/$dir")) mkdir(STORE . "/$dir", 0700, true);
    $path = "$dir/" . bin2hex(random_bytes(16));
    if (!move_uploaded_file($f['tmp_name'], STORE . "/$path")) fail(L('The file could not be saved.'), 500);
    $id = add('files', ['module' => $m, 'record_id' => $r['id'], 'user_id' => $GLOBALS['ME']['id'], 'name' => mb_substr(basename($f['name']), 0, 190), 'path' => $path, 'mime' => (string) mime_content_type(STORE . "/$path"), 'size' => $f['size'], 'at' => now()]);
    return ['id' => $id];
}
function c_file_delete(array $in): array
{
    $f = find('files', $in['id'] ?? 0) ?? fail(L('This record is not there, or you may not see it.'), 404);
    $r = rec($f['module'], $f['record_id'], 'edit');
    own_line('files', $f['id'], $f['module'], (int) $r['id']);
    drop('files', (int) $f['id']);
    @unlink(STORE . '/' . $f['path']);
    audit('file_deleted', $f['module'], (int) $r['id'], $f['name']);
    return [];
}
/** GET /api/file?id= : always a download, never shown inside the page. */
function g_file(): never
{
    $f = find('files', $_GET['id'] ?? 0) ?? fail(L('This record is not there, or you may not see it.'), 404);
    rec($f['module'], $f['record_id']);
    audit('file_opened', $f['module'], (int) $f['record_id'], $f['name']);
    send_file(STORE . '/' . $f['path'], $f['name']);
}
function send_file(string $path, string $name, bool $temp = false): never
{
    if (!is_file($path)) fail(L('The file is missing on the server.'), 404);
    header('Content-Type: application/octet-stream');
    header('Content-Length: ' . filesize($path));
    header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($name));
    header('Cache-Control: private, no-store');
    readfile($path);
    if ($temp) unlink($path);
    exit;
}

/* ---------- search ---------- */

function c_search(array $in): array
{
    $s = trim((string) ($in['q'] ?? ''));
    if (mb_strlen($s) < 2) return ['found' => []];
    $out = [];
    foreach (modules() as $m => $d) {
        if (!can($m)) continue;
        [$w, $p] = wall($m, 'r');
        [$sw, $sp] = search_sql($m, $s);
        $n = $m === 'activities' ? 'subject' : 'name';
        $sub = ['leads' => 'company', 'contacts' => 'title', 'companies' => 'city', 'deals' => 'status', 'activities' => 'kind'][$m];
        foreach (rows("SELECT r.id, r.$n name, r.$sub sub FROM $m r WHERE $w AND r.deleted_at IS NULL AND $sw ORDER BY (CASE WHEN r.$n LIKE ? ESCAPE '!' THEN 0 ELSE 1 END), r.updated_at DESC LIMIT 6", [...$p, ...$sp, substr(like($s), 1)]) as $r) $out[] = ['module' => $m] + $r;
    }
    return ['found' => $out];
}

/** Short list for a "choose a company / contact" box. */
function c_pick(array $in): array
{
    $m = (string) ($in['module'] ?? '');
    if (!in_array($m, ['leads', 'contacts', 'companies', 'deals'], true)) fail(L('This page does not exist.'), 404);
    need($m);
    [$w, $p] = wall($m, 'r');
    $s = trim((string) ($in['q'] ?? ''));
    if ($s !== '') { [$sw, $sp] = search_sql($m, $s); $w .= " AND $sw"; $p = [...$p, ...$sp]; }
    if ($m === 'contacts' && !empty($in['company_id'])) { $w .= ' AND r.company_id=?'; $p[] = (int) $in['company_id']; }
    return ['rows' => rows("SELECT r.id, r.name FROM $m r WHERE $w AND r.deleted_at IS NULL ORDER BY r.updated_at DESC LIMIT 12", $p)];
}

/* ---------- saved views ---------- */

function c_view_save(array $in): array
{
    $m = (string) ($in['module'] ?? '');
    need($m);
    $n = trim((string) ($in['name'] ?? ''));
    if ($n === '' || mb_strlen($n) > 80) fail(L('Give the view a name.'));
    $c = array_intersect_key((array) ($in['conf'] ?? []), array_flip(['filters', 'sort', 'dir', 'cols', 'q']));
    if (strlen(js($c)) > 8000) fail(L('This view is too big.'));
    foreach ((array) ($c['filters'] ?? []) as $x) filter_sql($m, (array) $x);
    return ['id' => add('saved_views', ['user_id' => $GLOBALS['ME']['id'], 'module' => $m, 'name' => $n, 'shared' => empty($in['shared']) ? 0 : 1, 'conf' => js($c)])];
}
function c_view_delete(array $in): array
{
    $v = find('saved_views', $in['id'] ?? 0);
    if (!$v || ($v['user_id'] != $GLOBALS['ME']['id'] && !can('settings', 'edit'))) fail(L('You do not have the right to do this.'), 403);
    drop('saved_views', (int) $v['id']);
    return [];
}

/* ---------- phone app: safe repeats and changes since the last visit ---------- */

const ONCE_API = ['save', 'note_save', 'activity_done', 'deal_move', 'delete', 'restore', 'bulk', 'lead_convert', 'file_add'];

/** A write sent twice with the same X-Request-Id runs once; the second call gets the first answer. Only finished writes are remembered, for 30 days. */
function once(string $name, string $rid, callable $run): array
{
    $me = (int) $GLOBALS['ME']['id'];
    $was = fn() => ($a = val('SELECT answer FROM done_calls WHERE user_id=? AND rid=? AND name=?', [$me, $rid, $name])) ? unjs($a) + ['again' => 1] : null;
    if ($r = $was()) return $r;
    try {
        return tx(function () use ($name, $rid, $run, $me) {
            $id = ins('done_calls', ['user_id' => $me, 'rid' => $rid, 'name' => $name, 'at' => now()]); // a second copy of the call waits here
            $r = $run();
            if (isset($r['dup'])) q('DELETE FROM done_calls WHERE id=?', [$id]); // nothing was saved: the person has to decide first
            else upd('done_calls', ['answer' => js($r)], 'id=?', [$id]);
            return $r;
        });
    } catch (PDOException $e) {
        if (str_starts_with((string) $e->getCode(), '23') && ($r = $was())) return $r;
        throw $e;
    }
}

/** Everything that changed since the cursor, in pages. Rows look like those of `list`; `gone` = deleted or no longer visible. */
function c_changes(array $in): array
{
    $mods = array_values(array_filter(['companies', 'contacts', 'leads', 'deals', 'activities'], fn($m) => can($m)));
    $sig = substr(hash('sha256', js([perms(), $GLOBALS['ME']['id'], array_map(fn($m) => scope($m) === 'team' ? team_ids() : 0, $mods), $mods])), 0, 16);
    $c = unjs((string) base64_decode(strtr((string) ($in['since'] ?? ''), '-_', '+/'), true) ?: null);
    $reset = $c && ($c['s'] ?? '') !== $sig;
    if (!$c || $reset) $c = ['s' => $sig, 't' => now(), 'p' => []]; // t: when the first full read began
    $per = max(1, min(500, (int) ($in['per'] ?? 200)));
    $left = $per;
    $rows = $gone = [];
    $more = false;
    foreach ($mods as $m) {
        $rows[$m] = $gone[$m] = [];
        [$u, $i] = [(string) ($c['p'][$m][0] ?? ''), (int) ($c['p'][$m][1] ?? 0)];
        if ($left < 1) { $more = true; continue; }
        [$w, $p] = wall($m, 'r');
        $see = "(r.deleted_at IS NULL AND $w)";
        // During the first full read, records the phone never had are left out instead of being listed as gone.
        $first = $c['t'] !== '';
        $list = rows("SELECT r.*, CASE WHEN $see THEN 1 ELSE 0 END seen FROM $m r WHERE r.org_id=?" . ($u !== '' ? ' AND (r.updated_at>? OR (r.updated_at=? AND r.id>?))' : '')
            . ($first ? " AND ($see OR r.updated_at>=?)" : '') . " ORDER BY r.updated_at, r.id LIMIT $left", [...$p, org_id(), ...($u !== '' ? [$u, $u, $i] : []), ...($first ? [...$p, $c['t']] : [])]);
        $full = count($list) === $left;
        $left -= count($list);
        if ($list) $c['p'][$m] = [end($list)['updated_at'], (int) end($list)['id']];
        if ($full) $more = true;
        elseif (($c['p'][$m][0] ?? '') > ($back = now(-60))) $c['p'][$m] = [$back, 0]; // the last minute is read again, for writes that were still under way
        $ok = [];
        foreach ($list as $r) {
            if (!$r['seen']) { $gone[$m][] = (int) $r['id']; continue; }
            unset($r['seen']);
            $ok[] = $r;
        }
        $ok = with_names($m, $ok);
        if ($m === 'deals' && $ok) $ok = with_risk($ok);
        if (in_array($m, ['leads', 'contacts', 'companies'], true) && $ok) $ok = with_next($m, $ok);
        $rows[$m] = $ok;
    }
    if (!$more) $c['t'] = '';
    return ['rows' => $rows, 'gone' => $gone, 'cursor' => rtrim(strtr(base64_encode(js($c)), '+/', '-_'), '='), 'more' => $more, 'reset' => $reset ? 1 : 0];
}
