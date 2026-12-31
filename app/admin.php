<?php
/* Everything around the records: start data, people, rights, settings, languages, log, web forms. */
declare(strict_types=1);

/** First call of every screen and of the phone app: who am I, what may I do, what exists. */
function c_me(array $in): array
{
    $out = ['version' => VERSION, 'langs' => langs_ready(), 'lang' => lang(), 'demo' => (bool) cfg('demo'), 'industries' => array_map(fn($x) => $x['name'], kinds_open()), 'signup' => !cfg('demo') && cfg('signup') !== false && (own_copy() ? !val('SELECT id FROM orgs LIMIT 1') : (cfg('dev') || server_mail() || first_account())), 'edition' => own_copy() ? 'own' : 'rent', 'look' => (object) (own_copy() || cfg('demo') ? [] : unjs(central('look'))), 'me' => null];
    if (!cfg('demo') && ($d = glob(STORE . '/demo/*/config.php'))) $out['demos'] = array_intersect_key(array_map(fn($x) => $x['name'], industries()), array_flip(array_map(fn($f) => basename(dirname($f)), $d)));
    if (empty($GLOBALS['ME'])) return $out;
    $u = $GLOBALS['ME'];
    $o = $GLOBALS['ORG'];
    $mods = [];
    foreach (modules() as $m => $d) {
        if (!can($m) || ($m === 'companies' && !has_companies())) continue;
        $f = [];
        foreach (fields_of($m) as $k => $x) if (empty($x[2]['hide'])) $f[] = ['k' => $k, 'label' => $x[0], 'type' => $x[1]] + $x[2];
        $mods[$m] = ['one' => $d['one'], 'many' => $d['many'], 'add' => $d['add'], 'sort' => $d['sort'], 'fields' => $f, 'acts' => array_values(array_filter(ACTS, fn($a) => can($m, $a)))];
    }
    $areas = [];
    $off = own_copy() ? [] : plan_off();
    foreach (areas() as $a => $d) $areas[$a] = in_array($a, $off, true) ? [] : array_values(array_filter($d[1], fn($x) => can($a, $x)));
    $langs = array_values(array_intersect(array_keys(langs_ready()), org_set('langs', array_keys(langs_ready()))));
    return [
        'langs' => array_intersect_key(LANGS, array_flip($langs ?: ['en'])),
        'me' => ['id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email'], 'phone' => $u['phone'], 'job' => $u['job'], 'role' => $u['role_name'], 'owner' => (bool) $u['is_owner'], 'two_step' => (bool) $u['two_step'], 'prefs' => (object) unjs($u['prefs'])],
        'org' => ['id' => (int) $o['id'], 'name' => $o['name'], 'currency' => $o['currency'], 'tz' => $o['tz'], 'country' => $o['country'], 'plan' => own_copy() ? '' : (my_plan()['name'] ?? ''), 'trial' => !own_copy() && !$o['paid_until'], 'ends' => plan_ends(), 'delete_on' => own_copy() ? '' : delete_day($o), 'open' => org_open(), 'off' => $off, 'state' => $o['state'], 'industry' => org_set('industry', 'other'), 'companies' => has_companies(), 'steps' => industry()['steps'], 'brand' => (object) org_set('brand', []), 'mail' => mail_conf() !== null],
        'modules' => $mods, 'areas' => $areas, 'lists' => lists(), 'pipelines' => pipes(),
        'users' => array_map(fn($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'active' => (int) $r['active']], rows('SELECT id, name, active FROM users WHERE org_id=? ORDER BY name', [org_id()])),
        'views' => array_map(fn($r) => ['id' => (int) $r['id'], 'mine' => $r['user_id'] == $u['id'], 'conf' => unjs($r['conf'])] + $r, rows('SELECT id, user_id, module, name, shared, conf FROM saved_views WHERE org_id=? AND (user_id=? OR shared=1) ORDER BY name', [org_id(), $u['id']])),
        'unread' => (int) val('SELECT COUNT(*) FROM notices WHERE org_id=? AND user_id=? AND read_at IS NULL', [org_id(), $u['id']]),
    ] + $out;
}
function c_words(array $in): array
{
    $c = (string) ($in['lang'] ?? lang());
    return ['lang' => isset(langs_ready()[$c]) ? $c : 'en', 'words' => (object) words(isset(langs_ready()[$c]) ? $c : 'en')];
}

/* ---------- my own login ---------- */

function c_prefs(array $in): array
{
    $u = $GLOBALS['ME'];
    $keep = array_intersect_key((array) ($in['set'] ?? []), array_flip(['theme', 'widgets', 'cols', 'range', 'tour']));
    $p = $keep + unjs($u['prefs']);
    if (strlen(js($p)) > 20000) fail(L('This view is too big.'));
    put('users', (int) $u['id'], ['prefs' => js($p)] + (isset(langs_ready()[$in['lang'] ?? '']) ? ['lang' => $in['lang']] : []));
    return [];
}
function c_profile(array $in): array
{
    if (cfg('demo')) fail(L('This is switched off in the demo.'), 403);
    $u = $GLOBALS['ME'];
    $n = trim((string) ($in['name'] ?? ''));
    if ($n === '' || mb_strlen($n) > 120) fail(L('Write your name.'), 422, [], ['field' => 'name']);
    put('users', (int) $u['id'], ['name' => $n, 'phone' => mb_substr(trim((string) ($in['phone'] ?? '')), 0, 40), 'job' => mb_substr(trim((string) ($in['job'] ?? '')), 0, 120)]);
    return [];
}
function c_password(array $in): array
{
    if (cfg('demo')) fail(L('This is switched off in the demo.'), 403);
    throttle('pass:' . $GLOBALS['ME']['id'], 8, 900);
    if (!password_verify((string) ($in['old'] ?? ''), $GLOBALS['ME']['pass'])) fail(L('Your present password is not right.'), 422, [], ['field' => 'old']);
    put('users', (int) $GLOBALS['ME']['id'], ['pass' => good_pass((string) ($in['password'] ?? ''))]);
    q('DELETE FROM sessions WHERE user_id=? AND id<>?', [$GLOBALS['ME']['id'], $GLOBALS['SID']]);
    audit('password_changed');
    return [];
}
/** 2-step goes on only after a code really reached the mailbox, so nobody locks themselves out. */
function c_two_step(array $in): array
{
    if (cfg('demo')) fail(L('This is switched off in the demo.'), 403);
    $u = $GLOBALS['ME'];
    if (empty($in['on'])) {
        if (!password_verify((string) ($in['old'] ?? ''), $u['pass'])) fail(L('Your present password is not right.'), 422, [], ['field' => 'old']);
        put('users', (int) $u['id'], ['two_step' => 0]);
        audit('two_step_off');
        return ['on' => false];
    }
    if (empty($in['ticket'])) {
        throttle('two:' . $u['id'], 5, 900);
        return ['ticket' => send_code('two', $u['email'], (int) $u['id'], [], L('Turn on 2-step sign-in'), L('Use this code to turn on 2-step sign-in.'))];
    }
    $c = use_code('two', (string) $in['ticket'], (string) ($in['code'] ?? ''));
    if ($c['user_id'] != $u['id']) fail(L('That code is not right.'));
    put('users', (int) $u['id'], ['two_step' => 1]);
    audit('two_step_on');
    return ['on' => true];
}
function c_sessions(): array
{
    return ['rows' => array_map(fn($s) => ['this' => $s['id'] == ($GLOBALS['SID'] ?? 0)] + $s, rows('SELECT id, kind, device, ip, created_at, seen_at FROM sessions WHERE user_id=? AND expires_at>? ORDER BY seen_at DESC', [$GLOBALS['ME']['id'], now()]))];
}
function c_session_end(array $in): array
{
    empty($in['all']) ? q('DELETE FROM sessions WHERE user_id=? AND id=?', [$GLOBALS['ME']['id'], (int) ($in['id'] ?? 0)]) : q('DELETE FROM sessions WHERE user_id=? AND id<>?', [$GLOBALS['ME']['id'], $GLOBALS['SID']]);
    audit('session_ended');
    return [];
}

/* ---------- notices ---------- */

function c_notices(array $in): array
{
    $u = (int) $GLOBALS['ME']['id'];
    if (!empty($in['read'])) q('UPDATE notices SET read_at=? WHERE org_id=? AND user_id=? AND read_at IS NULL', [now(), org_id(), $u]);
    foreach (rows("SELECT id, subject, due_at, remind FROM activities WHERE org_id=? AND owner_id=? AND status='open' AND deleted_at IS NULL AND reminded=0 AND remind IS NOT NULL AND due_at IS NOT NULL AND due_at<?", [org_id(), $u, now(20160 * 60)]) as $a) {
        if (strtotime($a['due_at']) - $a['remind'] * 60 > time()) continue;
        // Marking first and checking the count keeps two open tabs from making two notices.
        if (q('UPDATE activities SET reminded=1 WHERE id=? AND org_id=? AND reminded=0', [$a['id'], org_id()])->rowCount()) add('notices', ['user_id' => $u, 'text' => L('Due soon: {what}'), 'vars' => js(['what' => $a['subject']]), 'link' => "activities/{$a['id']}", 'at' => now()]);
    }
    $r = rows('SELECT id, text, vars, link, at, read_at FROM notices WHERE org_id=? AND user_id=? ORDER BY id DESC LIMIT 40', [org_id(), $u]);
    return ['rows' => array_map(fn($x) => ['vars' => (object) unjs($x['vars'])] + $x, $r), 'unread' => (int) val('SELECT COUNT(*) FROM notices WHERE org_id=? AND user_id=? AND read_at IS NULL', [org_id(), $u])];
}

/* ---------- people, roles, teams ---------- */

function c_people(): array
{
    need('people');
    return [
        'users' => array_map(fn($u) => ['perms' => $u['perms'] ? (object) unjs($u['perms']) : null] + $u, rows('SELECT id, name, email, phone, job, role_id, team_id, manager_id, active, two_step, last_seen, perms FROM users WHERE org_id=? ORDER BY active DESC, name', [org_id()])),
        'roles' => array_map(fn($r) => ['perms' => (object) unjs($r['perms'])] + $r, rows('SELECT id, name, is_owner, perms FROM roles WHERE org_id=? ORDER BY is_owner DESC, id', [org_id()])),
        'teams' => rows('SELECT id, name FROM teams WHERE org_id=? ORDER BY name', [org_id()]),
        'grid' => array_merge(array_map(fn($m) => [$m['many'], ACTS, 1], modules()), array_map(fn($a) => [$a[0], $a[1], 0], areas())),
    ];
}
function clean_perms(array $p): array
{
    $out = [];
    foreach (modules() as $m => $_) if (!empty($p[$m]['acts'])) {
        $a = array_values(array_intersect(ACTS, (array) $p[$m]['acts']));
        if ($a && !in_array('see', $a, true)) array_unshift($a, 'see');
        if ($a) $out[$m] = ['acts' => $a, 'scope' => in_array($p[$m]['scope'] ?? '', ['own', 'team', 'all'], true) ? $p[$m]['scope'] : 'own'];
    }
    foreach (areas() as $k => $d) if ($a = array_values(array_intersect($d[1], (array) ($p[$k]['acts'] ?? [])))) $out[$k] = ['acts' => in_array('see', $a, true) ? $a : ['see', ...$a]];
    // Nobody can hand out more than they hold.
    foreach ($out as $k => $x) {
        foreach ($x['acts'] as $a) if (!can($k, $a)) fail(L('You cannot give a right that you do not have yourself.'), 403);
        $rank = ['own' => 0, 'team' => 1, 'all' => 2];
        if (isset($x['scope']) && $rank[$x['scope']] > $rank[scope($k)]) fail(L('You cannot give a right that you do not have yourself.'), 403);
    }
    return $out;
}
function owner_only(string $why = ''): void
{
    if (empty($GLOBALS['ME']['is_owner'])) fail(L('Only the owner can do this.'), 403);
}
function c_user_save(array $in): array
{
    need('people', 'edit');
    if (cfg('demo')) fail(L('This is switched off in the demo.'), 403);
    $old = !empty($in['id']) ? (find('users', $in['id']) ?? fail(L('This record is not there, or you may not see it.'), 404)) : null;
    $role = find('roles', $in['role_id'] ?? 0) ?? fail(L('Choose a role.'), 422, [], ['field' => 'role_id']);
    $wasOwner = $old && (int) val('SELECT is_owner FROM roles WHERE id=? AND org_id=?', [$old['role_id'], org_id()]);
    if ($role['is_owner'] || $wasOwner) owner_only();
    elseif (!$old || $old['role_id'] != $role['id']) clean_perms(unjs($role['perms']));
    $n = trim((string) ($in['name'] ?? ''));
    if ($n === '' || mb_strlen($n) > 120) fail(L('Write the name.'), 422, [], ['field' => 'name']);
    $e = good_email((string) ($in['email'] ?? ''));
    if (val('SELECT id FROM users WHERE email=? AND id<>?', [$e, $old['id'] ?? 0])) fail(L('This email already has a login.'), 422, [], ['field' => 'email']);
    $d = ['name' => $n, 'email' => $e, 'phone' => mb_substr(trim((string) ($in['phone'] ?? '')), 0, 40), 'job' => mb_substr(trim((string) ($in['job'] ?? '')), 0, 120), 'role_id' => $role['id'],
        'team_id' => !empty($in['team_id']) ? find('teams', $in['team_id'])['id'] ?? null : null, 'manager_id' => !empty($in['manager_id']) && $in['manager_id'] != ($old['id'] ?? 0) ? find('users', $in['manager_id'])['id'] ?? null : null,
        'active' => empty($in['active']) ? 0 : 1];
    if (array_key_exists('perms', $in)) $d['perms'] = is_array($in['perms']) && !$role['is_owner'] ? js((object) clean_perms($in['perms'])) : null;
    if ($old && (int) $old['id'] === (int) $GLOBALS['ME']['id'] && (!$d['active'] || $old['role_id'] != $role['id'])) fail(L('You cannot switch off or change the role of your own login.'));
    if ($wasOwner && (!$role['is_owner'] || !$d['active']) && (int) val('SELECT COUNT(*) FROM users u JOIN roles r ON r.id=u.role_id WHERE u.org_id=? AND u.active=1 AND r.is_owner=1', [org_id()]) < 2) fail(L('At least one owner must stay.'));
    $given = (string) ($in['password'] ?? '');
    if (!own_copy() && $d['active'] && (!$old || !$old['active'])) plan_room();
    if ($old) {
        if ($given !== '') { if ($wasOwner) owner_only(); $d['pass'] = good_pass($given); }
        put('users', (int) $old['id'], $d);
        if (!$d['active'] || $given !== '' || $e !== $old['email']) q('DELETE FROM sessions WHERE user_id=? AND id<>?', [$old['id'], $GLOBALS['SID']]);
        audit('person_changed', 'people', (int) $old['id'], $n, array_filter(['email' => $old['email'] !== $e ? [$old['email'], $e] : null, 'role' => $old['role_id'] != $role['id'] ? ['', $role['name']] : null, 'active' => $old['active'] != $d['active'] ? [$old['active'], $d['active']] : null]));
        return ['id' => (int) $old['id']];
    }
    $mail = mail_conf() !== null;
    if ($given === '' && !$mail) fail(L('Set a first password, or add a mail account so an invitation can be sent.'), 422, [], ['field' => 'password']);
    $id = add('users', $d + ['pass' => $given !== '' ? good_pass($given) : password_hash(bin2hex(random_bytes(20)), PASSWORD_DEFAULT), 'lang' => $GLOBALS['ORG']['lang'], 'created_at' => now()]);
    audit('person_added', 'people', $id, $n);
    $sent = false;
    if ($mail) try {
        send_mail($e, t('Your login for {org}', ['org' => $GLOBALS['ORG']['name']]), letter(t('Hello {name}', ['name' => $n]), [t('{who} made a login for you in Auxora CRM.', ['who' => $GLOBALS['ME']['name']]), t('Your login email is {email}. Press the button, choose "Forgot password" and set your own password.', ['email' => $e])], [t('Open Auxora CRM'), base_url() . '/app' . '/#/forgot']));
        $sent = true;
    } catch (ApiError) {}
    return ['id' => $id, 'mailed' => $sent];
}
function c_role_save(array $in): array
{
    need('people', 'edit');
    $n = trim((string) ($in['name'] ?? ''));
    if ($n === '' || mb_strlen($n) > 80) fail(L('Write the name.'), 422, [], ['field' => 'name']);
    $p = js((object) clean_perms((array) ($in['perms'] ?? [])));
    if (!empty($in['id'])) {
        $r = find('roles', $in['id']) ?? fail(L('Choose a role.'));
        if ($r['is_owner']) fail(L('The owner role always has every right.'));
        put('roles', (int) $r['id'], ['name' => $n, 'perms' => $p]);
        audit('role_changed', 'people', (int) $r['id'], $n);
        return ['id' => (int) $r['id']];
    }
    $id = add('roles', ['name' => $n, 'perms' => $p, 'is_owner' => 0]);
    audit('role_added', 'people', $id, $n);
    return ['id' => $id];
}
function c_role_delete(array $in): array
{
    need('people', 'edit');
    $r = find('roles', $in['id'] ?? 0) ?? fail(L('Choose a role.'));
    if ($r['is_owner'] || val('SELECT id FROM users WHERE org_id=? AND role_id=?', [org_id(), $r['id']])) fail(L('People still have this role.'));
    drop('roles', (int) $r['id']);
    audit('role_deleted', 'people', (int) $r['id'], $r['name']);
    return [];
}
function c_team_save(array $in): array
{
    need('people', 'edit');
    $n = mb_substr(trim((string) ($in['name'] ?? '')), 0, 80);
    if (!empty($in['delete'])) {
        q('UPDATE users SET team_id=NULL WHERE org_id=? AND team_id=?', [org_id(), (int) ($in['id'] ?? 0)]);
        drop('teams', (int) ($in['id'] ?? 0));
        return [];
    }
    if ($n === '') fail(L('Write the name.'));
    if (!empty($in['id'])) { put('teams', (int) $in['id'], ['name' => $n]); return ['id' => (int) $in['id']]; }
    return ['id' => add('teams', ['name' => $n])];
}
/** Monthly targets: {month, amounts: {user: amount}} */
function c_targets(array $in): array
{
    need('people');
    $mo = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($in['month'] ?? '')) ? $in['month'] : substr(local_date(), 0, 7);
    if (isset($in['amounts'])) {
        need('people', 'edit');
        tx(function () use ($in, $mo) {
            foreach ((array) $in['amounts'] as $u => $a) {
                $u = find('users', $u) ?? fail(L('This record is not there, or you may not see it.'), 404);
                $a = clean('deals', 'value', [L('Target'), 'money', []], $a);
                q('DELETE FROM targets WHERE org_id=? AND user_id=? AND month=?', [org_id(), $u['id'], $mo]);
                if ($a !== null) add('targets', ['user_id' => $u['id'], 'month' => $mo, 'amount' => $a]);
            }
        });
        audit('targets', 'people', 0, $mo);
    }
    return ['month' => $mo, 'amounts' => (object) array_column(rows('SELECT user_id, amount FROM targets WHERE org_id=? AND month=?', [org_id(), $mo]), 'amount', 'user_id')];
}

/* ---------- settings ---------- */

function c_settings(): array
{
    need('settings');
    $m = org_set('mail', []);
    unset($m['pass']);
    $o = $GLOBALS['ORG'];
    return ['org' => ['name' => $o['name'], 'email' => $o['email'], 'phone' => $o['phone'], 'country' => $o['country'], 'currency' => $o['currency'], 'tz' => $o['tz'], 'lang' => $o['lang']],
        'mail' => (object) $m, 'mail_pass' => !empty(org_set('mail', [])['pass']), 'brand' => (object) org_set('brand', []), 'langs' => org_set('langs', []), 'all_langs' => LANGS, 'ready' => array_keys(langs_ready()),
        'scoring' => org_set('scoring', []), 'assign' => (object) org_set('assign', []), 'two_step_all' => (bool) org_set('two_step_all'),
        'fields' => array_map(fn($f) => ['options' => unjs($f['options'])] + $f, rows('SELECT id, module, name, label, type, options, required, pos FROM fields WHERE org_id=? ORDER BY module, pos, id', [org_id()])),
        'forms' => array_map(fn($f) => ['conf' => unjs($f['conf'])] + $f, rows('SELECT id, token, name, conf, active, hits FROM forms WHERE org_id=? ORDER BY id', [org_id()])), 'url' => base_url(),
        'timezones' => DateTimeZone::listIdentifiers()];
}
function c_settings_save(array $in): array
{
    need('settings', 'edit');
    $part = (string) ($in['part'] ?? '');
    $d = (array) ($in['data'] ?? []);
    if (cfg('demo') && in_array($part, ['mail', 'security', 'org'], true)) fail(L('This is switched off in the demo.'), 403);
    switch ($part) {
        case 'org':
            $n = trim((string) ($d['name'] ?? ''));
            if ($n === '' || mb_strlen($n) > 150) fail(L('Write the name of your company.'), 422, [], ['field' => 'name']);
            if (!preg_match('/^[A-Z]{3}$/', $d['currency'] ?? '')) fail(L('Choose a currency.'), 422, [], ['field' => 'currency']);
            if (!in_array($d['tz'] ?? '', DateTimeZone::listIdentifiers(), true)) fail(L('Choose a time zone.'), 422, [], ['field' => 'tz']);
            if ($d['currency'] !== $GLOBALS['ORG']['currency'] && val('SELECT id FROM deals WHERE org_id=? AND value>0', [org_id()])) fail(L('The currency cannot change once deals have values, because old amounts would become wrong.'), 422, [], ['field' => 'currency']);
            upd('orgs', ['name' => $n, 'email' => good_email((string) ($d['email'] ?? '')), 'phone' => mb_substr((string) ($d['phone'] ?? ''), 0, 40), 'country' => preg_match('/^[A-Z]{2}$/', $d['country'] ?? '') ? $d['country'] : 'IN', 'currency' => $d['currency'], 'tz' => $d['tz']], 'id=?', [org_id()]);
            break;
        case 'brand':
            $b = org_set('brand', []);
            foreach (['color'] as $k) if (isset($d[$k])) $b[$k] = preg_match('/^#[0-9a-f]{6}$/i', $d[$k]) ? $d[$k] : fail(L('This colour is not right.'));
            if (isset($d['round'])) $b['round'] = in_array((int) $d['round'], [2, 8, 14], true) ? (int) $d['round'] : 8;
            if (isset($d['theme'])) $b['theme'] = in_array($d['theme'], ['light', 'dark', 'auto'], true) ? $d['theme'] : 'auto';
            if (!empty($d['no_logo'])) unset($b['logo']);
            save_org_set(['brand' => $b]);
            break;
        case 'mail':
            $was = org_set('mail', []);
            if (trim((string) ($d['host'] ?? '')) === '') { save_org_set(['mail' => []]); break; }
            $c = ['host' => trim((string) $d['host']), 'port' => (int) ($d['port'] ?? 587), 'user' => trim((string) ($d['user'] ?? '')), 'from' => good_email((string) ($d['from'] ?? '')), 'name' => mb_substr(trim((string) ($d['name'] ?? '')), 0, 100)];
            $pw = (string) ($d['pass'] ?? '');
            // The stored password goes only to the server it was saved for.
            if ($pw === '' && !empty($was['pass'])) $pw = $was['host'] === $c['host'] && $was['user'] === $c['user'] ? unseal($was['pass']) : fail(L('Write the mail password again for the new server.'), 422, [], ['field' => 'pass']);
            throttle('mailtest:' . org_id(), 15, 3600);
            send_mail($GLOBALS['ME']['email'], t('Your mail account works'), letter(t('Your mail account works'), [t('Auxora CRM can now send mail from {from}.', ['from' => $c['from']])]), $c + ['pass' => $pw]);
            save_org_set(['mail' => $c + ['pass' => seal($pw)]]);
            break;
        case 'security':
            if (!empty($d['two_step_all']) && !mail_conf()) fail(L('Add a mail account first, so the codes can be sent.'));
            save_org_set(['two_step_all' => !empty($d['two_step_all'])]);
            break;
        case 'industry':
            if (isset($d['companies'])) save_org_set(['companies' => !empty($d['companies'])]);
            if (isset($d['industry'])) {
                if (!isset(kinds_open()[(string) $d['industry']])) fail(L('Choose from the list.'), 403);
                tx(fn() => apply_industry((string) $d['industry'], $GLOBALS['ORG']['lang']));
                $s = unjs($GLOBALS['ORG']['settings']);
                unset($s['companies']); // the new type decides again
                upd('orgs', ['settings' => js($s)], 'id=?', [org_id()]);
            }
            break;
        case 'langs':
            $l = array_values(array_intersect(array_keys(langs_ready()), (array) ($d['langs'] ?? [])));
            $def = in_array($d['lang'] ?? '', $l, true) ? $d['lang'] : fail(L('The default language must be switched on.'));
            save_org_set(['langs' => $l]);
            upd('orgs', ['lang' => $def], 'id=?', [org_id()]);
            break;
        case 'scoring':
            $r = [];
            foreach (array_slice((array) ($d['rules'] ?? []), 0, 40) as $x) {
                if (!isset(fields_of('leads')[$x['f'] ?? '']) || !in_array($x['op'] ?? '', ['filled', 'empty', 'is', 'has', 'more'], true)) fail(L('This filter is not known.'));
                $r[] = ['f' => $x['f'], 'op' => $x['op'], 'v' => mb_substr((string) ($x['v'] ?? ''), 0, 100), 'pts' => max(-100, min(100, (int) ($x['pts'] ?? 0)))];
            }
            save_org_set(['scoring' => $r]);
            foreach (rows('SELECT * FROM leads WHERE org_id=? AND deleted_at IS NULL', [org_id()]) as $l) if (($s = score_lead($l)[0]) !== (int) $l['score']) put('leads', (int) $l['id'], ['score' => $s]);
            break;
        case 'assign':
            $ids = array_map('intval', array_column(rows('SELECT id FROM users WHERE org_id=? AND active=1', [org_id()]), 'id'));
            save_org_set(['assign' => ['mode' => in_array($d['mode'] ?? '', ['off', 'turn', 'light'], true) ? $d['mode'] : 'off', 'users' => array_values(array_intersect($ids, array_map('intval', (array) ($d['users'] ?? []))))]]);
            break;
        default:
            fail(L('This page does not exist.'), 404);
    }
    audit('settings', 'settings', 0, $part);
    return [];
}
function c_logo(): array
{
    need('settings', 'edit');
    if (cfg('demo')) fail(L('This is switched off in the demo.'), 403);
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > 2 * 1048576) fail(L('Use a picture up to 2 MB.'));
    $i = @getimagesize($f['tmp_name']);
    if (!$i || !in_array($i[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true) || $i[0] * $i[1] > 25e6) fail(L('Use a PNG, JPG or WebP picture.'));
    // Drawn again, so nothing hidden in the upload is kept.
    $src = imagecreatefromstring((string) file_get_contents($f['tmp_name']));
    $k = min(1, 480 / $i[0], 160 / $i[1]);
    $w = max(1, (int) ($i[0] * $k));
    $h = max(1, (int) ($i[1] * $k));
    $dst = imagecreatetruecolor($w, $h);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, $i[0], $i[1]);
    ob_start();
    imagepng($dst);
    save_org_set(['brand' => ['logo' => 'data:image/png;base64,' . base64_encode((string) ob_get_clean())] + org_set('brand', [])]);
    audit('settings', 'settings', 0, 'logo');
    return [];
}

function c_pipeline_save(array $in): array
{
    need('settings', 'edit');
    $n = trim((string) ($in['name'] ?? ''));
    if ($n === '' || mb_strlen($n) > 80) fail(L('Write the name.'));
    $st = array_slice((array) ($in['stages'] ?? []), 0, 20);
    $kinds = array_count_values(array_column($st, 'kind'));
    if (empty($kinds['open']) || ($kinds['won'] ?? 0) !== 1 || ($kinds['lost'] ?? 0) !== 1) fail(L('A pipeline needs at least one open stage, one Won and one Lost.'));
    return tx(function () use ($in, $n, $st) {
        $id = !empty($in['id']) ? (int) (find('pipelines', $in['id'])['id'] ?? fail(L('This record is not there, or you may not see it.'), 404)) : add('pipelines', ['name' => $n, 'pos' => 99]);
        put('pipelines', $id, ['name' => $n]);
        $keep = [];
        usort($st, fn($a, $b) => array_search($a['kind'], ['open', 'won', 'lost']) <=> array_search($b['kind'], ['open', 'won', 'lost']));
        foreach ($st as $i => $s) {
            $sn = trim((string) ($s['name'] ?? ''));
            if ($sn === '' || mb_strlen($sn) > 80 || !in_array($s['kind'], ['open', 'won', 'lost'], true)) fail(L('Every stage needs a name.'));
            $d = ['name' => $sn, 'chance' => $s['kind'] === 'won' ? 100 : ($s['kind'] === 'lost' ? 0 : max(0, min(100, (int) ($s['chance'] ?? 0)))), 'rot_days' => max(0, min(365, (int) ($s['rot_days'] ?? 0))), 'pos' => $i];
            $was = !empty($s['id']) ? find('stages', $s['id']) : null;
            if ($was && $was['pipeline_id'] == $id && $was['kind'] === $s['kind']) { put('stages', (int) $was['id'], $d); $keep[] = (int) $was['id']; }
            else $keep[] = add('stages', $d + ['pipeline_id' => $id, 'kind' => $s['kind']]);
        }
        foreach (rows('SELECT id, name FROM stages WHERE org_id=? AND pipeline_id=? AND id NOT IN (' . marks($keep) . ')', [org_id(), $id, ...$keep]) as $g) {
            if (val('SELECT id FROM deals WHERE org_id=? AND stage_id=?', [org_id(), $g['id']])) fail(L('Move the deals out of "{name}" first.'), 422, ['name' => $g['name']]);
            drop('stages', (int) $g['id']);
        }
        audit('settings', 'settings', $id, $n);
        return ['id' => $id];
    });
}
function c_pipeline_delete(array $in): array
{
    need('settings', 'edit');
    $p = find('pipelines', $in['id'] ?? 0) ?? fail(L('This record is not there, or you may not see it.'), 404);
    if ((int) val('SELECT COUNT(*) FROM pipelines WHERE org_id=?', [org_id()]) < 2) fail(L('At least one pipeline must stay.'));
    if (val('SELECT id FROM deals WHERE org_id=? AND pipeline_id=?', [org_id(), $p['id']])) fail(L('Move the deals out of "{name}" first.'), 422, ['name' => $p['name']]);
    q('DELETE FROM stages WHERE org_id=? AND pipeline_id=?', [org_id(), $p['id']]);
    drop('pipelines', (int) $p['id']);
    audit('settings', 'settings', (int) $p['id'], $p['name']);
    return [];
}

function c_field_save(array $in): array
{
    need('settings', 'edit');
    $m = (string) ($in['module'] ?? '');
    mod($m);
    $l = trim((string) ($in['label'] ?? ''));
    if ($l === '' || mb_strlen($l) > 80) fail(L('Write the name.'), 422, [], ['field' => 'label']);
    $opt = array_values(array_unique(array_filter(array_map(fn($s) => mb_substr(trim((string) $s), 0, 80), (array) ($in['options'] ?? [])))));
    $old = !empty($in['id']) ? find('fields', $in['id']) : null;
    $type = $old['type'] ?? (string) ($in['type'] ?? 'text');
    if (!in_array($type, ['text', 'long', 'int', 'money', 'date', 'select', 'bool', 'url', 'email', 'phone'], true)) fail(L('Choose from the list.'));
    if ($type === 'select' && !$opt) fail(L('Write at least one choice.'), 422, [], ['field' => 'options']);
    $d = ['label' => $l, 'options' => js($opt), 'required' => empty($in['required']) ? 0 : 1];
    if ($old) { put('fields', (int) $old['id'], $d); $id = (int) $old['id']; }
    else {
        if ((int) val('SELECT COUNT(*) FROM fields WHERE org_id=? AND module=?', [org_id(), $m]) >= 60) fail(L('A module can have up to 60 own fields.'));
        $id = add('fields', $d + ['module' => $m, 'type' => $type, 'name' => 'f' . substr(bin2hex(random_bytes(4)), 0, 7), 'pos' => 99]);
    }
    audit('settings', 'settings', $id, $l);
    return ['id' => $id];
}
function c_field_delete(array $in): array
{
    need('settings', 'edit');
    $f = find('fields', $in['id'] ?? 0) ?? fail(L('This record is not there, or you may not see it.'), 404);
    drop('fields', (int) $f['id']); // what was typed stays in the records, it is only no longer shown
    audit('settings', 'settings', (int) $f['id'], $f['label']);
    return [];
}

/* ---------- translations ---------- */

function c_translations(array $in): array
{
    need('settings');
    $c = isset(langs_ready()[$in['lang'] ?? '']) ? $in['lang'] : 'en';
    if (isset($in['set'])) {
        need('settings', 'edit');
        $known = words('en');
        tx(function () use ($in, $c, $known) {
            foreach (array_slice((array) $in['set'], 0, 3000, true) as $k => $v) {
                if (!isset($known[$k])) continue;
                q('DELETE FROM words WHERE org_id=? AND lang=? AND word=?', [org_id(), $c, $k]);
                if (trim((string) $v) !== '') add('words', ['lang' => $c, 'word' => $k, 'text' => mb_substr((string) $v, 0, 1000)]);
            }
        });
        audit('settings', 'settings', 0, "words $c");
    }
    $own = array_column(rows('SELECT word, text FROM words WHERE org_id=? AND lang=?', [org_id(), $c]), 'text', 'word');
    $en = unjs((string) @file_get_contents(ROOT . '/lang/en.json'));
    $base = $c === 'en' ? $en : unjs((string) @file_get_contents(ROOT . "/lang/$c.json"));
    return ['lang' => $c, 'rows' => array_map(fn($k) => [$k, $base[$k] ?? '', $own[$k] ?? ''], array_keys($en))];
}

/* ---------- activity log ---------- */

function log_where(array $in): array
{
    $w = 'a.org_id=?';
    $p = [org_id()];
    if (!empty($in['user_id'])) { $w .= ' AND a.user_id=?'; $p[] = (int) $in['user_id']; }
    if (!empty($in['act'])) { $w .= ' AND a.act=?'; $p[] = (string) $in['act']; }
    if (!empty($in['q'])) { $w .= " AND a.title LIKE ? ESCAPE '!'"; $p[] = like((string) $in['q']); }
    return [$w, $p];
}
function c_log(array $in): array
{
    need('log');
    [$w, $p] = log_where($in);
    $page = max(1, (int) ($in['page'] ?? 1));
    return ['total' => (int) val("SELECT COUNT(*) FROM audit a WHERE $w", $p), 'rows' => array_map(fn($r) => ['changes' => unjs($r['changes'])] + $r, rows("SELECT a.* FROM audit a WHERE $w ORDER BY a.id DESC LIMIT 50 OFFSET " . ($page - 1) * 50, $p)), 'acts' => array_column(rows('SELECT DISTINCT act FROM audit WHERE org_id=? ORDER BY act', [org_id()]), 'act')];
}
function g_log(): never
{
    need('log', 'download');
    [$w, $p] = log_where($_GET);
    $t = [[t('When'), t('Who'), t('What'), t('Where'), t('Record'), t('IP address')]];
    foreach (rows("SELECT a.*, u.name who FROM audit a LEFT JOIN users u ON u.id=a.user_id WHERE $w ORDER BY a.id DESC LIMIT 50000", $p) as $r) $t[] = [$r['at'] . ' UTC', (string) $r['who'], $r['act'], (string) $r['module'], (string) $r['title'], (string) $r['ip']];
    $f = temp_file('xlsx');
    write_xlsx([t('Activity log') => $t], $f);
    send_file($f, 'log-' . local_date() . '.xlsx', true);
}

/* ---------- web forms: leads from the customer's website ---------- */

const FORM_FIELDS = ['name', 'company', 'title', 'phone', 'email', 'interest', 'value', 'website', 'city', 'industry', 'about'];

function c_form_save(array $in): array
{
    need('settings', 'edit');
    if (!empty($in['delete'])) { drop('forms', (int) ($in['id'] ?? 0)); audit('settings', 'settings', (int) $in['id'], 'form'); return []; }
    $n = trim((string) ($in['name'] ?? ''));
    if ($n === '' || mb_strlen($n) > 120) fail(L('Write the name.'), 422, [], ['field' => 'name']);
    $c = (array) ($in['conf'] ?? []);
    $own = array_keys(array_filter(fields_of('leads'), fn($d) => isset($d[2]['own'])));
    $f = [];
    foreach ((array) ($c['fields'] ?? []) as $x) if (in_array($x['k'] ?? '', [...FORM_FIELDS, ...$own], true)) $f[$x['k']] = ['k' => $x['k'], 'req' => !empty($x['req'])];
    $f = array_values(['name' => ['k' => 'name', 'req' => true]] + $f);
    if (!array_intersect(['phone', 'email'], array_column($f, 'k'))) fail(L('Ask for a phone number or an email, or you cannot reach the person.'));
    $d = ['name' => $n, 'active' => empty($in['active']) ? 0 : 1, 'conf' => js(['fields' => $f, 'title' => mb_substr((string) ($c['title'] ?? ''), 0, 120), 'line' => mb_substr((string) ($c['line'] ?? ''), 0, 300), 'button' => mb_substr((string) ($c['button'] ?? ''), 0, 40), 'thanks' => mb_substr((string) ($c['thanks'] ?? ''), 0, 300),
        'consent' => mb_substr((string) ($c['consent'] ?? ''), 0, 300), 'source' => isset(lists()['source'][$c['source'] ?? '']) ? $c['source'] : 'website', 'owner_id' => !empty($c['owner_id']) ? find('users', $c['owner_id'])['id'] ?? null : null])];
    if (!empty($in['id'])) { put('forms', (int) $in['id'], $d); $id = (int) $in['id']; }
    else $id = add('forms', $d + ['token' => bin2hex(random_bytes(12)), 'created_at' => now()]);
    audit('settings', 'settings', $id, $n);
    return ['id' => $id];
}
/** Loads a live form and stands in its organisation. Nobody is signed in here. */
function use_form(string $token): array
{
    $f = row('SELECT * FROM forms WHERE token=? AND active=1', [$token]) ?? fail(L('This form is closed.'), 404);
    $GLOBALS['ORG'] = row('SELECT * FROM orgs WHERE id=?', [$f['org_id']]);
    $GLOBALS['ME'] = null;
    if (!org_open()) fail(L('This form is closed.'), 404);
    return ['conf' => unjs($f['conf'])] + $f;
}
function c_form_submit(array $in): array
{
    $f = use_form((string) ($in['token'] ?? ''));
    throttle('form:' . ip(), 10, 600);
    if (!empty($in['fax'])) return ['ok' => 1]; // hidden box: only robots fill it
    $d = [];
    foreach ($f['conf']['fields'] as $x) {
        $v = trim((string) (is_scalar($in['data'][$x['k']] ?? '') ? $in['data'][$x['k']] ?? '' : ''));
        if ($v === '' && $x['req']) fail(L('{field} is needed.'), 422, ['field' => t(fields_of('leads')[$x['k']][0])], ['field' => $x['k']]);
        if ($v !== '') $d[$x['k']] = $v;
    }
    if (!empty($f['conf']['consent']) && empty($in['consent'])) fail(L('Please tick the box to agree.'), 422, [], ['field' => 'consent']);
    $d += ['source' => $f['conf']['source']];
    if (!empty($in['campaign']) && is_string($in['campaign'])) $d['campaign'] = mb_substr($in['campaign'], 0, 190);
    if ($f['conf']['owner_id']) $d['owner_id'] = $f['conf']['owner_id'];
    tx(function () use ($f, $d) {
        $tw = array_values(array_filter(array_merge(rows("SELECT * FROM leads WHERE org_id=? AND deleted_at IS NULL AND status<>'converted' AND ((email IS NOT NULL AND email=?) OR (phone_key IS NOT NULL AND phone_key=?)) ORDER BY id DESC LIMIT 1", [org_id(), mb_strtolower($d['email'] ?? '-'), phone_key($d['phone'] ?? '') ?: '-']))));
        if ($tw) { // same person again: keep one lead and add what they wrote
            $txt = [];
            foreach ($d as $k => $v) if (isset(fields_of('leads')[$k]) && !in_array($k, ['source', 'owner_id'], true)) $txt[] = t(fields_of('leads')[$k][0]) . ": $v";
            add('notes', ['module' => 'leads', 'record_id' => $tw[0]['id'], 'body' => t('Filled the form "{name}" again.', ['name' => $f['name']], $GLOBALS['ORG']['lang']) . "\n" . implode("\n", $txt), 'at' => now()]);
            put('leads', (int) $tw[0]['id'], ['updated_at' => now()]);
            if ($tw[0]['owner_id']) notify((int) $tw[0]['owner_id'], L('{name} filled your web form again'), ['name' => $tw[0]['name']], "leads/{$tw[0]['id']}");
        } else {
            $id = save_rec('leads', $d);
            put('leads', $id, ['form_id' => $f['id']]);
        }
        q('UPDATE forms SET hits=hits+1 WHERE id=? AND org_id=?', [$f['id'], org_id()]);
    });
    return ['ok' => 1, 'thanks' => $f['conf']['thanks'] ?: t('Thank you. We will contact you soon.')];
}
/** The public page of a form. */
function form_page(string $token): never
{
    header('Content-Type: text/html; charset=utf-8');
    header("Content-Security-Policy: default-src 'none'; script-src 'self'; style-src 'self' 'unsafe-inline'; font-src 'self'; img-src data:; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors *");
    $e = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES);
    try {
        $f = use_form($token);
    } catch (ApiError $x) {
        http_response_code(404);
        exit('<!doctype html><meta charset="utf-8"><title>404</title><p style="font:16px sans-serif;padding:24px">' . $e(t($x->key)));
    }
    if (empty($_GET['lang'])) $GLOBALS['LANG'] = $GLOBALS['ORG']['lang'];
    $c = $f['conf'];
    $b = org_set('brand', []);
    $col = $b['color'] ?? '#F2B110';
    $h = '';
    foreach ($c['fields'] as $x) {
        $d = fields_of('leads')[$x['k']] ?? null;
        if (!$d) continue;
        $k = $e($x['k']);
        $r = $x['req'] ? ' required' : '';
        $lab = isset($d[2]['own']) ? $d[0] : t($d[0]);
        $type = ['email' => 'email', 'phone' => 'tel', 'date' => 'date', 'money' => 'number', 'int' => 'number'][$d[1]] ?? 'text';
        $box = "<input type=\"$type\" id=\"f_$k\" name=\"$k\"$r>";
        if ($d[1] === 'long') $box = "<textarea id=\"f_$k\" name=\"$k\" rows=\"4\"$r></textarea>";
        if ($d[1] === 'bool') $box = "<input type=\"checkbox\" id=\"f_$k\" name=\"$k\" value=\"1\">";
        if ($d[1] === 'select') {
            $o = isset($d[2]['list']) ? array_map('t', lists()[$d[2]['list']]) : array_combine($d[2]['opts'], $d[2]['opts']);
            $box = "<select id=\"f_$k\" name=\"$k\"$r><option value=\"\"></option>" . implode('', array_map(fn($a, $w) => '<option value="' . $e($a) . '">' . $e($w) . '</option>', array_keys($o), $o)) . '</select>';
        }
        $h .= "<label for=\"f_$k\">" . $e($lab) . ($x['req'] ? ' <i>*</i>' : '') . "</label>$box";
    }
    if (!empty($c['consent'])) $h .= '<label class="tick"><input type="checkbox" name="consent" value="1" required> <span>' . $e($c['consent']) . '</span></label>';
    $dir = lang() === 'ar' ? 'rtl' : 'ltr';
    echo '<!doctype html><html lang="' . lang() . "\" dir=\"$dir\"><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>" . $e($c['title'] ?: $f['name']) . '</title><link rel="stylesheet" href="/assets/form.css"><body style="--c:' . $e($col) . ';--on:' . ink_on($col) . '"><form id="f" data-token="' . $e($token) . '" data-bad="' . $e(t('It did not go through. Please try again.')) . '">'
        . (!empty($b['logo']) ? '<img alt="' . $e($GLOBALS['ORG']['name']) . '" src="' . $e($b['logo']) . '">' : '') . '<h1>' . $e($c['title'] ?: $f['name']) . '</h1>' . (!empty($c['line']) ? '<p>' . $e($c['line']) . '</p>' : '') . $h
        . '<input class="fax" name="fax" tabindex="-1" autocomplete="off" aria-hidden="true"><p class="err" role="alert"></p><button>' . $e($c['button'] ?: t('Send')) . '</button></form><script src="/assets/form.js"></script></body></html>';
    exit;
}
