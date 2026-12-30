<?php
/* Import and export: CSV and Excel. */
declare(strict_types=1);

const IMPORT_MAX = 5000;

/** Text for a person: choices as words, ids as names. */
function show_value(array $d, mixed $v, array $r, string $f): string
{
    if ($v === null || $v === '') return '';
    if (isset($r['names'][$f])) return (string) $r['names'][$f];
    return match ($d[1]) {
        'select' => isset($d[2]['list']) ? t(lists()[$d[2]['list']][$v] ?? (string) $v) : (string) $v,
        'user' => (string) ($GLOBALS['NAMES']['u'][$v] ?? ''), 'pipeline' => (string) ($GLOBALS['NAMES']['p'][$v] ?? ''), 'stage' => (string) ($GLOBALS['NAMES']['s'][$v] ?? ''),
        'tags' => implode(', ', (array) $v), 'bool' => $v ? t('Yes') : '', 'module' => t(modules()[$v]['one'] ?? ''),
        'datetime' => (new DateTimeImmutable((string) $v, new DateTimeZone('UTC')))->setTimezone(tz())->format('Y-m-d H:i'), default => (string) $v,
    };
}
function sheet_of(string $m, array $in): array
{
    [$w, $p] = list_where($m, $in);
    $o = org_id();
    $GLOBALS['NAMES'] = ['u' => array_column(rows('SELECT id, name FROM users WHERE org_id=?', [$o]), 'name', 'id'), 'p' => array_column(rows('SELECT id, name FROM pipelines WHERE org_id=?', [$o]), 'name', 'id'), 's' => array_column(rows('SELECT id, name FROM stages WHERE org_id=?', [$o]), 'name', 'id')];
    $f = array_filter(fields_of($m), fn($d) => $d[1] !== 'link' || $m === 'activities');
    $out = [array_map(fn($d) => isset($d[2]['own']) ? $d[0] : t($d[0]), array_values($f))];
    for ($last = PHP_INT_MAX; ;) {
        $chunk = rows("SELECT r.* FROM $m r WHERE $w AND r.id<? ORDER BY r.id DESC LIMIT 500", [...$p, $last]);
        foreach (with_names($m, $chunk) as $r) {
            $line = [];
            foreach ($f as $k => $d) $line[] = $d[1] === 'link' ? (string) ($r['names'][$k] ?? '') : (in_array($d[1], ['money', 'int'], true) && is_numeric($r[$k] ?? null) ? $r[$k] + 0 : show_value($d, $r[$k] ?? null, $r, $k));
            $out[] = $line;
        }
        if (count($chunk) < 500 || count($out) > 100000) return $out;
        $last = end($chunk)['id'];
    }
}
/** Excel reads =, @ and similar as a formula. A phone number with + is left alone. */
function csv_safe(mixed $v): mixed
{
    return is_string($v) && preg_match('/^([=@\t\r]|[+\-](?![\d\s().\-]+$))/', $v) ? "'" . $v : $v;
}
function write_csv(array $t, string $file): void
{
    $h = fopen($file, 'w');
    fwrite($h, "\xEF\xBB\xBF");
    foreach ($t as $r) fputcsv($h, array_map('csv_safe', $r), ',', '"', '');
    fclose($h);
}
function write_xlsx(array $sheets, string $file): void
{
    $z = new ZipArchive();
    $z->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    $e = fn($s) => htmlspecialchars(preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', (string) $s), ENT_XML1 | ENT_QUOTES);
    $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';
    $types = $wb = $rel = '';
    $i = 0;
    foreach ($sheets as $name => $t) {
        $i++;
        $x = '';
        foreach ($t as $n => $r) {
            $x .= '<row r="' . ($n + 1) . '">';
            foreach (array_values($r) as $c => $v) {
                if ($v === '' || $v === null) continue;
                $a = col_name($c) . ($n + 1);
                $s = $n === 0 ? ' s="1"' : '';
                $x .= is_int($v) || is_float($v) ? "<c r=\"$a\"$s><v>$v</v></c>" : "<c r=\"$a\"$s t=\"inlineStr\"><is><t xml:space=\"preserve\">" . $e($v) . '</t></is></c>';
            }
            $x .= '</row>';
        }
        $z->addFromString("xl/worksheets/sheet$i.xml", $head . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><cols><col min="1" max="60" width="20" customWidth="1"/></cols><sheetData>' . $x . '</sheetData></worksheet>');
        $types .= "<Override PartName=\"/xl/worksheets/sheet$i.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
        $wb .= '<sheet name="' . $e(mb_substr(preg_replace('~[\\\\/?*\[\]:]~', ' ', (string) $name), 0, 31)) . "\" sheetId=\"$i\" r:id=\"rId$i\"/>";
        $rel .= "<Relationship Id=\"rId$i\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet$i.xml\"/>";
    }
    $z->addFromString('[Content_Types].xml', $head . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>' . $types . '</Types>');
    $z->addFromString('_rels/.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
    $z->addFromString('xl/workbook.xml', $head . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>' . $wb . '</sheets></workbook>');
    $z->addFromString('xl/_rels/workbook.xml.rels', $head . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' . $rel . '<Relationship Id="rId' . ($i + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
    $z->addFromString('xl/styles.xml', $head . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>');
    $z->close();
}
function col_name(int $i): string
{
    for ($s = '', $i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
    return $s;
}

/** First sheet of an .xlsx, or a .csv, as rows of text. */
function read_sheet(string $file, string $ext): array
{
    $out = [];
    if ($ext === 'csv' || $ext === 'txt') {
        $s = (string) file_get_contents($file);
        $s = preg_replace('/^\xEF\xBB\xBF/', '', $s);
        if (!mb_check_encoding($s, 'UTF-8')) $s = mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        $line = strtok($s, "\n") ?: '';
        $sep = ',';
        foreach ([';', "\t"] as $c) if (substr_count($line, $c) > substr_count($line, $sep)) $sep = $c;
        $h = fopen('php://temp', 'r+');
        fwrite($h, $s);
        rewind($h);
        while (($r = fgetcsv($h, null, $sep, '"', '')) !== false && count($out) <= IMPORT_MAX) if (array_filter($r, fn($v) => trim((string) $v) !== '')) $out[] = array_map(fn($v) => preg_match("/^'[=+\-@]/", (string) $v) ? substr($v, 1) : (string) $v, $r);
        return $out;
    }
    $z = new ZipArchive();
    if ($z->open($file) !== true) fail(L('This Excel file cannot be read.'));
    $get = function (string $n) use ($z): ?SimpleXMLElement {
        $st = $z->statName($n);
        if (!$st) return null;
        if ($st['size'] > 80 * 1048576) fail(L('This file is too big.'));
        return @simplexml_load_string((string) $z->getFromName($n), SimpleXMLElement::class, LIBXML_NONET) ?: null;
    };
    $str = [];
    foreach ($get('xl/sharedStrings.xml')?->si ?? [] as $si) {
        $t = (string) $si->t;
        foreach ($si->r as $r) $t .= $r->t;
        $str[] = $t;
    }
    // Which number formats are dates
    $dates = [];
    if ($st = $get('xl/styles.xml')) {
        $fmt = [];
        foreach ($st->numFmts->numFmt ?? [] as $n) $fmt[(int) $n['numFmtId']] = (string) $n['formatCode'];
        $i = 0;
        foreach ($st->cellXfs->xf ?? [] as $xf) { $id = (int) $xf['numFmtId']; $dates[$i++] = ($id >= 14 && $id <= 22) || (isset($fmt[$id]) && preg_match('/[dmyh]/i', preg_replace('/"[^"]*"|\[[^\]]*\]/', '', $fmt[$id]))); }
    }
    $target = 'xl/worksheets/sheet1.xml';
    if ($rels = $get('xl/_rels/workbook.xml.rels')) {
        $rid = (string) ($get('xl/workbook.xml')?->sheets->sheet[0]?->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '');
        foreach ($rels->Relationship as $r) if ((string) $r['Id'] === $rid) $target = str_starts_with((string) $r['Target'], '/') ? ltrim((string) $r['Target'], '/') : 'xl/' . $r['Target'];
    }
    foreach ($get($target)?->sheetData->row ?? [] as $r) {
        $line = [];
        foreach ($r->c as $c) {
            preg_match('/^[A-Z]+/', (string) $c['r'], $mm);
            $n = 0;
            foreach (str_split($mm[0] ?? 'A') as $ch) $n = $n * 26 + ord($ch) - 64;
            if ($n > 200) continue;
            $v = (string) $c->v;
            if ((string) $c['t'] === 's') $v = $str[(int) $v] ?? '';
            elseif ((string) $c['t'] === 'inlineStr') { $v = (string) $c->is->t; foreach ($c->is->r as $x) $v .= $x->t; }
            elseif ($v !== '' && is_numeric($v) && !empty($dates[(int) $c['s']])) $v = gmdate(fmod((float) $v, 1) ? 'Y-m-d H:i' : 'Y-m-d', (int) round(((float) $v - 25569) * 86400));
            elseif (is_numeric($v) && preg_match('/E/i', $v)) $v = number_format((float) $v, 0, '', '');
            $line[$n - 1] = $v;
        }
        if (!array_filter($line, fn($v) => trim($v) !== '')) continue;
        for ($i = 0, $full = []; $i <= max(array_keys($line)); $i++) $full[] = $line[$i] ?? '';
        $out[] = $full;
        if (count($out) > IMPORT_MAX) break;
    }
    return $out;
}

function temp_file(string $ext): string
{
    $d = STORE . '/tmp';
    if (!is_dir($d)) mkdir($d, 0700, true);
    foreach (glob("$d/*") ?: [] as $f) if (filemtime($f) < time() - 7200) @unlink($f);
    return "$d/" . org_id() . '-' . bin2hex(random_bytes(12)) . ".$ext";
}

/** GET /api/export?module=&type=&q=&filters=json&ids=1,2 */
function g_export(): never
{
    $m = (string) ($_GET['module'] ?? '');
    mod($m);
    need($m);
    need($m, 'download');
    $type = ($_GET['type'] ?? '') === 'csv' ? 'csv' : 'xlsx';
    $t = sheet_of($m, ['q' => $_GET['q'] ?? '', 'filters' => unjs($_GET['filters'] ?? null), 'ids' => array_filter(explode(',', (string) ($_GET['ids'] ?? '')))]);
    $f = temp_file($type);
    $type === 'csv' ? write_csv($t, $f) : write_xlsx([t(mod($m)['many']) => $t], $f);
    audit('export', $m, 0, (string) (count($t) - 1));
    send_file($f, "$m-" . local_date() . ".$type", true);
}
/** GET /api/export_all : everything in one workbook, for the owner. */
function g_export_all(): never
{
    if (empty($GLOBALS['ME']['is_owner'])) fail(L('Only the owner can do this.'), 403);
    foreach (modules() as $m => $d) $s[t($d['many'])] = sheet_of($m, []);
    $f = temp_file('xlsx');
    write_xlsx($s, $f);
    audit('export', 'all');
    send_file($f, 'auxora-crm-' . local_date() . '.xlsx', true);
}
/** GET /api/sample?module= : empty sheet with the right headings. */
function g_sample(): never
{
    $m = (string) ($_GET['module'] ?? '');
    need($m, 'add');
    $f = temp_file('xlsx');
    write_xlsx([t(mod($m)['many']) => [array_map(fn($d) => isset($d[2]['own']) ? $d[0] : t($d[0]), array_values(importable($m)))]], $f);
    send_file($f, "$m-sample.xlsx", true);
}
function importable(string $m): array
{
    return array_filter(fields_of($m), fn($d) => empty($d[2]['ro']) && !in_array($d[1], ['module', 'link'], true));
}

/** Step 1: upload. Gives the headings, a few lines and a first guess of what goes where. */
function c_import_read(): array
{
    if (cfg('demo')) fail(L('This is switched off in the demo.'), 403);
    $m = (string) ($_POST['module'] ?? '');
    mod($m);
    need($m, 'add');
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK) fail(L('The file did not arrive. It may be too big.'));
    if ($f['size'] > 8 * 1048576) fail(L('This file is too big.'));
    $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['csv', 'xlsx', 'txt'], true)) fail(L('Use an Excel (.xlsx) or CSV file.'));
    $s = read_sheet($f['tmp_name'], $ext);
    if (count($s) < 2) fail(L('This file has no lines to import.'));
    if (count($s) > IMPORT_MAX) fail(L('One file can have up to {n} lines.'), 422, ['n' => IMPORT_MAX]);
    $t = temp_file('json');
    file_put_contents($t, js($s));
    $norm = fn($x) => preg_replace('/[^\pL\pN]/u', '', mb_strtolower((string) $x));
    $also = ['name' => ['fullname', 'leadname', 'contactname', 'customername', 'companyname'], 'phone' => ['mobile', 'mobileno', 'phonenumber', 'contactno', 'mobilenumber'], 'email' => ['emailid', 'emailaddress', 'mail'], 'company' => ['organization', 'organisation'], 'value' => ['amount', 'budget'], 'about' => ['notes', 'remarks', 'description']];
    $map = [];
    foreach ($s[0] as $i => $h) {
        $map[$i] = '';
        foreach (importable($m) as $k => $d) if (!in_array($k, $map, true) && in_array($norm($h), [$norm($d[0]), $norm(t($d[0])), $norm($k), ...($also[$k] ?? [])], true)) { $map[$i] = $k; break; }
    }
    return ['ticket' => basename($t, '.json'), 'head' => $s[0], 'sample' => array_slice($s, 1, 4), 'total' => count($s) - 1, 'map' => $map];
}

/** Turns words from a sheet into what the program stores. */
function from_words(string $m, array $r): array
{
    foreach ($r as $k => $v) {
        $d = fields_of($m)[$k];
        $v = trim((string) $v);
        if ($v === '') continue;
        $eq = fn($a) => mb_strtolower(trim((string) $a)) === mb_strtolower($v);
        if ($d[1] === 'select' && isset($d[2]['list'])) foreach (lists()[$d[2]['list']] as $id => $word) if ($eq($id) || $eq($word) || $eq(t($word))) $v = $id;
        if ($d[1] === 'user') $v = val('SELECT id FROM users WHERE org_id=? AND (LOWER(name)=? OR email=?)', [org_id(), mb_strtolower($v), mb_strtolower($v)]) ?? '';
        if ($d[1] === 'pipeline') $v = val('SELECT id FROM pipelines WHERE org_id=? AND LOWER(name)=?', [org_id(), mb_strtolower($v)]) ?? '';
        if ($d[1] === 'stage') $v = val("SELECT id FROM stages WHERE org_id=? AND LOWER(name)=? AND kind='open'", [org_id(), mb_strtolower($v)]) ?? '';
        if ($d[1] === 'ref') {
            $t = $d[2]['ref'];
            [$w, $p] = wall($t);
            $v = val("SELECT id FROM $t WHERE $w AND deleted_at IS NULL AND LOWER(name)=?", [...$p, mb_strtolower($v)])
                ?? ($t === 'companies' && $k === 'company_id' && can('companies', 'add') ? save_rec('companies', ['name' => $v], null, true) : '');
        }
        if (in_array($d[1], ['date', 'datetime'], true) && preg_match('~^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})(.*)$~', $v, $x)) $v = sprintf('%04d-%02d-%02d%s', $x[3], $x[2], $x[1], $x[4]); // day first
        if ($d[1] === 'datetime' && $v !== '') try { $v = (new DateTimeImmutable($v, tz()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'); } catch (Throwable) {}
        $r[$k] = $v;
    }
    return $r;
}

/** Step 2: bring the lines in. A wrong line is skipped and listed; the rest go in. */
function c_import_run(array $in): array
{
    set_time_limit(300);
    $m = (string) ($in['module'] ?? '');
    mod($m);
    need($m, 'add');
    $tk = (string) ($in['ticket'] ?? '');
    $f = STORE . "/tmp/$tk.json";
    if (!preg_match('/^' . org_id() . '-[a-f0-9]{24}$/', $tk) || !is_file($f)) fail(L('Please choose the file again.'));
    $dup = in_array($in['dup'] ?? '', ['skip', 'update', 'add'], true) ? $in['dup'] : 'skip';
    if ($dup === 'update') need($m, 'edit');
    $map = array_filter((array) ($in['map'] ?? []), fn($k) => isset(importable($m)[$k]));
    $s = unjs((string) file_get_contents($f));
    $res = ['added' => 0, 'updated' => 0, 'skipped' => 0, 'bad' => []];
    foreach (array_slice($s, 1) as $n => $line) {
        $r = [];
        foreach ($map as $i => $k) $r[$k] = $line[(int) $i] ?? '';
        try {
            tx(function () use ($m, $r, $dup, &$res) {
                $tw = $dup === 'add' ? [] : array_values(array_filter(twins($m, $r), fn($x) => $x['module'] === $m));
                if ($tw && ($dup === 'skip' || !$tw[0]['open'])) { $res['skipped']++; return; }
                $d = array_filter(from_words($m, $r), fn($v) => $v !== '');
                if ($tw) { save_rec($m, $d, rec($m, $tw[0]['id'], 'edit'), true); $res['updated']++; return; }
                save_rec($m, $d, null, true);
                $res['added']++;
            });
        } catch (ApiError $e) {
            if (count($res['bad']) < 200) $res['bad'][] = ['line' => $n + 2, 'why' => t($e->key, $e->vars)];
        }
    }
    unlink($f);
    audit('import', $m, 0, "+{$res['added']} ~{$res['updated']}");
    return $res;
}
