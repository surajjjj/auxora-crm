<?php
/* Core helpers: config, database, encryption, language, errors. */
declare(strict_types=1);

const VERSION = '0.1.0';
define('ROOT', dirname(__DIR__));
// Demo server for the phone app: /demo/<business type>/api/… works on its own small database, never on the real one.
define('DEMO_KIND', PHP_SAPI !== 'cli' && preg_match('~^/demo/([a-z]+)/api/~', $_SERVER['REQUEST_URI'] ?? '', $m) ? $m[1] : '');
define('STORE', rtrim(getenv('CRM_STORAGE') ?: ROOT . '/storage', '/') . (DEMO_KIND ? '/demo/' . DEMO_KIND : ''));
if (DEMO_KIND && !is_file(STORE . '/config.php')) { http_response_code(404); exit; }
date_default_timezone_set('UTC');
mb_internal_encoding('UTF-8');

const LANGS = [
    'en' => 'English', 'hi' => 'हिन्दी', 'mr' => 'मराठी', 'gu' => 'ગુજરાતી', 'pa' => 'ਪੰਜਾਬੀ', 'bn' => 'বাংলা',
    'ta' => 'தமிழ்', 'te' => 'తెలుగు', 'kn' => 'ಕನ್ನಡ', 'ml' => 'മലയാളം', 'ar' => 'العربية', 'es' => 'Español',
    'fr' => 'Français', 'de' => 'Deutsch', 'pt' => 'Português', 'ru' => 'Русский', 'id' => 'Bahasa Indonesia',
    'tr' => 'Türkçe', 'zh' => '简体中文', 'ja' => '日本語',
];

/** An error the person can read. $key is a phrase from lang/*.json. */
final class ApiError extends Exception
{
    public function __construct(public string $key, public int $status = 422, public array $vars = [], public array $extra = [])
    {
        parent::__construct($key);
    }
}

function fail(string $key, int $status = 422, array $vars = [], array $extra = []): never
{
    throw new ApiError($key, $status, $vars, $extra);
}

/** Marks a phrase for the language files without translating it here. */
function L(string $key): string
{
    return $key;
}

function cfg(string $key, mixed $default = null): mixed
{
    static $c = null;
    if ($c === null) {
        $f = STORE . '/config.php';
        $c = is_file($f) ? (array) require $f : [];
    }
    return $c[$key] ?? $default;
}

function now(int $add = 0): string
{
    return gmdate('Y-m-d H:i:s', time() + $add);
}

/* ---------- database ---------- */

function is_mysql(): bool
{
    return (bool) cfg('db_name');
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $opt = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false];
    if (is_mysql()) {
        $pdo = new PDO('mysql:host=' . cfg('db_host', '127.0.0.1') . ';dbname=' . cfg('db_name') . ';charset=utf8mb4', cfg('db_user'), cfg('db_pass'), $opt);
        $pdo->exec("SET time_zone='+00:00', sql_mode='STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
    } else {
        $pdo = new PDO('sqlite:' . STORE . '/crm.sqlite', null, null, $opt);
        $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA foreign_keys=ON; PRAGMA busy_timeout=5000;');
    }
    require_once __DIR__ . '/schema.php';
    migrate($pdo);
    return $pdo;
}

function q(string $sql, array $p = []): PDOStatement
{
    $s = db()->prepare($sql);
    $s->execute(array_map(fn($v) => is_bool($v) ? (int) $v : $v, array_values($p)));
    return $s;
}
function rows(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function row(string $sql, array $p = []): ?array { return q($sql, $p)->fetch() ?: null; }
function val(string $sql, array $p = []): mixed { $v = q($sql, $p)->fetchColumn(); return $v === false ? null : $v; }
function marks(array $a): string { return implode(',', array_fill(0, count($a), '?')); }

function ins(string $table, array $d): int
{
    q("INSERT INTO $table (" . implode(',', array_keys($d)) . ') VALUES (' . marks($d) . ')', $d);
    return (int) db()->lastInsertId();
}
function upd(string $table, array $d, string $where, array $p): int
{
    if (!$d) return 0;
    return q("UPDATE $table SET " . implode(',', array_map(fn($k) => "$k=?", array_keys($d))) . " WHERE $where", [...array_values($d), ...array_values($p)])->rowCount();
}
function tx(callable $f): mixed
{
    if (db()->inTransaction()) return $f();
    db()->beginTransaction();
    try {
        $r = $f();
        db()->commit();
        return $r;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

/* ---------- tenant wall: every client table is read and written through these ---------- */

/** The organisation of the signed-in person. Never taken from the request. */
function org_id(): int
{
    return (int) ($GLOBALS['ORG']['id'] ?? 0) ?: fail(L('Please sign in.'), 401);
}
function find(string $table, int|string|null $id): ?array
{
    return $id ? row("SELECT * FROM $table WHERE id=? AND org_id=?", [(int) $id, org_id()]) : null;
}
function add(string $table, array $d): int
{
    return ins($table, ['org_id' => org_id()] + $d);
}
function put(string $table, int $id, array $d): int
{
    unset($d['org_id'], $d['id']);
    return upd($table, $d, 'id=? AND org_id=?', [$id, org_id()]);
}
function drop(string $table, int $id): int
{
    return q("DELETE FROM $table WHERE id=? AND org_id=?", [$id, org_id()])->rowCount();
}

/** Reads a key of the JSON column that holds custom fields. $key is checked before it gets here. */
function jx(string $key, string $col = 'custom'): string
{
    return is_mysql() ? "JSON_UNQUOTE(JSON_EXTRACT($col,'$.$key'))" : "json_extract($col,'$.$key')";
}
function like(string $s): string
{
    return '%' . strtr($s, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
}
function js(mixed $v): string
{
    return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
}
function unjs(?string $s, array $d = []): array
{
    $v = $s ? json_decode($s, true) : null;
    return is_array($v) ? $v : $d;
}

/* ---------- encryption ---------- */

function app_key(): string
{
    static $k = null;
    if ($k) return $k;
    $f = STORE . '/app.key';
    if (!is_file($f)) {
        file_put_contents($f, base64_encode(random_bytes(32)), LOCK_EX);
        chmod($f, 0600);
    }
    return $k = base64_decode(trim((string) file_get_contents($f)));
}
function seal(string $s): string
{
    $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    return base64_encode($n . sodium_crypto_secretbox($s, $n, app_key()));
}
function unseal(?string $s): string
{
    $b = base64_decode((string) $s);
    if (strlen($b) < 40) return '';
    return (string) (sodium_crypto_secretbox_open(substr($b, 24), substr($b, 0, 24), app_key()) ?: '');
}

/* ---------- language ---------- */

function lang(): string
{
    return $GLOBALS['LANG'] ?? 'en';
}
/** Languages whose file is there. The build refuses a release while one is not complete. */
function langs_ready(): array
{
    return array_filter(LANGS, fn($c) => $c === 'en' || is_file(ROOT . "/lang/$c.json"), ARRAY_FILTER_USE_KEY);
}
function words(string $code): array
{
    static $m = [];
    $org = (int) ($GLOBALS['ORG']['id'] ?? 0);
    return $m["$org:$code"] ??= (function () use ($code, $org) {
        $read = fn($c) => is_file($f = ROOT . "/lang/$c.json") ? unjs((string) file_get_contents($f)) : [];
        $w = $code === 'en' ? $read('en') : array_merge($read('en'), array_filter($read($code), fn($v) => $v !== ''));
        if ($org && $code === 'en') $w = industry_words($w);
        if ($org) foreach (rows('SELECT word, text FROM words WHERE org_id=? AND lang=?', [$org, $code]) as $r) $w[$r['word']] = $r['text'];
        return $w;
    })();
}
function t(string $key, array $v = [], ?string $code = null): string
{
    $s = words($code ?? lang())[$key] ?? $key;
    foreach ($v as $k => $x) $s = str_replace('{' . $k . '}', (string) $x, $s);
    return $s;
}

/* ---------- request ---------- */

function ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');
}
function is_https(): bool
{
    return ($_SERVER['HTTPS'] ?? '') === 'on' || (cfg('behind_proxy') && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}
function base_url(): string
{
    return rtrim((string) cfg('url', (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost')), '/');
}
/** Time zone used for "today" and months: the person's device, then the organisation. */
function tz(): DateTimeZone
{
    foreach ([$_SERVER['HTTP_X_TZ'] ?? '', $GLOBALS['ORG']['tz'] ?? '', 'Asia/Kolkata'] as $z) {
        if ($z) try { return new DateTimeZone($z); } catch (Throwable) {}
    }
    return new DateTimeZone('UTC');
}
/** "tomorrow", "first day of this month" and so on, in local time, as UTC text. */
function local(string $expr): string
{
    return (new DateTimeImmutable($expr, tz()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}
function local_date(string $expr = 'today'): string
{
    return (new DateTimeImmutable($expr, tz()))->format('Y-m-d');
}

/** Counts tries. Stops a burst from one key. */
function throttle(string $what, int $max, int $seconds): void
{
    $k = hash('sha256', $what);
    q('DELETE FROM attempts WHERE at < ?', [now(-86400)]);
    if ((int) val('SELECT COUNT(*) FROM attempts WHERE what=? AND at>?', [$k, now(-$seconds)]) >= $max) {
        fail(L('Too many tries. Please wait a few minutes.'), 429);
    }
    ins('attempts', ['what' => $k, 'at' => now()]);
}

/** Activity record: who did what. $changes: field => [old, new]. */
function audit(string $act, string $module = '', int $rid = 0, string $title = '', array $changes = []): void
{
    ins('audit', [
        'org_id' => (int) ($GLOBALS['ORG']['id'] ?? 0), 'user_id' => $GLOBALS['ME']['id'] ?? null, 'act' => $act, 'module' => $module,
        'record_id' => $rid, 'title' => mb_substr($title, 0, 190), 'changes' => $changes ? js($changes) : null, 'ip' => ip(), 'at' => now(),
    ]);
}
function notify(int $user, string $text, array $vars = [], string $link = ''): void
{
    if ($user && $user !== (int) ($GLOBALS['ME']['id'] ?? 0)) add('notices', ['user_id' => $user, 'text' => $text, 'vars' => js($vars), 'link' => $link, 'at' => now()]);
}
