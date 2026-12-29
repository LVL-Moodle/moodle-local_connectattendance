<?php
if (PHP_SAPI !== 'cli') exit;
define('MOODLE_INTERNAL',true);
define('CONTEXT_MODULE',70);
define('CONTEXT_COURSECAT',40);
define('CONTEXT_SYSTEM',10);
define('RISK_CONFIG',1);
define('RISK_PERSONAL',2);
define('CAP_ALLOW',1);
require __DIR__.'/../classes/permissions.php';
require __DIR__.'/../db/access.php';
use local_connectattendance\permissions;
if (count($capabilities)!==4 || $capabilities['local/connectattendance:settings']['archetypes']!==[] ||
        !permissions::matches('دفتر',"معاون\r\n دفتر ") || permissions::matches('دفتر دوم','دفتر') ||
        permissions::matches('',"\n")) {
    throw new Exception('Permission definitions or department match');
}
echo "Permissions OK\n";
