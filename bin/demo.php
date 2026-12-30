<?php
/* php bin/demo.php [business type] : fills an EMPTY database with a made-up company. All names, numbers and emails are invented. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/boot.php';
$ORG = $ME = null;
if (val('SELECT COUNT(*) FROM orgs')) { fwrite(STDERR, "The database already has data. Nothing was done.\n"); exit(1); }
mt_srand(7);
$pick = fn(array $a) => $a[mt_rand(0, count($a) - 1)];
$ago = fn(float $d) => now((int) (-$d * 86400));
$pass = password_hash('demo-login-2026', PASSWORD_DEFAULT);

$K = $argv[1] ?? 'other';
$T = industries()[$K] ?? exit("Business types: " . implode(' ', array_keys(industries())) . "\n");
$solo = !empty($T['solo']);
$title = ['other' => 'Kestrel Workspaces', 'realestate' => 'Palm Grove Realty', 'education' => 'Brightpath Institute', 'health' => 'Lotusleaf Clinics', 'it' => 'Cloudnest Software', 'manufacturing' => 'Ironvale Components', 'finance' => 'Harborlight Finserv', 'retail' => 'Mangotree Wholesale', 'agency' => 'Paperkite Studio', 'hospitality' => 'Coral Court Hotels', 'logistics' => 'Swiftarrow Logistics', 'automobile' => 'Redwood Motors', 'travel' => 'Bluelagoon Holidays', 'events' => 'Starlit Events', 'construction' => 'Stonebridge Interiors', 'recruitment' => 'Peoplebridge Staffing', 'legal' => 'Clearledger Advisors', 'fitness' => 'Pulsepoint Fitness', 'solar' => 'Sunharvest Energy', 'telecom' => 'Netweave Systems', 'ngo' => 'Seedling Trust'][$K];
set_user(make_org(['org' => $title, 'industry' => $K, 'name' => 'Rohan Deshmukh', 'email' => 'owner@kestrel.example', 'phone' => '+91 90000 00001', 'pass' => $pass]));
upd('orgs', ['trial_ends' => now(9 * 86400 + 7200)], 'id=?', [org_id()]);
$role = array_column(rows('SELECT id, name FROM roles WHERE org_id=?', [org_id()]), 'id', 'name');
$west = add('teams', ['name' => 'West']); $south = add('teams', ['name' => 'South']);
$U = [(int) $ME['id']];
foreach ([['Neha Kulkarni', 'manager', 'Sales manager', $west], ['Arjun Nair', 'arjun', 'Sales person', $south], ['Farah Sheikh', 'farah', 'Sales person', $west], ['Vikram Rao', 'vikram', 'Sales person', $south], ['Isha Bansal', 'viewer', 'Viewer', null]] as [$n, $e, $r, $tm])
    $U[] = add('users', ['role_id' => $role[$r], 'team_id' => $tm, 'name' => $n, 'email' => "$e@kestrel.example", 'pass' => $pass, 'job' => $r, 'lang' => 'en', 'created_at' => now()]);
$S = [$U[1], $U[2], $U[3], $U[4]];
$p2 = 0;
if ($K === 'other') {
add('fields', ['module' => 'leads', 'name' => 'seats', 'label' => 'Seats needed', 'type' => 'int', 'options' => '[]', 'required' => 0, 'pos' => 0]);
add('fields', ['module' => 'deals', 'name' => 'site', 'label' => 'Site visit done', 'type' => 'bool', 'options' => '[]', 'required' => 0, 'pos' => 0]);
add('pipelines', ['name' => 'Maintenance contracts', 'pos' => 1]);

$p2 = (int) val("SELECT id FROM pipelines WHERE name='Maintenance contracts'");
foreach ([['Request', 'open', 20, 7], ['Site check', 'open', 45, 10], ['Quote', 'open', 70, 10], ['Signed', 'won', 100, 0], ['Lost', 'lost', 0, 0]] as $i => [$n, $k, $c, $r]) add('stages', ['pipeline_id' => $p2, 'name' => $n, 'kind' => $k, 'chance' => $c, 'rot_days' => $r, 'pos' => $i]);
}

$city = [['Pune', 'Maharashtra'], ['Mumbai', 'Maharashtra'], ['Nashik', 'Maharashtra'], ['Bengaluru', 'Karnataka'], ['Hyderabad', 'Telangana'], ['Chennai', 'Tamil Nadu'], ['Kochi', 'Kerala'], ['Ahmedabad', 'Gujarat']];
$first = ['Aditi', 'Kabir', 'Meera', 'Sanjay', 'Tanvi', 'Imran', 'Pooja', 'Rahul', 'Lakshmi', 'Dev', 'Anita', 'Joseph', 'Sneha', 'Harsh', 'Zoya', 'Nikhil', 'Rekha', 'Omkar', 'Divya', 'Manish', 'Gauri', 'Yusuf', 'Kavya', 'Tejas'];
$last = ['Joshi', 'Menon', 'Patil', 'Reddy', 'Shah', 'Khan', 'Iyer', 'Gupta', 'Fernandes', 'Chavan', 'Bose', 'Pillai', 'Mehta', 'Sawant', 'Verma', 'Naidu'];
$job = ['Admin head', 'Facilities manager', 'Founder', 'Purchase manager', 'Operations head', 'Office manager', 'Project lead', 'HR head'];
$who = function () use (&$used, $pick, $first, $last) { do $n = $pick($first) . ' ' . $pick($last); while (isset($used[$n])); $used[$n] = 1; return $n; };
$tel = fn() => sprintf('+91 %05d %05d', mt_rand(90000, 90009), mt_rand(0, 99999));
$ind = ['it', 'realestate', 'education', 'health', 'manufacturing', 'finance', 'retail', 'agency', 'hospitality', 'logistics'];
$src = ['website', 'website', 'referral', 'google', 'google', 'facebook', 'linkedin', 'whatsapp', 'call', 'event', 'partner'];
$want = ['Office fit-out', 'Ergonomic chairs', 'Meeting pods', 'Height-adjustable desks', 'Acoustic panels', 'Reception furniture', 'Cafeteria seating', 'Annual maintenance'];

$cn = ['Bluepeak Software', 'Saffron Realty', 'Nalanda Coaching', 'Orbit Diagnostics', 'Tessell Metals', 'Harbour Finserv', 'Little Banyan Retail', 'Copperleaf Studio', 'Monsoon Hotels', 'Quickhaul Logistics', 'Vertex Cloud Labs', 'Greenfield Estates',
    'Prism Academy', 'Carewell Clinics', 'Anvil Auto Parts', 'Lotus Capital', 'Papertrail Books', 'Northlight Media', 'Coral Bay Resorts', 'Sprint Couriers', 'Datamint Analytics', 'Skyline Habitat', 'Bright Slate Schools', 'Everline Pharma', 'Forge & Field', 'Tidewater Insurance', 'Mango Street Foods', 'Inkwell Creative', 'Hilltop Stays', 'Railhead Freight',
    'Bluepeak Software Kochi', 'Zenith Robotics'];
if ($K !== 'other') $want = $T['offer'];
$usual = $K === 'other' ? [] : array_combine($T['offer'], $T['price']);
$amount = function (string $what) use ($usual) { $v = $usual[$what] * mt_rand(80, 130) / 100; $r = 10 ** max(2, (int) log10($v) - 1); return round($v / $r) * $r; }; // near the usual price
$num = ['Quantity' => [50, 4000], 'Marks %' => [52, 96], 'Scholarship %' => [0, 25], 'Discount %' => [2, 15], 'Our fee %' => [8, 15], 'Users' => [10, 400], 'Users needed' => [10, 400], 'Nights' => [2, 9], 'Adults' => [2, 6], 'Children' => [0, 3], 'Travellers' => [2, 9], 'Years' => [3, 20], 'Rooms' => [2, 40], 'Guests' => [40, 600], 'Items' => [5, 80], 'Months' => [3, 12], 'Openings' => [1, 25], 'Profiles sent' => [2, 14], 'Instalments' => [1, 6], 'Speed (Mbps)' => [50, 500], 'System size (kW)' => [3, 100], 'Points needed' => [4, 60], 'Weight (tonnes)' => [2, 25], 'Trips each month' => [4, 60], 'Carpet area (sq ft)' => [480, 2400], 'Area (sq ft)' => [600, 9000], 'Roof area (sq ft)' => [300, 5000]];
$txt = ['Preferred area' => ['Baner', 'Wakad', 'Hinjewadi', 'Kharadi'], 'Project' => ['Palm Grove', 'Lakeside Enclave', 'Central Arcade'], 'Unit number' => ['A-1204', 'B-703', 'C-501', 'D-1102'], 'Course' => $T['offer'], 'Product' => $T['offer'], 'Products wanted' => $T['offer'], 'Model' => $T['offer'], 'Role' => $T['offer'], 'Roles to fill' => $T['offer'], 'Batch or session' => ['June 2027', 'January 2027', 'Weekend batch'], 'Last class passed' => ['Class 10', 'Class 12', 'Graduate'], 'Preferred doctor' => ['Dr. Rane', 'Dr. Mathew', 'Dr. Sethi'], 'Doctor' => ['Dr. Rane', 'Dr. Mathew', 'Dr. Sethi'], 'Present software' => ['Spreadsheets', 'An old desktop program', 'None'], 'Material or grade' => ['EN8', 'SS 304', 'ABS', 'Mild steel'], 'From' => ['Pune', 'Mumbai', 'Chennai'], 'To' => ['Delhi', 'Hyderabad', 'Kochi'], 'Goods' => ['Auto parts', 'Garments', 'Medicines'], 'Destination' => ['Kerala', 'Dubai', 'Kashmir', 'Bali'], 'Venue' => ['Garden lawn', 'City hall', 'Lakeside resort'], 'Theme' => ['Marigold evening', 'Classic white', 'Folk'], 'Hall' => ['Main hall', 'Terrace', 'Board room'], 'Trainer' => ['Coach Dev', 'Coach Riya'], 'Panel brand' => ['Brand A', 'Brand B'], 'Variant and colour' => ['Top variant, white', 'Middle variant, grey'], 'Monthly need' => ['200 cartons', '50 cartons'], 'Area served' => ['Pune city', 'Nashik district'], 'Work place' => ['Pune', 'Bengaluru', 'Remote'], 'Site address' => ['Baner Road, Pune', 'MIDC, Nashik', 'Link Road, Mumbai']];
$more = function (string $m) use ($T, $num, $txt, $pick, $who, $tel) {
    $o = [];
    foreach ($T[$m] as $line) {
        [$l, $ty, $op] = explode('|', $line) + [2 => ''];
        $v = match ($ty) { 'select' => $pick(array_map('trim', explode(',', $op))), 'bool' => mt_rand(0, 1), 'date' => local_date('today +' . mt_rand(6, 120) . ' days'), 'int' => isset($num[$l]) ? mt_rand(...$num[$l]) : null, 'phone' => $tel(), 'text' => $l === 'Parent name' ? $who() : (isset($txt[$l]) ? $pick($txt[$l]) : null), default => null };
        if ($v !== null) $o['x_i_' . substr(trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($l)), '_'), 0, 36)] = $v;
    }
    return $o;
};
$called = function (int $c, string $o) use ($K, $solo) { return $K === 'other' ? $o . ', ' . mt_rand(2, 24) * 5 . ' seats' : $o . ($solo ? '' : ', ' . val('SELECT name FROM companies WHERE id=?', [$c])); };
if ($K !== 'other') foreach ($cn as $i => &$n) $n = strtok($n, ' ') . ' ' . ['Industries', 'Enterprises', 'Group', 'Traders', 'Ventures', 'Corporation', 'Associates'][$i % 7];
unset($n);
$C = $P = [];
foreach ($cn as $i => $n) {
    [$c, $st] = $pick($city);
    $slug = preg_replace('/[^a-z]/', '', strtolower($n));
    $C[] = $id = save_rec('companies', ['name' => $n, 'kind' => 'prospect', 'industry' => $ind[$i % 10], 'size' => $pick(['11-50', '51-200', '201-1000', '1-10']), 'phone' => $tel(), 'email' => "office@$slug.example", 'website' => "https://$slug.example", 'city' => $c, 'state' => $st, 'country' => 'India', 'owner_id' => $S[$i % 4], 'tags' => $i % 5 ? '' : 'Key account'], null, true);
    put('companies', $id, ['created_at' => $ago(400 - $i * 9)]);
    for ($k = 0; $k < ($solo ? 3 : 1 + ($i % 3)); $k++) {
        $w = $who();
        $P[$id][] = $x = save_rec('contacts', ['name' => $w, 'title' => $solo ? '' : $pick($job), 'company_id' => $solo ? null : $id, 'phone' => $tel(), 'email' => strtolower(str_replace(' ', '.', $w)) . ($solo ? '@mail.example' : "@$slug.example"), 'channel' => $pick(['call', 'whatsapp', 'email']), 'city' => $c, 'state' => $st, 'country' => 'India', 'owner_id' => $S[$i % 4], 'reports_to' => $k && !$solo ? $P[$id][0] : null], null, true);
        put('contacts', $x, ['created_at' => $ago(380 - $i * 9)]);
    }
}
put('companies', $C[30], ['parent_id' => $C[0]]);
$one = fn(int $c) => $solo ? $pick($P[$c]) : $P[$c][0]; // who the deal is with

$stage = rows('SELECT * FROM stages WHERE org_id=? AND pipeline_id<>? ORDER BY pos', [org_id(), $p2]);
$n_open = count($stage) - 2;
$won = $stage[$n_open]; $lost = $stage[$n_open + 1];
// Closed deals over the last twelve months, a little better each quarter
$D = [];
for ($i = 0; $i < 74; $i++) {
    $age = 355 * (1 - ($i / 74) ** 0.6) + mt_rand(0, 6);
    $c = $C[mt_rand(0, 29)];
    $own = $S[[0, 1, 1, 2, 2, 2, 3][$i % 7]];
    $D[] = $id = save_rec('deals', ($K === 'other' ? [] : $more('deals')) + ['name' => $called($c, $o = $pick($want)), 'company_id' => $solo ? null : $c, 'contact_id' => $one($c), 'value' => $K === 'other' ? mt_rand(6, 48) * 12500 + ($i * 2200) : $amount($o), 'owner_id' => $own, 'source' => $pick($src), 'close_date' => substr($ago($age), 0, 10)], null, true);
    $w = mt_rand(0, 99) < ($i > 62 ? 84 : 56);
    $e = $w ? $won : $lost;
    $long = mt_rand(12, 60);
    put('deals', $id, ['stage_id' => $e['id'], 'status' => $e['kind'], 'chance' => $e['chance'], 'closed_at' => $ago($age), 'created_at' => $ago($age + $long), 'updated_at' => $ago($age), 'stage_since' => $ago($age)] + ($w ? [] : ['lost_reason' => $pick(['price', 'price', 'competitor', 'budget', 'timing', 'silent']), 'competitor' => $pick(['', ...($K === 'other' ? ['Urban Desk Co', 'Workline Interiors'] : ['Another provider nearby', 'A cheaper online seller']), ''])]));
    upd('deal_moves', ['at' => $ago($age + $long)], 'org_id=? AND deal_id=?', [org_id(), $id]);
    add('deal_moves', ['deal_id' => $id, 'from_id' => $stage[$n_open - 1]['id'], 'to_id' => $e['id'], 'user_id' => $own, 'value' => 0, 'at' => $ago($age)]);
    if ($w) upd('companies', ['kind' => 'customer'], 'id=? AND org_id=?', [$c, org_id()]);
}
// Open deals
$open = [];
foreach (array_slice([11, 9, 7, 4, 3], 0, $n_open) as $si => $n) for ($i = 0; $i < $n; $i++) {
    $c = $C[mt_rand(0, 31)];
    $in = mt_rand(1, $i % 4 ? 7 : 18);
    $open[] = $id = save_rec('deals', ($K === 'other' ? ['x_site' => $si > 1 ? 1 : 0] : $more('deals')) + ['name' => $called($c, $o = $pick($want)), 'company_id' => $solo ? null : $c, 'contact_id' => $one($c), 'value' => $K === 'other' ? mt_rand(8, 72) * 12500 : $amount($o), 'stage_id' => $stage[$si]['id'], 'owner_id' => $S[mt_rand(0, 3)], 'source' => $pick($src), 'close_date' => local_date(sprintf('today %+d days', mt_rand(-4, 95))), 'competitor' => $i % 4 || $K !== 'other' ? '' : 'Urban Desk Co'], null, true);
    put('deals', $id, ['created_at' => $ago($in + 9 * $si + 3), 'stage_since' => $ago($in)]);
}
if ($p2) foreach ([0, 1, 2] as $si) for ($i = 0; $i < 4 - $si; $i++) save_rec('deals', ['name' => 'Yearly maintenance, ' . $pick(['Pune', 'Mumbai', 'Kochi']) . ' office', 'company_id' => $c = $C[mt_rand(0, 29)], 'contact_id' => $P[$c][0], 'value' => mt_rand(4, 14) * 10000, 'pipeline_id' => $p2, 'stage_id' => val('SELECT id FROM stages WHERE pipeline_id=? AND pos=?', [$p2, $si]), 'owner_id' => $pick($S), 'close_date' => local_date('today +' . mt_rand(5, 60) . ' days')], null, true);

// Leads
$L = [];
for ($i = 0; $i < 96; $i++) {
    [$c, $st] = $pick($city);
    $n = $who();
    $age = $i < 74 ? mt_rand(2, 88) : mt_rand(0, 40) / 10;
    $status = $age < 4 ? 'new' : $pick(['working', 'working', 'nurture', 'qualified', 'unfit', 'converted', 'converted']);
    $L[] = $id = save_rec('leads', ($K === 'other' ? ['x_seats' => mt_rand(2, 40) * 5] : $more('leads')) + ['name' => $n, 'company' => !$solo && mt_rand(0, 4) ? $pick(['Ashva', 'Peepal', 'Triton', 'Kaveri', 'Nimbus', 'Marigold', 'Sahyadri', 'Lantern']) . ' ' . $pick(['Tech', 'Homes', 'Institute', 'Labs', 'Works', 'Finance', 'Stores', 'Travels']) : '', 'title' => $solo ? '' : $pick($job), 'phone' => $tel(), 'email' => mt_rand(0, 3) ? strtolower(str_replace(' ', '.', $n)) . '@mail.example' : '',
        'status' => $status === 'converted' ? 'qualified' : $status, 'source' => $pick($src), 'interest' => $w = $pick($want), 'value' => mt_rand(0, 3) ? ($K === 'other' ? mt_rand(4, 60) * 12500 : $amount($w)) : '', 'industry' => $pick($ind), 'city' => $c, 'state' => $st, 'country' => 'India', 'owner_id' => $S[$i % 4], 'tags' => mt_rand(0, 5) ? '' : 'Expo 2026'], null, true);
    put('leads', $id, ['created_at' => $ago($age), 'updated_at' => $ago($age * .6)] + ($status === 'converted' ? ['status' => 'converted', 'converted_at' => $ago($age * .5), 'deal_id' => $D[mt_rand(60, 73)]] : []));
}
// Activities: some done, some late, some to come
$say = ['call' => ['Call about the quote', 'First call', 'Ask about the floor plan', 'Check the budget'], 'meeting' => ['Site visit', 'Showroom visit', 'Review the layout'], 'email' => ['Send the brochure', 'Send the revised quote'], 'followup' => ['Follow up on the proposal', 'Ask for the decision'], 'task' => ['Prepare the 3D layout', 'Get the fabric samples', 'Check stock with the factory']];
if ($K !== 'other') { $say = array_fill_keys(array_keys($say), $T['steps']); }
$did = $K !== 'other' ? ['Spoke for ten minutes. They will decide this week.', 'Not reachable, tried twice.', 'Liked it. Asked for a better price.', 'Wants to talk at home first and call back.', 'Shared the details. Two questions to answer.'] : ['Spoke for ten minutes. They want delivery before the new floor opens.', 'Not reachable, tried twice.', 'Liked the samples. Asked for a second price without installation.', 'Decision sits with the finance head now.', 'Shared the layout. Two changes asked for.'];
for ($i = 0; $i < 190; $i++) {
    $k = $pick(['call', 'call', 'meeting', 'email', 'followup', 'task']);
    $past = $i < 130;
    [$m, $r] = $i % 5 < 3 ? ['deals', $past && $i % 2 ? $pick($D) : $pick(array_slice($open, 0, 24))] : ['leads', $pick(array_slice($L, 0, 74))];
    $o = (int) val("SELECT owner_id FROM $m WHERE id=?", [$r]);
    $d = $past ? -mt_rand(1, 60) : mt_rand(-2, 12);
    $due = local("today " . sprintf("%+d", $d) . " days " . mt_rand(10, 18) . ':' . $pick(['00', '15', '30', '45']));
    $id = save_rec('activities', ['kind' => $k, 'subject' => $pick($say[$k]), 'due_at' => $due, 'end_at' => $k === 'meeting' ? gmdate('Y-m-d H:i:s', strtotime($due) + 3600) : null, 'owner_id' => $i % 9 ? $o : $U[0], 'module' => $m, 'record_id' => $r, 'priority' => $pick(['normal', 'normal', 'high', 'low']), 'remind' => 30], null, true);
    if ($past) put('activities', $id, ['status' => 'done', 'done_at' => gmdate('Y-m-d H:i:s', strtotime($due) + 1200), 'outcome' => $pick($did)]);
}
foreach ($K !== 'other' ? [['call', $T['steps'][0], '10:30'], ['meeting', $T['steps'][2], '12:00'], ['followup', $T['steps'][4], '15:15'], ['task', $T['steps'][3], '17:00']] : [['call', 'Call back about 40 chairs', '10:30'], ['meeting', 'Showroom visit with the admin team', '12:00'], ['followup', 'Ask for the decision', '15:15'], ['task', 'Prepare the 3D layout', '17:00']] as [$k, $s, $h]) save_rec('activities', ['kind' => $k, 'subject' => $s, 'due_at' => local("today $h"), 'owner_id' => $U[0], 'module' => 'deals', 'record_id' => $pick($open), 'priority' => $k === 'call' ? 'high' : 'normal', 'remind' => 15], null, true);
foreach (array_slice($open, 0, 12) as $id) add('notes', ['module' => 'deals', 'record_id' => $id, 'user_id' => $pick($S), 'body' => $pick($K === 'other' ? ['They compare us with one more vendor. Delivery time matters more than price.', 'Finance needs a split payment. Ask the owner before promising anything.', 'Wants the grey fabric, not the blue one.'] : ['Comparing us with one more name. Speed matters more than price.', 'Asked to pay in two parts. Check with the owner first.', 'Best time to call is after 6 in the evening.']), 'at' => $ago(mt_rand(1, 9))]);
for ($i = -11; $i <= 1; $i++) foreach ($S as $j => $u) add('targets', ['user_id' => $u, 'month' => (new DateTimeImmutable('first day of this month', tz()))->modify("$i months")->format('Y-m'), 'amount' => $K === 'other' ? [500000, 400000, 450000, 350000][$j] : round(array_sum(array_column(rows("SELECT value FROM deals WHERE org_id=? AND status='won'", [org_id()]), 'value')) / 48 * [1.3, 1, 1.2, .8][$j], -3)]);
add('forms', ['token' => bin2hex(random_bytes(12)), 'name' => 'Website enquiry', 'active' => 1, 'created_at' => now(), 'conf' => js(['title' => $K === 'other' ? 'Plan your new office' : 'Ask ' . $title, 'line' => 'Tell us what you need. A person from our team will call you.', 'button' => 'Ask for a call', 'thanks' => '', 'consent' => 'You may call or message me about this enquiry.', 'source' => 'website', 'owner_id' => null, 'fields' => [['k' => 'name', 'req' => true], ['k' => 'phone', 'req' => true], ['k' => 'email', 'req' => false], ...($K === 'other' ? [['k' => 'x_seats', 'req' => false]] : []), ['k' => 'about', 'req' => false]]])]);
save_org_set(['assign' => ['mode' => 'turn', 'users' => $S]]);
q('DELETE FROM audit WHERE org_id=?', [org_id()]);
q('DELETE FROM notices WHERE org_id=?', [org_id()]);
echo "Demo ready. Login: owner@kestrel.example (also manager@, arjun@, farah@, vikram@, viewer@). Password: demo-login-2026\n";
