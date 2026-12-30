<?php
/* php bin/restore.php <file.bak>  : brings a backup into an empty database. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/boot.php';
$ORG = $ME = null;
try { $n = backup_restore($argv[1] ?? ''); echo "Restored {$n['rows']} records and {$n['files']} files.\n"; } catch (Throwable $e) { fwrite(STDERR, $e->getMessage() . "\n"); exit(1); }
