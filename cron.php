<?php
/* Run every hour: php cron.php. Backup once a day, plan reminders, old data clean-up. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/app/boot.php';
$ORG = $ME = null;
q('DELETE FROM sessions WHERE expires_at<?', [now()]);
q('DELETE FROM codes WHERE expires_at<?', [now()]);
q('DELETE FROM done_calls WHERE at<?', [now(-30 * 86400)]);

if (!cfg('demo') && !glob(STORE . '/backup/crm-' . gmdate('Ymd') . '-*.bak')) echo 'backup ', basename(backup_run((int) cfg('backup_keep', 14))), "\n";

// Reminder mails 7, 3 and 1 days before the end and on the last day. They go from Auxora's own mail account.
if (!cfg('demo') && !own_copy() && ($mail = server_mail())) foreach (rows("SELECT * FROM orgs WHERE id>1 AND kind<>'free' AND state='active' AND delete_on IS NULL") as $o) {
    $ORG = $o;
    $z = tz();
    $end = (new DateTimeImmutable(plan_ends(), new DateTimeZone('UTC')))->setTimezone($z);
    $days = (int) (new DateTimeImmutable('today', $z))->diff($end->setTime(0, 0))->format('%r%a');
    $ref = "{$end->format('Y-m-d')}:$days";
    if (!in_array($days, [7, 3, 1, 0], true) || val("SELECT id FROM mails WHERE org_id=? AND kind='plan' AND ref=?", [$o['id'], $ref])) continue;
    $LANG = $o['lang'];
    $title = $days ? t('Your Auxora CRM plan ends in {n} days', ['n' => $days]) : t('Your Auxora CRM plan ends today');
    foreach (rows('SELECT u.email FROM users u JOIN roles r ON r.id=u.role_id WHERE u.org_id=? AND u.active=1 AND r.is_owner=1', [$o['id']]) as $u) try {
        send_mail($u['email'], $title, letter($title, [t('After {date} you can still read, print and download everything. Nothing is deleted.', ['date' => $end->format('d M Y')])], [t('Open Auxora CRM'), base_url() . '/app#/settings/plan']), $mail);
        ins('mails', ['org_id' => $o['id'], 'kind' => 'plan', 'ref' => $ref, 'at' => now()]);
    } catch (Throwable $e) { error_log('plan mail: ' . $e->getMessage()); }
}

// Accounts an owner asked to delete: a mail 3 days before, then everything goes after 30 days. The daily backup above ran first; old backups end after backup_keep days.
if (!cfg('demo') && !own_copy()) foreach (rows('SELECT * FROM orgs WHERE id>1 AND delete_on IS NOT NULL') as $o) {
    $ORG = $o;
    $LANG = $o['lang'];
    $left = strtotime($o['delete_on'] . ' UTC') - time();
    $to = array_column(owners_of((int) $o['id']), 'email');
    $date = (new DateTimeImmutable(delete_day($o)))->format('d M Y');
    if ($left <= 0) {
        if (!org_erase((int) $o['id'])) continue;
        echo "deleted account {$o['id']}\n";
        $say = [t('Your Auxora CRM account is deleted'), [t('All records, files and logins of {org} are deleted. Copies in our backups are gone after {n} days.', ['org' => $o['name'], 'n' => (int) cfg('backup_keep', 14)])]];
    } elseif ($left <= 3 * 86400 && !val("SELECT id FROM mails WHERE org_id=? AND kind='delete' AND ref=?", [$o['id'], $o['delete_on']])) {
        $say = [t('Your Auxora CRM account is deleted on {date}', ['date' => $date]), [t('After that day nobody can bring the records of {org} back. To stop it, sign in and press "Keep my account".', ['org' => $o['name']])], [t('Open Auxora CRM'), base_url() . '/app#/settings/plan']];
        ins('mails', ['org_id' => $o['id'], 'kind' => 'delete', 'ref' => $o['delete_on'], 'at' => now()]);
    } else continue;
    $ORG = null;
    if ($mail = server_mail()) foreach ($to as $e) try { send_mail($e, $say[0], letter(...$say), $mail); } catch (Throwable $x) { error_log('delete mail: ' . $x->getMessage()); }
}
$ORG = null;

// Auxora's own address: the public demo databases are made at the first run and again every night (20:00 UTC, 1:30 in India).
if (cfg('landing') && is_file(ROOT . '/bin/demo.php')) foreach (array_keys(industries()) as $k) {
    $to = STORE . "/demo/$k";
    if (is_file("$to/config.php") && !(gmdate('G') === '20' && filemtime("$to/config.php") < time() - 7200)) continue;
    $new = STORE . '/demo/.new-' . $k . '-' . bin2hex(random_bytes(4));
    mkdir($new, 0750, true);
    exec('CRM_STORAGE=' . escapeshellarg($new) . ' ' . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(ROOT . '/bin/demo.php') . ' ' . $k . ' 2>&1', $say, $bad);
    if ($bad) { echo "demo $k failed: ", end($say), "\n"; continue; }
    file_put_contents("$new/config.php", "<?php return ['demo' => true];\n");
    $old = STORE . '/demo/.old-' . $k . '-' . bin2hex(random_bytes(4));
    if (is_dir($to)) rename($to, $old);
    rename($new, $to);
    foreach (glob("$old/{crm.sqlite*,config.php,app.key}", GLOB_BRACE) ?: [] as $f) unlink($f); // only yesterday's demo
    if (is_dir($old)) @rmdir($old);
    echo "demo $k\n";
}
