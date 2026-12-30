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
if (!cfg('demo') && ($mail = server_mail())) foreach (rows('SELECT * FROM orgs') as $o) {
    $ORG = $o;
    $z = tz();
    $end = (new DateTimeImmutable(plan_ends(), new DateTimeZone('UTC')))->setTimezone($z);
    $days = (int) (new DateTimeImmutable('today', $z))->diff($end->setTime(0, 0))->format('%r%a');
    $ref = "{$end->format('Y-m-d')}:$days";
    if (!in_array($days, [7, 3, 1, 0], true) || val("SELECT id FROM mails WHERE org_id=? AND kind='plan' AND ref=?", [$o['id'], $ref])) continue;
    $LANG = $o['lang'];
    $title = $days ? t('Your Auxora CRM plan ends in {n} days', ['n' => $days]) : t('Your Auxora CRM plan ends today');
    foreach (rows('SELECT u.email FROM users u JOIN roles r ON r.id=u.role_id WHERE u.org_id=? AND u.active=1 AND r.is_owner=1', [$o['id']]) as $u) try {
        send_mail($u['email'], $title, letter($title, [t('After {date} you can still read, print and download everything. Nothing is deleted.', ['date' => $end->format('d M Y')])], [t('Open Auxora CRM'), base_url() . '/app']), $mail);
        ins('mails', ['org_id' => $o['id'], 'kind' => 'plan', 'ref' => $ref, 'at' => now()]);
    } catch (Throwable $e) { error_log('plan mail: ' . $e->getMessage()); }
}
