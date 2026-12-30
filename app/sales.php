<?php
/* Leads, deals, activities and the numbers made from them. */
declare(strict_types=1);

/* ---------- lead score ---------- */

function default_scoring(): array
{
    return [
        ['f' => 'phone', 'op' => 'filled', 'v' => '', 'pts' => 15], ['f' => 'email', 'op' => 'filled', 'v' => '', 'pts' => 10],
        ['f' => 'company', 'op' => 'filled', 'v' => '', 'pts' => 10], ['f' => 'interest', 'op' => 'filled', 'v' => '', 'pts' => 10],
        ['f' => 'value', 'op' => 'filled', 'v' => '', 'pts' => 15], ['f' => 'source', 'op' => 'is', 'v' => 'referral', 'pts' => 20],
        ['f' => 'source', 'op' => 'is', 'v' => 'website', 'pts' => 10], ['f' => 'status', 'op' => 'is', 'v' => 'qualified', 'pts' => 20],
        ['f' => 'no_call', 'op' => 'is', 'v' => '1', 'pts' => -15],
    ];
}
/** [score 0-100, the rules that counted]. Plain points set by the customer, not a guess. */
function score_lead(array $r): array
{
    $why = [];
    foreach (org_set('scoring', []) as $x) {
        $v = str_starts_with($x['f'], 'x_') ? (unjs(is_string($r['custom'] ?? null) ? $r['custom'] : null)[substr($x['f'], 2)] ?? '') : ($r[$x['f']] ?? '');
        $hit = match ($x['op']) {
            'filled' => !in_array($v, ['', null, 0, '0', '0.00'], true), 'empty' => in_array($v, ['', null], true), 'is' => (string) $v === (string) $x['v'],
            'has' => $x['v'] !== '' && mb_stripos((string) $v, (string) $x['v']) !== false, 'more' => is_numeric($v) && $v >= (float) $x['v'], default => false,
        };
        if ($hit) $why[] = $x;
    }
    return [max(0, min(100, array_sum(array_column($why, 'pts')))), $why];
}
function org_set(string $k, mixed $d = null): mixed
{
    return unjs($GLOBALS['ORG']['settings'] ?? null)[$k] ?? $d;
}
function save_org_set(array $set): void
{
    $s = $set + unjs(val('SELECT settings FROM orgs WHERE id=?', [org_id()]));
    upd('orgs', ['settings' => js($s)], 'id=?', [org_id()]);
    $GLOBALS['ORG'] = row('SELECT * FROM orgs WHERE id=?', [org_id()]);
}

/** Who gets the next lead that has no owner. Null: sharing is off. */
function next_owner(): ?int
{
    $a = org_set('assign', []);
    $ids = array_map('intval', $a['users'] ?? []);
    if (empty($a['mode']) || $a['mode'] === 'off' || !$ids) return null;
    $ids = array_map('intval', array_column(rows('SELECT id FROM users WHERE org_id=? AND active=1 AND id IN (' . marks($ids) . ') ORDER BY id', [org_id(), ...$ids]), 'id'));
    if (!$ids) return null;
    if ($a['mode'] === 'light') { // the person with the fewest open leads
        $n = array_fill_keys($ids, 0);
        foreach (rows("SELECT owner_id, COUNT(*) n FROM leads WHERE org_id=? AND deleted_at IS NULL AND status IN ('new','working') AND owner_id IN (" . marks($ids) . ') GROUP BY owner_id', [org_id(), ...$ids]) as $r) $n[$r['owner_id']] = (int) $r['n'];
        asort($n);
        return array_key_first($n);
    }
    // Turn by turn: after whoever got the last shared lead.
    $last = (int) org_set('assign_last', 0);
    $next = current(array_filter($ids, fn($i) => $i > $last)) ?: $ids[0];
    save_org_set(['assign_last' => $next]);
    return $next;
}

/* ---------- convert ---------- */

function c_lead_convert(array $in): array
{
    $l = rec('leads', $in['id'] ?? 0, 'edit');
    if ($l['status'] === 'converted') fail(L('This lead is already converted.'));
    need('contacts', 'add');
    $deal = !empty($in['deal']) ? (array) $in['deal'] : null;
    if ($deal) need('deals', 'add');
    return tx(function () use ($l, $in, $deal) {
        $own = ['owner_id' => $l['owner_id']];
        $co = !empty($in['company_id']) ? (int) rec('companies', $in['company_id'])['id'] : 0;
        if (!$co && trim((string) $l['company']) !== '') {
            [$w, $p] = wall('companies');
            $co = (int) val("SELECT id FROM companies WHERE $w AND deleted_at IS NULL AND LOWER(name)=?", [...$p, mb_strtolower($l['company'])]);
            if (!$co) {
                need('companies', 'add');
                $co = save_rec('companies', array_intersect_key($l, array_flip(['industry', 'website', 'city', 'state', 'country'])) + ['name' => $l['company']] + $own, null, true);
            }
        }
        $ct = !empty($in['contact_id']) ? (int) rec('contacts', $in['contact_id'])['id']
            : save_rec('contacts', array_intersect_key($l, array_flip(['name', 'title', 'email', 'phone', 'source', 'city', 'state', 'country', 'tags', 'no_email', 'no_call', 'about'])) + ['company_id' => $co ?: null] + $own, null, true);
        $dl = 0;
        if ($deal) {
            $dl = save_rec('deals', ['name' => $deal['name'] ?? '', 'value' => $deal['value'] ?? $l['value'], 'pipeline_id' => $deal['pipeline_id'] ?? null, 'close_date' => $deal['close_date'] ?? null,
                'company_id' => $co ?: null, 'contact_id' => $ct, 'source' => $l['source']] + $own, null, true);
            put('deals', $dl, ['lead_id' => $l['id']]);
        }
        // The history moves along with the person.
        foreach (['notes', 'files', 'activities'] as $t) upd($t, ['module' => 'contacts', 'record_id' => $ct], "org_id=? AND module='leads' AND record_id=?", [org_id(), $l['id']]);
        put('leads', (int) $l['id'], ['status' => 'converted', 'converted_at' => now(), 'updated_at' => now(), 'contact_id' => $ct, 'company_id' => $co ?: null, 'deal_id' => $dl ?: null, 'rev' => $l['rev'] + 1]);
        audit('convert', 'leads', (int) $l['id'], $l['name']);
        return ['contact_id' => $ct, 'company_id' => $co, 'deal_id' => $dl];
    });
}

/* ---------- deals ---------- */

function pipes(): array
{
    $s = rows('SELECT id, pipeline_id, name, kind, chance, rot_days, pos FROM stages WHERE org_id=? ORDER BY pos, id', [org_id()]);
    $p = rows('SELECT id, name, pos FROM pipelines WHERE org_id=? ORDER BY pos, id', [org_id()]);
    foreach ($p as &$x) $x['stages'] = array_values(array_filter($s, fn($y) => $y['pipeline_id'] == $x['id']));
    return $p;
}

/** Keeps pipeline, stage, status and chance in step with each other. */
function deal_rules(array $set, ?array $old): array
{
    if ($old && isset($set['stage_id']) && $set['stage_id'] != $old['stage_id']) fail(L('Move the deal on the board to change its stage.'), 422, [], ['field' => 'stage_id']);
    if ($old) { unset($set['pipeline_id'], $set['stage_id']); if ($old['status'] !== 'open') unset($set['chance']); return $set; }
    if (!empty($set['stage_id'])) {
        $st = find('stages', $set['stage_id']);
        $set['pipeline_id'] = $st['pipeline_id'];
    } else {
        $pl = $set['pipeline_id'] ?? val('SELECT id FROM pipelines WHERE org_id=? ORDER BY pos, id LIMIT 1', [org_id()]);
        $st = row("SELECT * FROM stages WHERE org_id=? AND pipeline_id=? AND kind='open' ORDER BY pos, id LIMIT 1", [org_id(), $pl]) ?? fail(L('This pipeline has no stages.'));
        $set['pipeline_id'] = $pl;
        $set['stage_id'] = $st['id'];
    }
    if ($st['kind'] !== 'open') fail(L('A new deal starts in an open stage.'), 422, [], ['field' => 'stage_id']);
    $set['value'] ??= 0;
    $set['chance'] ??= $st['chance'];
    return $set + ['status' => 'open', 'stage_since' => now()];
}

/** Adds the reasons why an open deal needs attention. Facts only. */
function with_risk(array $list): array
{
    if (!$list) return [];
    $ids = array_column($list, 'id');
    $act = [];
    foreach (rows("SELECT record_id, MIN(CASE WHEN status='open' THEN due_at END) next_at, MAX(done_at) last_at FROM activities WHERE org_id=? AND module='deals' AND deleted_at IS NULL AND record_id IN (" . marks($ids) . ') GROUP BY record_id', [org_id(), ...$ids]) as $a) $act[$a['record_id']] = $a;
    $rot = array_column(rows('SELECT id, rot_days FROM stages WHERE org_id=?', [org_id()]), 'rot_days', 'id');
    foreach ($list as &$r) {
        $a = $act[$r['id']] ?? [];
        $r['days'] = intdiv(max(0, time() - strtotime($r['stage_since'] ?? $r['created_at'])), 86400);
        $r['next_at'] = $a['next_at'] ?? null;
        $r['risk'] = [];
        if ($r['status'] !== 'open') continue;
        if ($r['close_date'] && $r['close_date'] < local_date()) $r['risk'][] = L('Close date has passed');
        if (($rot[$r['stage_id']] ?? 0) && $r['days'] > $rot[$r['stage_id']]) $r['risk'][] = L('Too long in this stage');
        if (!$r['next_at']) $r['risk'][] = L('No next step planned');
        elseif ($r['next_at'] < now()) $r['risk'][] = L('Next step is late');
    }
    return $list;
}

function c_board(array $in): array
{
    need('deals');
    $pl = find('pipelines', $in['pipeline_id'] ?? 0) ?? row('SELECT * FROM pipelines WHERE org_id=? ORDER BY pos, id LIMIT 1', [org_id()]);
    [$w, $p] = list_where('deals', ['q' => $in['q'] ?? '', 'filters' => $in['filters'] ?? []]);
    $w .= ' AND r.pipeline_id=?';
    $p[] = $pl['id'];
    // Closed deals: only the last 30 days on the board.
    $w .= " AND (r.status='open' OR r.closed_at>=?)";
    $p[] = now(-30 * 86400);
    $out = [];
    $sum = [];
    foreach (rows("SELECT r.stage_id, COUNT(*) n, SUM(r.value) v, SUM(r.value*r.chance/100) w FROM deals r WHERE $w GROUP BY r.stage_id", $p) as $r) $sum[$r['stage_id']] = ['n' => (int) $r['n'], 'value' => (float) $r['v'], 'weighted' => (float) $r['w']];
    foreach (rows('SELECT id FROM stages WHERE org_id=? AND pipeline_id=? ORDER BY pos, id', [org_id(), $pl['id']]) as $s) {
        $d = rows("SELECT r.* FROM deals r WHERE $w AND r.stage_id=? ORDER BY (r.close_date IS NULL), r.close_date, r.id LIMIT 100", [...$p, $s['id']]);
        $out[] = ['id' => (int) $s['id'], 'deals' => with_risk(with_names('deals', $d))] + ($sum[$s['id']] ?? ['n' => 0, 'value' => 0, 'weighted' => 0]);
    }
    return ['pipeline_id' => (int) $pl['id'], 'stages' => $out];
}

function c_deal_move(array $in): array
{
    $d = rec('deals', $in['id'] ?? 0, 'edit');
    $s = find('stages', $in['stage_id'] ?? 0) ?? fail(L('This stage is not there.'));
    if ($s['id'] == $d['stage_id']) return ['id' => (int) $d['id']];
    $set = ['stage_id' => $s['id'], 'pipeline_id' => $s['pipeline_id'], 'status' => $s['kind'], 'chance' => $s['chance'], 'stage_since' => now(), 'updated_at' => now(), 'rev' => $d['rev'] + 1, 'closed_at' => null, 'lost_reason' => null];
    if ($s['kind'] !== 'open') $set['closed_at'] = now();
    if ($s['kind'] === 'won' && (float) $d['value'] <= 0 && !isset($in['value'])) fail(L('Write the value of the deal first.'), 422, [], ['field' => 'value']);
    if (isset($in['value'])) $set['value'] = clean('deals', 'value', mod('deals')['fields']['value'], $in['value']) ?? 0;
    if ($s['kind'] === 'lost') {
        $set['lost_reason'] = clean('deals', 'lost_reason', [L('Lost because'), 'select', ['list' => 'lost_reason', 'req' => 1]], $in['lost_reason'] ?? '');
        if (!empty($in['competitor'])) $set['competitor'] = clean('deals', 'competitor', mod('deals')['fields']['competitor'], $in['competitor']);
    }
    tx(function () use ($d, $s, $set) {
        put('deals', (int) $d['id'], $set);
        add('deal_moves', ['deal_id' => $d['id'], 'from_id' => $d['stage_id'], 'to_id' => $s['id'], 'user_id' => $GLOBALS['ME']['id'], 'value' => $set['value'] ?? $d['value'], 'at' => now()]);
        if ($s['kind'] === 'won' && $d['company_id']) upd('companies', ['kind' => 'customer', 'updated_at' => now()], "id=? AND org_id=? AND (kind='prospect' OR kind IS NULL)", [$d['company_id'], org_id()]);
        audit($s['kind'] === 'open' ? 'move' : $s['kind'], 'deals', (int) $d['id'], $d['name'], ['stage' => [val('SELECT name FROM stages WHERE id=? AND org_id=?', [$d['stage_id'], org_id()]), $s['name']]]);
    });
    if ($s['kind'] === 'won' && $d['owner_id']) notify((int) $d['owner_id'], L('Deal won: {what}'), ['what' => $d['name']], "deals/{$d['id']}");
    return ['id' => (int) $d['id']];
}

/* ---------- activities ---------- */

function activity_rules(array $set, ?array $old): array
{
    $m = array_key_exists('module', $set) ? $set['module'] : ($old['module'] ?? null);
    $id = array_key_exists('record_id', $set) ? $set['record_id'] : ($old['record_id'] ?? null);
    if ($m && $id) { if (isset($GLOBALS['ME']) && ($m !== ($old['module'] ?? '') || $id != ($old['record_id'] ?? 0))) rec($m, $id); }
    else { $set['module'] = null; $set['record_id'] = null; }
    $due = array_key_exists('due_at', $set) ? $set['due_at'] : ($old['due_at'] ?? null);
    $end = array_key_exists('end_at', $set) ? $set['end_at'] : ($old['end_at'] ?? null);
    if ($due && $end && $end < $due) fail(L('The end is before the start.'), 422, [], ['field' => 'end_at']);
    if (($set['recur'] ?? null) && !$due) fail(L('A repeating activity needs a date.'), 422, [], ['field' => 'due_at']);
    if ($old && $due !== $old['due_at']) $set['reminded'] = 0;
    return $set;
}

function c_activity_done(array $in): array
{
    $a = rec('activities', $in['id'] ?? 0, 'edit');
    if (!empty($in['undo'])) {
        put('activities', (int) $a['id'], ['status' => 'open', 'done_at' => null, 'updated_at' => now(), 'rev' => $a['rev'] + 1]);
        return ['id' => (int) $a['id']];
    }
    if ($a['status'] === 'done') return ['id' => (int) $a['id']];
    return tx(function () use ($a, $in) {
        $out = mb_substr(trim((string) ($in['outcome'] ?? '')), 0, 20000);
        put('activities', (int) $a['id'], ['status' => 'done', 'done_at' => now(), 'outcome' => $out ?: null, 'updated_at' => now(), 'rev' => $a['rev'] + 1]);
        audit('done', 'activities', (int) $a['id'], $a['subject']);
        if ($a['module'] === 'leads') upd('leads', ['status' => 'working', 'updated_at' => now()], "id=? AND org_id=? AND status='new'", [$a['record_id'], org_id()]);
        $next = null;
        if ($a['recur'] && $a['due_at']) {
            $step = ['daily' => '+1 day', 'weekly' => '+1 week', 'monthly' => '+1 month'][$a['recur']];
            $due = new DateTimeImmutable($a['due_at'], new DateTimeZone('UTC'));
            $len = $a['end_at'] ? strtotime($a['end_at']) - $due->getTimestamp() : null;
            $n = $due->setTimezone(tz());
            $day = (int) $n->format('j');
            do { // keep the wall-clock time; a 31st falls on the last day of a short month
                if ($a['recur'] === 'monthly') { $f = $n->modify('first day of next month'); $n = $f->setDate((int) $f->format('Y'), (int) $f->format('n'), min($day, (int) $f->format('t'))); }
                else $n = $n->modify($step);
            } while ($n->getTimestamp() < time());
            $u = $n->setTimezone(new DateTimeZone('UTC'));
            $copy = array_diff_key($a, array_flip(['id', 'org_id', 'outcome', 'done_at', 'status', 'reminded', 'rev']));
            $next = add('activities', ['due_at' => $u->format('Y-m-d H:i:s'), 'end_at' => $len !== null ? gmdate('Y-m-d H:i:s', $u->getTimestamp() + $len) : null, 'created_at' => now(), 'updated_at' => now()] + $copy);
        }
        return ['id' => (int) $a['id'], 'next' => $next];
    });
}

function c_calendar(array $in): array
{
    need('activities');
    [$w, $p] = wall('activities', 'r');
    $dt = [L('Due'), 'datetime', ['req' => 1]];
    $from = clean('activities', 'due_at', $dt, $in['from'] ?? '');
    $to = clean('activities', 'due_at', $dt, $in['to'] ?? '');
    if (!empty($in['owner_id'])) { $w .= ' AND r.owner_id=?'; $p[] = (int) $in['owner_id']; }
    return ['rows' => with_names('activities', rows("SELECT r.* FROM activities r WHERE $w AND r.deleted_at IS NULL AND r.due_at>=? AND r.due_at<? ORDER BY r.due_at LIMIT 1000", [...$p, $from, $to]))];
}

/* ---------- dashboard ---------- */

/** [from, to, from of the period before] in UTC for a named range. */
function span(string $r): array
{
    [$a, $b, $c] = match ($r) {
        'week' => ['monday this week', 'monday next week', 'monday last week'],
        'quarter' => (function () {
            $n = new DateTimeImmutable('now', tz());
            $q = intdiv((int) $n->format('n') - 1, 3) * 3 + 1;
            $s = $n->setDate((int) $n->format('Y'), $q, 1)->setTime(0, 0);
            return [$s->format('Y-m-d'), $s->modify('+3 months')->format('Y-m-d'), $s->modify('-3 months')->format('Y-m-d')];
        })(),
        'year' => ['first day of january this year 00:00', 'first day of january next year 00:00', 'first day of january last year 00:00'],
        default => ['first day of this month 00:00', 'first day of next month 00:00', 'first day of last month 00:00'],
    };
    return [local($a), local($b), local($c)];
}
function month_of(string $utc): string
{
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(tz())->format('Y-m');
}

function c_dashboard(array $in): array
{
    [$from, $to, $prev] = span((string) ($in['range'] ?? 'month'));
    $elapsed = max(0, min(time(), strtotime($to)) - strtotime($from));
    $prevTo = gmdate('Y-m-d H:i:s', min(strtotime($prev) + $elapsed, strtotime($from))); // same number of days, so the comparison is fair
    $me = (int) $GLOBALS['ME']['id'];
    $out = ['range' => ['from' => $from, 'to' => $to], 'tiles' => []];

    if (can('activities')) {
        [$w, $p] = wall('activities', 'r');
        $out['desk'] = with_names('activities', rows("SELECT r.* FROM activities r WHERE $w AND r.owner_id=? AND r.deleted_at IS NULL AND r.status='open' AND r.due_at<? ORDER BY r.due_at LIMIT 40", [...$p, $me, local('tomorrow')]));
        $out['tiles']['late'] = ['now' => (int) val("SELECT COUNT(*) FROM activities r WHERE $w AND r.deleted_at IS NULL AND r.status='open' AND r.due_at<?", [...$p, now()])];
    }
    if (can('leads')) {
        [$w, $p] = wall('leads', 'r');
        $w .= ' AND r.deleted_at IS NULL';
        $n = fn($c, $a, $b) => (int) val("SELECT COUNT(*) FROM leads r WHERE $w AND r.$c>=? AND r.$c<?", [...$p, $a, $b]);
        $out['tiles']['leads'] = ['now' => $n('created_at', $from, $to), 'was' => $n('created_at', $prev, $prevTo)];
        $conv = fn($a, $b) => ($all = $n('created_at', $a, $b)) ? round(100 * (int) val("SELECT COUNT(*) FROM leads r WHERE $w AND r.created_at>=? AND r.created_at<? AND r.status='converted'", [...$p, $a, $b]) / $all, 1) : null;
        $out['tiles']['rate'] = ['now' => $conv($from, $to), 'was' => $conv($prev, $prevTo)];
        $out['fresh'] = with_names('leads', rows("SELECT r.* FROM leads r WHERE $w AND r.status='new' AND NOT EXISTS (SELECT 1 FROM activities a WHERE a.org_id=r.org_id AND a.module='leads' AND a.record_id=r.id AND a.deleted_at IS NULL) ORDER BY r.score DESC, r.id DESC LIMIT 6", $p));
        $out['sources'] = array_map(fn($r) => ['k' => $r['source'], 'n' => (int) $r['n'], 'won' => (int) $r['c']], rows("SELECT r.source, COUNT(*) n, SUM(CASE WHEN r.status='converted' THEN 1 ELSE 0 END) c FROM leads r WHERE $w AND r.created_at>=? AND r.created_at<? GROUP BY r.source ORDER BY n DESC", [...$p, $from, $to]));
    }
    if (!has_companies() && can('contacts')) {
        [$w, $p] = wall('contacts', 'r');
        $out['tiles']['customers'] = ['now' => (int) val("SELECT COUNT(*) FROM contacts r WHERE $w AND r.deleted_at IS NULL AND EXISTS (SELECT 1 FROM deals d WHERE d.org_id=r.org_id AND d.contact_id=r.id AND d.status='won' AND d.deleted_at IS NULL)", $p), 'people' => 1];
    } elseif (can('companies')) {
        [$w, $p] = wall('companies', 'r');
        $out['tiles']['customers'] = ['now' => (int) val("SELECT COUNT(*) FROM companies r WHERE $w AND r.deleted_at IS NULL AND r.kind='customer'", $p)];
    }
    if (can('deals')) {
        [$w, $p] = wall('deals', 'r');
        $w .= ' AND r.deleted_at IS NULL';
        $won = fn($a, $b) => (float) val("SELECT SUM(r.value) FROM deals r WHERE $w AND r.status='won' AND r.closed_at>=? AND r.closed_at<?", [...$p, $a, $b]);
        $out['tiles']['won'] = ['now' => $won($from, $to), 'was' => $won($prev, $prevTo)];
        $o = row("SELECT COUNT(*) n, SUM(r.value) v, SUM(r.value*r.chance/100) w FROM deals r WHERE $w AND r.status='open'", $p);
        $out['tiles']['open'] = ['now' => (float) $o['v'], 'n' => (int) $o['n'], 'weighted' => (float) $o['w']];
        // Pipeline stream
        $pl = (int) ($in['pipeline_id'] ?? 0) ?: (int) val('SELECT id FROM pipelines WHERE org_id=? ORDER BY pos, id LIMIT 1', [org_id()]);
        $out['pipeline_id'] = $pl;
        $out['stream'] = array_map(fn($r) => ['id' => (int) $r['id'], 'n' => (int) $r['n'], 'value' => (float) $r['v']], rows("SELECT s.id, COUNT(d.id) n, SUM(d.value) v FROM stages s LEFT JOIN (SELECT r.id, r.value, r.stage_id FROM deals r WHERE $w AND r.status='open') d ON d.stage_id=s.id WHERE s.org_id=? AND s.pipeline_id=? AND s.kind='open' GROUP BY s.id, s.pos ORDER BY s.pos", [...$p, org_id(), $pl]));
        // Won in the last 12 months, open value by expected month for the next 4
        $start = local('first day of this month 00:00 -11 months');
        $mon = [];
        for ($i = -11; $i <= 3; $i++) $mon[(new DateTimeImmutable('first day of this month 00:00', tz()))->modify("$i months")->format('Y-m')] = ['won' => 0.0, 'open' => 0.0, 'weighted' => 0.0];
        foreach (rows("SELECT r.closed_at, r.value FROM deals r WHERE $w AND r.status='won' AND r.closed_at>=?", [...$p, $start]) as $r) if (isset($mon[$k = month_of($r['closed_at'])])) $mon[$k]['won'] += (float) $r['value'];
        $cur = local_date('first day of this month');
        foreach (rows("SELECT r.close_date, r.value, r.chance FROM deals r WHERE $w AND r.status='open' AND r.close_date IS NOT NULL", $p) as $r) {
            $k = substr(max($r['close_date'], $cur), 0, 7); // a passed date counts in this month
            if (isset($mon[$k])) { $mon[$k]['open'] += (float) $r['value']; $mon[$k]['weighted'] += $r['value'] * $r['chance'] / 100; }
        }
        $out['months'] = array_map(fn($k, $v) => ['m' => $k] + $v, array_keys($mon), $mon);
        $risky = array_filter(with_risk(with_names('deals', rows("SELECT r.* FROM deals r WHERE $w AND r.status='open' ORDER BY r.value DESC LIMIT 200", $p))), fn($d) => $d['risk']);
        $out['risky_n'] = count($risky);
        $out['risky'] = array_slice(array_values($risky), 0, 6);
        $out['people'] = people_numbers($w, $p, $from, $to);
    }
    return $out;
}

/** Per person: won, open, done activities, target for the current month. */
function people_numbers(string $w, array $p, string $from, string $to): array
{
    $ids = scope('deals') === 'all' ? array_column(rows('SELECT id FROM users WHERE org_id=? AND active=1', [org_id()]), 'id') : (scope('deals') === 'team' ? team_ids() : [(int) $GLOBALS['ME']['id']]);
    $by = [];
    foreach ($ids as $i) $by[$i] = ['id' => (int) $i, 'won' => 0.0, 'won_n' => 0, 'lost_n' => 0, 'open' => 0.0, 'done' => 0, 'target' => null];
    foreach (rows("SELECT r.owner_id o, SUM(CASE WHEN r.status='won' AND r.closed_at>=? AND r.closed_at<? THEN r.value ELSE 0 END) won, SUM(CASE WHEN r.status='won' AND r.closed_at>=? AND r.closed_at<? THEN 1 ELSE 0 END) won_n,
        SUM(CASE WHEN r.status='lost' AND r.closed_at>=? AND r.closed_at<? THEN 1 ELSE 0 END) lost_n, SUM(CASE WHEN r.status='open' THEN r.value ELSE 0 END) op FROM deals r WHERE $w GROUP BY r.owner_id", [$from, $to, $from, $to, $from, $to, ...$p]) as $r) {
        if (isset($by[$r['o']])) $by[$r['o']] = ['won' => (float) $r['won'], 'won_n' => (int) $r['won_n'], 'lost_n' => (int) $r['lost_n'], 'open' => (float) $r['op']] + $by[$r['o']];
    }
    if (can('activities')) foreach (rows("SELECT owner_id o, COUNT(*) n FROM activities WHERE org_id=? AND deleted_at IS NULL AND status='done' AND done_at>=? AND done_at<? GROUP BY owner_id", [org_id(), $from, $to]) as $r) if (isset($by[$r['o']])) $by[$r['o']]['done'] = (int) $r['n'];
    $a = month_of($from);
    $b = month_of(gmdate('Y-m-d H:i:s', strtotime($to) - 1));
    foreach (rows('SELECT user_id, SUM(amount) a FROM targets WHERE org_id=? AND month>=? AND month<=? GROUP BY user_id', [org_id(), $a, $b]) as $r) if (isset($by[$r['user_id']])) $by[$r['user_id']]['target'] = (float) $r['a'];
    usort($by, fn($x, $y) => [$y['won'], $y['open']] <=> [$x['won'], $x['open']]);
    return $by;
}

function c_reports(array $in): array
{
    need('reports');
    [$from, $to] = span((string) ($in['range'] ?? 'quarter'));
    $out = ['range' => ['from' => $from, 'to' => $to]];
    if (can('leads') && can('deals')) {
        [$w, $p] = wall('leads', 'r');
        $r = row("SELECT COUNT(*) n, SUM(CASE WHEN r.status IN ('working','nurture','qualified','converted') THEN 1 ELSE 0 END) worked, SUM(CASE WHEN r.status IN ('qualified','converted') THEN 1 ELSE 0 END) ok, SUM(CASE WHEN r.status='converted' THEN 1 ELSE 0 END) conv,
            SUM(CASE WHEN r.deal_id IN (SELECT id FROM deals WHERE org_id=? AND status='won' AND deleted_at IS NULL) THEN 1 ELSE 0 END) won FROM leads r WHERE $w AND r.deleted_at IS NULL AND r.created_at>=? AND r.created_at<?", [org_id(), ...$p, $from, $to]);
        $out['funnel'] = array_map('intval', $r);
    }
    if (can('deals')) {
        [$w, $p] = wall('deals', 'r');
        $w .= ' AND r.deleted_at IS NULL';
        $in2 = [...$p, $from, $to];
        $out['closed'] = array_map(fn($r) => ['status' => $r['status'], 'n' => (int) $r['n'], 'value' => (float) $r['v']], rows("SELECT r.status, COUNT(*) n, SUM(r.value) v FROM deals r WHERE $w AND r.status<>'open' AND r.closed_at>=? AND r.closed_at<? GROUP BY r.status", $in2));
        $out['reasons'] = array_map(fn($r) => ['k' => $r['k'], 'n' => (int) $r['n'], 'value' => (float) $r['v']], rows("SELECT r.lost_reason k, COUNT(*) n, SUM(r.value) v FROM deals r WHERE $w AND r.status='lost' AND r.closed_at>=? AND r.closed_at<? GROUP BY r.lost_reason ORDER BY n DESC", $in2));
        $out['rivals'] = array_map(fn($r) => ['k' => $r['k'], 'n' => (int) $r['n'], 'value' => (float) $r['v']], rows("SELECT r.competitor k, COUNT(*) n, SUM(r.value) v FROM deals r WHERE $w AND r.status='lost' AND r.competitor<>'' AND r.closed_at>=? AND r.closed_at<? GROUP BY r.competitor ORDER BY n DESC LIMIT 10", $in2));
        $out['by_source'] = array_map(fn($r) => ['k' => $r['k'], 'n' => (int) $r['n'], 'won' => (int) $r['w'], 'value' => (float) $r['v']], rows("SELECT r.source k, COUNT(*) n, SUM(CASE WHEN r.status='won' THEN 1 ELSE 0 END) w, SUM(CASE WHEN r.status='won' THEN r.value ELSE 0 END) v FROM deals r WHERE $w AND r.status<>'open' AND r.closed_at>=? AND r.closed_at<? GROUP BY r.source ORDER BY v DESC", $in2));
        $days = array_map(fn($r) => (strtotime($r['closed_at']) - strtotime($r['created_at'])) / 86400, rows("SELECT r.created_at, r.closed_at FROM deals r WHERE $w AND r.status='won' AND r.closed_at>=? AND r.closed_at<?", $in2));
        $out['cycle'] = $days ? round(array_sum($days) / count($days), 1) : null;
        $out['people'] = people_numbers($w, $p, $from, $to);
    }
    return $out;
}
