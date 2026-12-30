<?php
declare(strict_types=1);
foreach (['core', 'mail', 'modules', 'industries', 'auth', 'data', 'sales', 'io', 'admin', 'backup'] as $f) require_once __DIR__ . "/$f.php";
// Rent edition: rent + control. Sale edition: licence + own.
foreach (['rent', 'control', 'licence', 'own'] as $f) if (is_file(__DIR__ . "/$f.php")) require_once __DIR__ . "/$f.php";
/** A bought copy with its own licence key, not the rent edition. */
function own_copy(): bool { return function_exists('licence_ok'); }
