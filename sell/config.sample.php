<?php
/* Copy this file to config.php. Without it the CRM works at once with one SQLite file in this folder. */
return [
    'url' => 'https://crm.example.com',
    // MySQL or MariaDB instead of SQLite. Decide before the first login, the data does not move by itself.
    // 'db_host' => '127.0.0.1', 'db_name' => '', 'db_user' => '', 'db_pass' => '',
    // Only some business types: 'kinds' => ['health', 'retail'],
];
