<?php
/* Which business types a client may use. Runs on the server only; the client cannot change it.
 *   php bin/kind.php                              all companies and what they have
 *   php bin/kind.php <login email> health         only this one, and switches the company to it
 *   php bin/kind.php <login email> health,retail  these, the owner chooses between them in Settings
 *   php bin/kind.php <login email> all            every type
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/boot.php';
$stop = function (string $m) { fwrite(STDERR, $m . "\n"); exit(1); };
$ORG = $ME = null;
if (count($argv) < 3) {
    foreach (rows('SELECT * FROM orgs ORDER BY id') as $ORG) echo "$ORG[id]  $ORG[name]  now: " . org_set('industry', 'other') . '  may use: ' . (count(kinds_open()) === count(industries()) ? 'all' : implode(', ', array_keys(kinds_open()))) . "\n";
    exit;
}
$ORG = row('SELECT o.* FROM orgs o JOIN users u ON u.org_id=o.id WHERE u.email=?', [strtolower($argv[1])]) ?? $stop('No company with this login.');
$k = $argv[2] === 'all' ? array_keys(industries()) : array_values(array_unique(array_filter(array_map('trim', explode(',', $argv[2])))));
if (!$k || array_diff($k, array_keys(industries()))) $stop('Unknown business type. Known: ' . implode(', ', array_keys(industries())));
tx(function () use ($k) {
    if (!in_array(org_set('industry', 'other'), $k, true)) { apply_industry($k[0], $GLOBALS['ORG']['lang']); $s = unjs($GLOBALS['ORG']['settings']); unset($s['companies']); upd('orgs', ['settings' => js($s)], 'id=?', [org_id()]); $GLOBALS['ORG']['settings'] = js($s); }
    save_org_set(['kinds' => $k]);
});
echo "$ORG[name] may use: " . implode(', ', $k) . "\n";
