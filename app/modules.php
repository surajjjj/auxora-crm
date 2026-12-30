<?php
/* What each module holds. List, form, filter, import, export and API all read this one description. */
declare(strict_types=1);

const ACTS = ['see', 'add', 'edit', 'delete', 'download'];

function choice(array $o): array { return $o; }

function lists(): array
{
    return [
        'source' => ['website' => L('Website'), 'referral' => L('Referral'), 'google' => L('Google Ads'), 'facebook' => L('Facebook'), 'instagram' => L('Instagram'), 'linkedin' => L('LinkedIn'),
            'whatsapp' => L('WhatsApp'), 'call' => L('Phone call'), 'event' => L('Event'), 'partner' => L('Partner'), 'cold' => L('Cold outreach'), 'other' => L('Other')],
        'industry' => ['it' => L('IT and software'), 'realestate' => L('Real estate'), 'education' => L('Education'), 'health' => L('Healthcare'), 'manufacturing' => L('Manufacturing'),
            'finance' => L('Financial services'), 'retail' => L('Retail and e-commerce'), 'agency' => L('Agency'), 'hospitality' => L('Hospitality'), 'logistics' => L('Logistics'), 'other' => L('Other')],
        'lead_status' => ['new' => L('New'), 'working' => L('Working'), 'nurture' => L('Nurture'), 'qualified' => L('Qualified'), 'unfit' => L('Not a fit'), 'converted' => L('Converted')],
        'company_kind' => ['prospect' => L('Prospect'), 'customer' => L('Customer'), 'partner' => L('Partner'), 'vendor' => L('Vendor'), 'former' => L('Former customer')],
        'size' => ['1-10' => '1–10', '11-50' => '11–50', '51-200' => '51–200', '201-1000' => '201–1000', '1000+' => '1000+'],
        'channel' => ['call' => L('Phone call'), 'whatsapp' => L('WhatsApp'), 'email' => L('Email'), 'sms' => L('SMS')],
        'deal_status' => ['open' => L('Open'), 'won' => L('Won'), 'lost' => L('Lost')],
        'lost_reason' => ['price' => L('Price too high'), 'competitor' => L('Chose a competitor'), 'budget' => L('No budget'), 'timing' => L('Wrong time'), 'feature' => L('Something was missing'), 'silent' => L('Stopped replying'), 'other' => L('Other')],
        'activity_kind' => ['task' => L('Task'), 'call' => L('Call'), 'meeting' => L('Meeting'), 'email' => L('Email'), 'followup' => L('Follow-up')],
        'priority' => ['high' => L('High'), 'normal' => L('Normal'), 'low' => L('Low')],
        'activity_status' => ['open' => L('Open'), 'done' => L('Done')],
        'recur' => ['daily' => L('Every day'), 'weekly' => L('Every week'), 'monthly' => L('Every month')],
    ];
}

/**
 * Field: [label, type, more]. Types: text long email phone url money int date datetime select user ref bool tags.
 * more: req, max, list (choices), ref (module), ro (set by the program), show (column shown at first), group.
 */
function modules(): array
{
    static $m = null;
    if ($m) return $m;
    $owner = [L('Owner'), 'user', ['show' => 1]];
    $tags = [L('Tags'), 'tags', []];
    $about = [L('About'), 'long', []];
    $place = ['city' => [L('City'), 'text', ['max' => 100, 'group' => 'place']], 'state' => [L('State'), 'text', ['max' => 100, 'group' => 'place']], 'country' => [L('Country'), 'text', ['max' => 100, 'group' => 'place']]];
    $made = ['created_at' => [L('Created'), 'datetime', ['ro' => 1]], 'updated_at' => [L('Last change'), 'datetime', ['ro' => 1]]];
    $consent = ['no_email' => [L('Do not email'), 'bool', ['group' => 'consent']], 'no_call' => [L('Do not call'), 'bool', ['group' => 'consent']]];
    $m = [
        'leads' => ['one' => L('Lead'), 'many' => L('Leads'), 'add' => L('Add lead'), 'search' => ['name', 'company', 'email', 'phone', 'interest'], 'sort' => 'created_at', 'fields' => [
            'name' => [L('Name'), 'text', ['req' => 1, 'max' => 150, 'show' => 1]],
            'company' => [L('Company'), 'text', ['max' => 190, 'show' => 1]],
            'title' => [L('Job title'), 'text', ['max' => 120]],
            'phone' => [L('Phone'), 'phone', ['show' => 1]],
            'email' => [L('Email'), 'email', []],
            'status' => [L('Status'), 'select', ['list' => 'lead_status', 'show' => 1, 'default' => 'new']],
            'score' => [L('Score'), 'int', ['ro' => 1, 'show' => 1]],
            'source' => [L('Source'), 'select', ['list' => 'source', 'show' => 1]],
            'interest' => [L('Interested in'), 'text', ['max' => 190]],
            'value' => [L('Expected value'), 'money', ['show' => 1]],
            'owner_id' => $owner,
            'industry' => [L('Industry'), 'select', ['list' => 'industry']],
            'website' => [L('Website'), 'url', []],
            'campaign' => [L('Campaign'), 'text', ['max' => 190]],
        ] + $place + ['tags' => $tags] + $consent + ['about' => $about, 'converted_at' => [L('Converted on'), 'datetime', ['ro' => 1]]] + $made],
        'contacts' => ['one' => L('Contact'), 'many' => L('Contacts'), 'add' => L('Add contact'), 'search' => ['name', 'email', 'phone', 'title'], 'sort' => 'name', 'fields' => [
            'name' => [L('Name'), 'text', ['req' => 1, 'max' => 150, 'show' => 1]],
            'title' => [L('Job title'), 'text', ['max' => 120, 'show' => 1]],
            'company_id' => [L('Company'), 'ref', ['ref' => 'companies', 'show' => 1]],
            'phone' => [L('Phone'), 'phone', ['show' => 1]],
            'alt_phone' => [L('Second phone'), 'phone', []],
            'email' => [L('Email'), 'email', ['show' => 1]],
            'channel' => [L('Best way to reach'), 'select', ['list' => 'channel']],
            'reports_to' => [L('Reports to'), 'ref', ['ref' => 'contacts']],
            'owner_id' => $owner,
            'source' => [L('Source'), 'select', ['list' => 'source']],
            'birthday' => [L('Birthday'), 'date', []],
            'address' => [L('Address'), 'text', ['max' => 500, 'group' => 'place']],
        ] + $place + ['tags' => $tags] + $consent + ['about' => $about] + $made],
        'companies' => ['one' => L('Company'), 'many' => L('Companies'), 'add' => L('Add company'), 'search' => ['name', 'email', 'phone', 'gstin', 'city'], 'sort' => 'name', 'fields' => [
            'name' => [L('Name'), 'text', ['req' => 1, 'max' => 190, 'show' => 1]],
            'kind' => [L('Type'), 'select', ['list' => 'company_kind', 'show' => 1, 'default' => 'prospect']],
            'industry' => [L('Industry'), 'select', ['list' => 'industry', 'show' => 1]],
            'size' => [L('People'), 'select', ['list' => 'size']],
            'phone' => [L('Phone'), 'phone', ['show' => 1]],
            'email' => [L('Email'), 'email', []],
            'website' => [L('Website'), 'url', []],
            'gstin' => [L('GSTIN'), 'text', ['max' => 20]],
            'parent_id' => [L('Parent company'), 'ref', ['ref' => 'companies']],
            'owner_id' => $owner,
            'address' => [L('Address'), 'text', ['max' => 500, 'group' => 'place']],
        ] + $place + ['tags' => $tags, 'about' => $about] + $made],
        'deals' => ['one' => L('Deal'), 'many' => L('Deals'), 'add' => L('Add deal'), 'search' => ['name', 'competitor'], 'sort' => 'created_at', 'fields' => [
            'name' => [L('Name'), 'text', ['req' => 1, 'max' => 190, 'show' => 1]],
            'company_id' => [L('Company'), 'ref', ['ref' => 'companies', 'show' => 1]],
            'contact_id' => [L('Contact'), 'ref', ['ref' => 'contacts']],
            'value' => [L('Value'), 'money', ['show' => 1]],
            'pipeline_id' => [L('Pipeline'), 'pipeline', ['req' => 1]],
            'stage_id' => [L('Stage'), 'stage', ['req' => 1, 'show' => 1]],
            'chance' => [L('Chance %'), 'int', ['min' => 0, 'maxv' => 100]],
            'close_date' => [L('Expected close'), 'date', ['show' => 1]],
            'owner_id' => $owner,
            'source' => [L('Source'), 'select', ['list' => 'source']],
            'competitor' => [L('Competitor'), 'text', ['max' => 190]],
            'tags' => $tags, 'about' => $about,
            'status' => [L('Status'), 'select', ['list' => 'deal_status', 'ro' => 1]],
            'lost_reason' => [L('Lost because'), 'select', ['list' => 'lost_reason', 'ro' => 1]],
            'closed_at' => [L('Closed on'), 'datetime', ['ro' => 1]],
        ] + $made],
        'activities' => ['one' => L('Activity'), 'many' => L('Activities'), 'add' => L('Add activity'), 'search' => ['subject', 'outcome', 'place'], 'sort' => 'due_at', 'fields' => [
            'kind' => [L('Type'), 'select', ['list' => 'activity_kind', 'show' => 1, 'default' => 'task', 'req' => 1]],
            'subject' => [L('Subject'), 'text', ['req' => 1, 'max' => 190, 'show' => 1]],
            'due_at' => [L('Due'), 'datetime', ['show' => 1]],
            'end_at' => [L('Ends'), 'datetime', []],
            'priority' => [L('Priority'), 'select', ['list' => 'priority', 'show' => 1, 'default' => 'normal']],
            'owner_id' => $owner,
            'place' => [L('Place or link'), 'text', ['max' => 255]],
            'remind' => [L('Remind before (minutes)'), 'int', ['min' => 0, 'maxv' => 20160]],
            'recur' => [L('Repeats'), 'select', ['list' => 'recur']],
            'about' => $about,
            'module' => [L('Linked to'), 'module', []], 'record_id' => [L('Record'), 'link', []],
            'status' => [L('Status'), 'select', ['list' => 'activity_status', 'ro' => 1, 'show' => 1]],
            'outcome' => [L('What happened'), 'long', ['ro' => 1]],
            'done_at' => [L('Done on'), 'datetime', ['ro' => 1]],
        ] + $made],
    ];
    return $m;
}

/** Areas of the rights grid that are not record modules. */
function areas(): array
{
    return ['reports' => [L('Reports'), ['see', 'download']], 'people' => [L('People and rights'), ['see', 'edit']], 'settings' => [L('Settings'), ['see', 'edit']], 'log' => [L('Activity log'), ['see', 'download']]];
}

function mod(string $m): array
{
    return modules()[$m] ?? fail(L('This page does not exist.'), 404);
}

/** Built-in fields plus the organisation's own fields. */
function fields_of(string $m): array
{
    static $c = [];
    $k = org_id() . $m;
    if (isset($c[$k])) return $c[$k];
    $f = mod($m)['fields'];
    $own = [];
    foreach (rows('SELECT * FROM fields WHERE org_id=? AND module=? ORDER BY pos, id', [org_id(), $m]) as $r) {
        $own['x_' . $r['name']] = [$r['label'], $r['type'], ['own' => 1] + (str_starts_with($r['name'], 'i_') && !$own ? ['show' => 1] : []) + ['req' => (int) $r['required'], 'opts' => unjs($r['options']), 'max' => 500]];
    }
    // What the trade asks comes right after the amount, before the general fields.
    $at = in_array($m, ['leads', 'deals'], true) ? array_search('value', array_keys($f), true) + 1 : count($f);
    $f = array_slice($f, 0, $at, true) + $own + array_slice($f, $at, null, true);
    // Customers are people here: what is about their company stays out of the way, the data stays where it is.
    if (!has_companies()) foreach (['leads' => ['company', 'title', 'industry', 'website'], 'contacts' => ['company_id', 'title', 'reports_to'], 'deals' => ['company_id']][$m] ?? [] as $x) $f[$x][2] = ['hide' => 1] + $f[$x][2];
    if ($m === 'deals' && !has_companies()) $f['contact_id'][2]['show'] = 1;
    return $c[$k] = $f;
}

function default_roles(): array
{
    $all = fn($s) => ['acts' => ACTS, 'scope' => $s];
    $five = fn($x) => array_fill_keys(['leads', 'contacts', 'companies', 'deals', 'activities'], $x);
    return [
        [L('Owner'), 1, []],
        [L('Sales manager'), 0, $five($all('team')) + ['reports' => ['acts' => ['see', 'download']], 'people' => ['acts' => ['see']]]],
        [L('Sales person'), 0, $five(['acts' => ['see', 'add', 'edit'], 'scope' => 'own']) + ['reports' => ['acts' => ['see']]]],
        [L('Viewer'), 0, $five(['acts' => ['see'], 'scope' => 'all']) + ['reports' => ['acts' => ['see']]]],
    ];
}

/* ---------- rights ---------- */

function perms(): array
{
    $me = $GLOBALS['ME'];
    if (!empty($me['is_owner'])) return ['*' => 1];
    return $me['perms'] ? unjs($me['perms']) : unjs($me['role_perms']);
}
function can(string $area, string $act = 'see'): bool
{
    $p = perms();
    return isset($p['*']) || in_array($act, $p[$area]['acts'] ?? [], true);
}
function need(string $area, string $act = 'see'): void
{
    if (!can($area, $act)) fail(L('You do not have the right to do this.'), 403);
}
function scope(string $m): string
{
    $p = perms();
    return isset($p['*']) ? 'all' : ($p[$m]['scope'] ?? 'own');
}
/** People whose records the signed-in person may see when the scope is "team". */
function team_ids(): array
{
    static $c = [];
    $me = $GLOBALS['ME'];
    return $c[$me['id']] ??= (function () use ($me) {
        $all = rows('SELECT id, team_id, manager_id FROM users WHERE org_id=?', [org_id()]);
        $ids = [(int) $me['id']];
        foreach ($all as $u) if ($me['team_id'] && $u['team_id'] == $me['team_id']) $ids[] = (int) $u['id'];
        do {
            $n = count($ids);
            foreach ($all as $u) if (in_array((int) $u['manager_id'], $ids, true)) $ids[] = (int) $u['id'];
            $ids = array_values(array_unique($ids));
        } while (count($ids) > $n);
        return $ids;
    })();
}
/** WHERE part that keeps a query inside the organisation and inside what this person may see. */
function wall(string $m, string $a = ''): array
{
    $a = $a ? "$a." : '';
    $me = (int) $GLOBALS['ME']['id'];
    return match (scope($m)) {
        'all' => ["{$a}org_id=?", [org_id()]],
        'team' => ["{$a}org_id=? AND ({$a}owner_id IN (" . marks(team_ids()) . ") OR ({$a}owner_id IS NULL AND {$a}created_by=?))", [org_id(), ...team_ids(), $me]],
        default => ["{$a}org_id=? AND ({$a}owner_id=? OR ({$a}owner_id IS NULL AND {$a}created_by=?))", [org_id(), $me, $me]],
    };
}
/** One record the person may use, or an error. */
function rec(string $m, int|string|null $id, string $act = 'see', bool $bin = false): array
{
    mod($m);
    need($m, $act);
    [$w, $p] = wall($m);
    return row("SELECT * FROM $m WHERE id=? AND $w" . ($bin ? '' : ' AND deleted_at IS NULL'), [(int) $id, ...$p]) ?? fail(L('This record is not there, or you may not see it.'), 404);
}
