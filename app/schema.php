<?php
/* Database tables. Works on MySQL/MariaDB and SQLite. Add a new step at the end, never edit an old one. */
declare(strict_types=1);

const REC = 'org_id INT NOT NULL, owner_id INT NULL, custom {json} NULL, rev INT NOT NULL DEFAULT 1,
    created_by INT NULL, created_at {dt} NOT NULL, updated_at {dt} NOT NULL, deleted_at {dt} NULL';

function schema_steps(): array
{
    return [1 => [
        "CREATE TABLE orgs (id {id}, name VARCHAR(150) NOT NULL, email VARCHAR(190) NOT NULL, phone VARCHAR(40), country VARCHAR(2) DEFAULT 'IN',
            currency VARCHAR(3) DEFAULT 'INR', tz VARCHAR(60) DEFAULT 'Asia/Kolkata', lang VARCHAR(5) DEFAULT 'en', plan VARCHAR(40) DEFAULT 'trial',
            trial_ends {dt}, paid_until {dt} NULL, settings {json}, created_at {dt} NOT NULL)",
        'CREATE TABLE roles (id {id}, org_id INT NOT NULL, name VARCHAR(80) NOT NULL, is_owner {bool0}, perms {json})',
        'CREATE TABLE teams (id {id}, org_id INT NOT NULL, name VARCHAR(80) NOT NULL)',
        'CREATE TABLE users (id {id}, org_id INT NOT NULL, role_id INT NOT NULL, team_id INT NULL, manager_id INT NULL, name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL, phone VARCHAR(40), job VARCHAR(120), pass VARCHAR(255) NOT NULL, active {bool}, two_step {bool0}, perms {json} NULL,
            lang VARCHAR(5) NULL, prefs {json} NULL, last_seen {dt} NULL, created_at {dt} NOT NULL)',
        'CREATE UNIQUE INDEX users_email ON users (email)',
        'CREATE INDEX users_org ON users (org_id)',
        'CREATE TABLE sessions (id {id}, user_id INT NOT NULL, token VARCHAR(64) NOT NULL, kind VARCHAR(10), device VARCHAR(190), ip VARCHAR(45), created_at {dt}, seen_at {dt}, expires_at {dt})',
        'CREATE UNIQUE INDEX sessions_token ON sessions (token)',
        'CREATE TABLE codes (id {id}, ticket VARCHAR(64) NOT NULL, kind VARCHAR(12) NOT NULL, user_id INT NULL, code VARCHAR(255) NOT NULL, data {json} NULL, tries INT DEFAULT 0, expires_at {dt} NOT NULL)',
        'CREATE UNIQUE INDEX codes_ticket ON codes (ticket)',
        'CREATE TABLE attempts (id {id}, what VARCHAR(64) NOT NULL, at {dt} NOT NULL)',
        'CREATE INDEX attempts_what ON attempts (what, at)',

        'CREATE TABLE leads (id {id}, ' . REC . ", name VARCHAR(150) NOT NULL, company VARCHAR(190), title VARCHAR(120), email VARCHAR(190), phone VARCHAR(40), phone_key VARCHAR(12),
            website VARCHAR(255), source VARCHAR(40), status VARCHAR(30) DEFAULT 'new', score INT DEFAULT 0, value DECIMAL(15,2) NULL, interest VARCHAR(190), industry VARCHAR(40),
            city VARCHAR(100), state VARCHAR(100), country VARCHAR(100), tags VARCHAR(500), no_email {bool0}, no_call {bool0}, about {text},
            campaign VARCHAR(190), form_id INT NULL, converted_at {dt} NULL, contact_id INT NULL, company_id INT NULL, deal_id INT NULL)",
        'CREATE INDEX leads_a ON leads (org_id, deleted_at, status)', 'CREATE INDEX leads_o ON leads (org_id, owner_id)', 'CREATE INDEX leads_e ON leads (org_id, email)', 'CREATE INDEX leads_p ON leads (org_id, phone_key)',
        'CREATE TABLE companies (id {id}, ' . REC . ', name VARCHAR(190) NOT NULL, kind VARCHAR(30), industry VARCHAR(40), size VARCHAR(20), website VARCHAR(255), email VARCHAR(190),
            phone VARCHAR(40), phone_key VARCHAR(12), gstin VARCHAR(20), parent_id INT NULL, address VARCHAR(500), city VARCHAR(100), state VARCHAR(100), country VARCHAR(100), tags VARCHAR(500), about {text})',
        'CREATE INDEX companies_a ON companies (org_id, deleted_at, name)', 'CREATE INDEX companies_o ON companies (org_id, owner_id)',
        'CREATE TABLE contacts (id {id}, ' . REC . ', name VARCHAR(150) NOT NULL, title VARCHAR(120), company_id INT NULL, reports_to INT NULL, email VARCHAR(190), phone VARCHAR(40), phone_key VARCHAR(12),
            alt_phone VARCHAR(40), channel VARCHAR(20), source VARCHAR(40), birthday DATE NULL, address VARCHAR(500), city VARCHAR(100), state VARCHAR(100), country VARCHAR(100), tags VARCHAR(500),
            no_email {bool0}, no_call {bool0}, about {text})',
        'CREATE INDEX contacts_a ON contacts (org_id, deleted_at, name)', 'CREATE INDEX contacts_o ON contacts (org_id, owner_id)', 'CREATE INDEX contacts_c ON contacts (org_id, company_id)',
        'CREATE INDEX contacts_e ON contacts (org_id, email)', 'CREATE INDEX contacts_p ON contacts (org_id, phone_key)',
        'CREATE TABLE pipelines (id {id}, org_id INT NOT NULL, name VARCHAR(80) NOT NULL, pos INT DEFAULT 0)',
        "CREATE TABLE stages (id {id}, org_id INT NOT NULL, pipeline_id INT NOT NULL, name VARCHAR(80) NOT NULL, kind VARCHAR(6) DEFAULT 'open', chance INT DEFAULT 0, rot_days INT DEFAULT 14, pos INT DEFAULT 0)",
        'CREATE TABLE deals (id {id}, ' . REC . ", name VARCHAR(190) NOT NULL, company_id INT NULL, contact_id INT NULL, pipeline_id INT NOT NULL, stage_id INT NOT NULL, status VARCHAR(6) DEFAULT 'open',
            value DECIMAL(15,2) DEFAULT 0, chance INT DEFAULT 0, close_date DATE NULL, source VARCHAR(40), competitor VARCHAR(190), lost_reason VARCHAR(40), tags VARCHAR(500), about {text},
            stage_since {dt}, closed_at {dt} NULL, lead_id INT NULL)",
        'CREATE INDEX deals_a ON deals (org_id, deleted_at, pipeline_id, stage_id)', 'CREATE INDEX deals_o ON deals (org_id, owner_id)', 'CREATE INDEX deals_s ON deals (org_id, status, closed_at)',
        'CREATE INDEX deals_c ON deals (org_id, company_id)',
        'CREATE TABLE deal_moves (id {id}, org_id INT NOT NULL, deal_id INT NOT NULL, from_id INT NULL, to_id INT NOT NULL, user_id INT NULL, value DECIMAL(15,2), at {dt} NOT NULL)',
        'CREATE INDEX deal_moves_d ON deal_moves (org_id, deal_id)',
        'CREATE TABLE activities (id {id}, ' . REC . ", kind VARCHAR(20) DEFAULT 'task', subject VARCHAR(190) NOT NULL, due_at {dt} NULL, end_at {dt} NULL, priority VARCHAR(10) DEFAULT 'normal', status VARCHAR(10) DEFAULT 'open',
            place VARCHAR(255), recur VARCHAR(10), remind INT NULL, reminded {bool0}, module VARCHAR(20), record_id INT NULL, about {text}, outcome {text}, done_at {dt} NULL)",
        'CREATE INDEX activities_a ON activities (org_id, deleted_at, status, due_at)', 'CREATE INDEX activities_o ON activities (org_id, owner_id, due_at)', 'CREATE INDEX activities_r ON activities (org_id, module, record_id)',

        'CREATE TABLE notes (id {id}, org_id INT NOT NULL, module VARCHAR(20) NOT NULL, record_id INT NOT NULL, user_id INT NULL, body {text}, pinned {bool0}, at {dt} NOT NULL)',
        'CREATE INDEX notes_r ON notes (org_id, module, record_id)',
        'CREATE TABLE files (id {id}, org_id INT NOT NULL, module VARCHAR(20) NOT NULL, record_id INT NOT NULL, user_id INT NULL, name VARCHAR(190), path VARCHAR(190), mime VARCHAR(100), size INT, at {dt} NOT NULL)',
        'CREATE INDEX files_r ON files (org_id, module, record_id)',
        'CREATE TABLE audit (id {id}, org_id INT NOT NULL, user_id INT NULL, act VARCHAR(40) NOT NULL, module VARCHAR(20), record_id INT DEFAULT 0, title VARCHAR(190), changes {text}, ip VARCHAR(45), at {dt} NOT NULL)',
        'CREATE INDEX audit_o ON audit (org_id, at)', 'CREATE INDEX audit_r ON audit (org_id, module, record_id)',
        'CREATE TABLE notices (id {id}, org_id INT NOT NULL, user_id INT NOT NULL, text VARCHAR(190), vars {json}, link VARCHAR(190), at {dt}, read_at {dt} NULL)',
        'CREATE INDEX notices_u ON notices (user_id, read_at)',
        'CREATE TABLE fields (id {id}, org_id INT NOT NULL, module VARCHAR(20) NOT NULL, name VARCHAR(40) NOT NULL, label VARCHAR(80) NOT NULL, type VARCHAR(12) NOT NULL, options {json} NULL, required {bool0}, pos INT DEFAULT 0)',
        'CREATE UNIQUE INDEX fields_u ON fields (org_id, module, name)',
        'CREATE TABLE saved_views (id {id}, org_id INT NOT NULL, user_id INT NOT NULL, module VARCHAR(20) NOT NULL, name VARCHAR(80) NOT NULL, shared {bool0}, conf {json})',
        'CREATE TABLE forms (id {id}, org_id INT NOT NULL, token VARCHAR(40) NOT NULL, name VARCHAR(120) NOT NULL, conf {json}, active {bool}, hits INT DEFAULT 0, created_at {dt} NOT NULL)',
        'CREATE UNIQUE INDEX forms_t ON forms (token)',
        'CREATE TABLE words (id {id}, org_id INT NOT NULL, lang VARCHAR(5) NOT NULL, word VARCHAR(400) NOT NULL, text {text})',
        'CREATE INDEX words_o ON words (org_id, lang)',
        'CREATE TABLE targets (id {id}, org_id INT NOT NULL, user_id INT NOT NULL, month VARCHAR(7) NOT NULL, amount DECIMAL(15,2) NOT NULL)',
        'CREATE UNIQUE INDEX targets_u ON targets (org_id, user_id, month)',
        'CREATE TABLE mails (id {id}, org_id INT NOT NULL, kind VARCHAR(30), ref VARCHAR(60), at {dt} NOT NULL)',
        'CREATE INDEX mails_r ON mails (org_id, kind, ref)',
    ], 2 => [
        'CREATE TABLE done_calls (id {id}, user_id INT NOT NULL, rid VARCHAR(64) NOT NULL, name VARCHAR(40) NOT NULL, answer {text}, at {dt} NOT NULL)',
        'CREATE UNIQUE INDEX done_calls_u ON done_calls (user_id, rid, name)', 'CREATE INDEX done_calls_t ON done_calls (at)',
        'CREATE INDEX leads_t ON leads (org_id, updated_at, id)', 'CREATE INDEX contacts_t ON contacts (org_id, updated_at, id)', 'CREATE INDEX companies_t ON companies (org_id, updated_at, id)',
        'CREATE INDEX deals_t ON deals (org_id, updated_at, id)', 'CREATE INDEX activities_t ON activities (org_id, updated_at, id)',
    ], 3 => [ // rent: plans, payments, and what Auxora Control sets
        "CREATE TABLE plans (id {id}, name VARCHAR(60) NOT NULL, about VARCHAR(120) DEFAULT '', month_p INT NOT NULL DEFAULT 0, year_p INT NOT NULL DEFAULT 0, active {bool}, trial INT NOT NULL DEFAULT 14, users INT NOT NULL DEFAULT 0, has {json})",
        "CREATE TABLE payments (id {id}, org_id INT NOT NULL, plan_id INT NOT NULL, plan VARCHAR(60) NOT NULL, period VARCHAR(5) NOT NULL, amount BIGINT NOT NULL, method VARCHAR(40), status VARCHAR(10) NOT NULL, note VARCHAR(190), once_key VARCHAR(120) NULL, at {dt} NOT NULL, until_day VARCHAR(10))",
        'CREATE UNIQUE INDEX payments_u ON payments (once_key)', 'CREATE INDEX payments_o ON payments (org_id, id)',
        'CREATE TABLE central (id {id}, k VARCHAR(40) NOT NULL, v {text})', 'CREATE UNIQUE INDEX central_u ON central (k)',
        'ALTER TABLE orgs ADD COLUMN plan_id INT NULL', "ALTER TABLE orgs ADD COLUMN kind VARCHAR(6) NOT NULL DEFAULT 'trial'", "ALTER TABLE orgs ADD COLUMN state VARCHAR(10) NOT NULL DEFAULT 'active'",
        "UPDATE orgs SET kind='free' WHERE paid_until IS NOT NULL",
        "INSERT INTO plans (name, about, month_p, year_p, active, trial, users, has) VALUES ('Team', 'For a sales team of up to 10 people', 149900, 0, 1, 14, 10, '[\"reports\",\"bulk\",\"forms\",\"app\"]')",
    ], 4 => [ // the owner asked to delete the whole account; cron.php does it on this day
        'ALTER TABLE orgs ADD COLUMN delete_on {dt} NULL',
    ]];
}

function migrate(PDO $pdo): void
{
    $have = 0;
    try {
        $have = (int) $pdo->query("SELECT v FROM meta WHERE k='schema'")->fetchColumn();
    } catch (PDOException) {
        $pdo->exec('CREATE TABLE meta (k VARCHAR(40) PRIMARY KEY, v VARCHAR(190))');
        $pdo->exec("INSERT INTO meta (k, v) VALUES ('schema', '0')");
    }
    if ($have >= max(array_keys(schema_steps()))) return;
    // One at a time, and never without a fresh backup when there is data.
    $lock = fopen(STORE . '/upgrade.lock', 'c');
    flock($lock, LOCK_EX);
    $have = (int) $pdo->query("SELECT v FROM meta WHERE k='schema'")->fetchColumn();
    if ($have >= max(array_keys(schema_steps()))) return;
    if ($have > 0 && !cfg('demo')) backup_run((int) cfg('backup_keep', 14));
    $my = is_mysql();
    $map = $my
        ? ['{id}' => 'INT AUTO_INCREMENT PRIMARY KEY', '{dt}' => 'DATETIME', '{json}' => 'JSON', '{text}' => 'MEDIUMTEXT', '{bool}' => 'TINYINT NOT NULL DEFAULT 1', '{bool0}' => 'TINYINT NOT NULL DEFAULT 0']
        : ['{id}' => 'INTEGER PRIMARY KEY AUTOINCREMENT', '{dt}' => 'TEXT', '{json}' => 'TEXT', '{text}' => 'TEXT', '{bool}' => 'INTEGER NOT NULL DEFAULT 1', '{bool0}' => 'INTEGER NOT NULL DEFAULT 0'];
    foreach (schema_steps() as $n => $steps) {
        if ($n <= $have) continue;
        foreach ($steps as $sql) {
            $sql = strtr($sql, $map);
            if ($my && str_starts_with($sql, 'CREATE TABLE')) $sql .= ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
            $pdo->exec($sql);
        }
        $pdo->prepare("UPDATE meta SET v=? WHERE k='schema'")->execute([$n]);
    }
}
