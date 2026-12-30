<?php
declare(strict_types=1);
foreach (['core', 'mail', 'modules', 'industries', 'auth', 'data', 'sales', 'io', 'admin', 'backup'] as $f) require_once __DIR__ . "/$f.php";
