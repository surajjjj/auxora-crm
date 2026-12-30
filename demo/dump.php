<?php
/* CRM_STORAGE=/tmp/x php demo/dump.php : the made-up company as one JSON file for the demo page that runs without a server. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/boot.php';
set_user((int) val('SELECT id FROM users ORDER BY id LIMIT 1'));
$slim = fn(array $r) => array_filter($r, fn($v) => $v !== null && $v !== [] && $v !== '');
$drop = array_flip(['org_id', 'created_by', 'rev', 'reminded', 'form_id', 'deleted_at', 'no_email', 'no_call', 'phone_key']);
$out = ['at' => gmdate('Y-m-d\TH:i:s\Z'), 'me' => c_me([]), 'rows' => []];
foreach (modules() as $m => $_) $out['rows'][$m] = array_map(fn($r) => $slim(array_diff_key($r, $drop)), with_names($m, rows("SELECT * FROM $m WHERE org_id=? AND deleted_at IS NULL ORDER BY id", [org_id()])));
$out['notes'] = rows('SELECT id, module, record_id, user_id, body, pinned, at FROM notes WHERE org_id=?', [org_id()]);
$out['targets'] = rows('SELECT user_id, month, amount FROM targets WHERE org_id=?', [org_id()]);
$out['people'] = c_people();
$s = c_settings();
unset($s['timezones']);
$s['timezones'] = ['Asia/Kolkata', 'Asia/Dubai', 'Europe/London', 'America/New_York'];
$out['settings'] = $s;
$en = unjs((string) file_get_contents(ROOT . '/lang/en.json'));
$out['words'] = (object) array_filter(words('en'), fn($v, $k) => ($en[$k] ?? '') !== $v, ARRAY_FILTER_USE_BOTH);
echo js($out);
