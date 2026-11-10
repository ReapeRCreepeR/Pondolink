
<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI access only.');
}

date_default_timezone_set('Asia/Manila');

require_once __DIR__ . '/../admin/db.php';
require_once __DIR__ . '/../includes/overdue-monitor.php';

checkOverdueCycles($conn);

exit(0);
