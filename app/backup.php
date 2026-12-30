<?php
/* Daily encrypted backup of the database and the uploaded files, and bringing it back. */
declare(strict_types=1);

function tables(int $upto = PHP_INT_MAX): array
{
    preg_match_all('/CREATE TABLE (\w+)/', implode("\n", array_merge(...array_values(array_filter(schema_steps(), fn($n) => $n <= $upto, ARRAY_FILTER_USE_KEY)))), $m);
    return array_values(array_diff($m[1], ['sessions', 'codes', 'attempts']));
}
/** One line per record, sealed in pieces with a key made from storage/app.key. */
function backup_run(int $keep = 14): string
{
    $dir = STORE . '/backup';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    $file = "$dir/crm-" . gmdate('Ymd-His') . '.bak';
    $out = fopen("$file.part", 'wb');
    [$st, $head] = sodium_crypto_secretstream_xchacha20poly1305_init_push(hash_hkdf('sha256', app_key(), 32, 'backup'));
    fwrite($out, 'AUXCRM1' . $head);
    $push = function (string $s, bool $end = false) use (&$st, $out) {
        $c = sodium_crypto_secretstream_xchacha20poly1305_push($st, $s, '', $end ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE);
        fwrite($out, pack('N', strlen($c)) . $c);
    };
    $push(js(['made' => now(), 'version' => VERSION, 'schema' => val("SELECT v FROM meta WHERE k='schema'")]));
    // One moment in time for the whole database.
    db()->beginTransaction();
    foreach (tables((int) val("SELECT v FROM meta WHERE k='schema'")) as $t) {
        for ($last = 0; $chunk = rows("SELECT * FROM $t WHERE id>? ORDER BY id LIMIT 500", [$last]); $last = end($chunk)['id']) $push(js(['t' => $t, 'rows' => $chunk]));
    }
    db()->commit();
    foreach (rows('SELECT path FROM files') as $f) {
        $p = STORE . '/' . $f['path'];
        if (!is_file($p)) continue;
        $h = fopen($p, 'rb');
        for ($first = true; ($b = fread($h, 1048576)) !== false && $b !== ''; $first = false) $push(js(['f' => $f['path'], 'first' => $first, 'b' => base64_encode($b)]));
        fclose($h);
    }
    $push('', true);
    fclose($out);
    rename("$file.part", $file);
    chmod($file, 0600);
    foreach (array_slice(array_reverse(glob("$dir/crm-*.bak") ?: []), $keep) as $old) unlink($old);
    return $file;
}
/** Fills an EMPTY database from a backup. Refuses to write over data that is there. */
function backup_restore(string $file, ?string $key = null): array
{
    if ((int) val('SELECT COUNT(*) FROM orgs')) throw new RuntimeException('The database already has data. Restore into an empty one.');
    $in = fopen($file, 'rb');
    if (fread($in, 7) !== 'AUXCRM1') throw new RuntimeException('This is not a backup of Auxora CRM.');
    $st = sodium_crypto_secretstream_xchacha20poly1305_init_pull((string) fread($in, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES), hash_hkdf('sha256', $key ?? app_key(), 32, 'backup'));
    $n = ['rows' => 0, 'files' => 0];
    $done = false;
    db()->beginTransaction();
    while (($l = fread($in, 4)) !== false && strlen($l) === 4) {
        $r = sodium_crypto_secretstream_xchacha20poly1305_pull($st, (string) stream_get_contents($in, unpack('N', $l)[1]));
        if ($r === false) throw new RuntimeException('The backup is damaged, or the key (storage/app.key) is another one.');
        if ($r[1] === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) { $done = true; break; }
        $d = unjs($r[0]);
        if (($d['t'] ?? '') === 'plans' && empty($own)) $own = q('DELETE FROM plans'); // the backup brings its own instead of the first one
        if (isset($d['t']) && in_array($d['t'], tables(), true)) foreach ($d['rows'] as $x) { ins($d['t'], $x); $n['rows']++; }
        if (isset($d['f']) && preg_match('~^files/\d+/\d+/[a-f0-9]+$~', $d['f'])) {
            $p = STORE . '/' . $d['f'];
            if (!is_dir(dirname($p))) mkdir(dirname($p), 0700, true);
            file_put_contents($p, base64_decode($d['b']), $d['first'] ? 0 : FILE_APPEND);
            if ($d['first']) $n['files']++;
        }
    }
    if (!$done) { db()->rollBack(); throw new RuntimeException('The backup is cut short.'); }
    db()->commit();
    return $n;
}
