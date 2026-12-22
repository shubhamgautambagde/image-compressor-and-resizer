<?php
declare(strict_types=1);
/* Expiry cleanup. Run from CLI/cron, e.g. hourly:
   php scripts/cron.php
   Deletes expired private files + rows, old reset tokens, attempts, usage. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only.'); }
require dirname(__DIR__) . '/app/bootstrap.php';
$n = cleanup_expired();
echo 'Cleanup done: ' . $n . " expired file(s) removed.\n";
