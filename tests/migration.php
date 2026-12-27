<?php
if (PHP_SAPI !== 'cli') {
    exit;
}
define('MOODLE_INTERNAL', true);
require __DIR__.'/../classes/updater.php';
use local_connectattendance\updater;
foreach (['lvlahti/lvl-Moodle-AdobeConnectReport', 'LVL-Moodle/lvl-Moodle-AdobeConnectReport', 'LVL-Moodle/moodle-local_connectattendance', 'other/fake'] as $repo) {
    $url = 'https://github.com/'.$repo.'/releases/download/v0.5.2-beta/connectattendance.zip';
    $asset = ['browser_download_url'=>$url, 'digest'=>'sha256:'.str_repeat('a',64)];
    try {
        $found = updater::latest([['tag_name'=>'v0.5.2-beta', 'assets'=>[$asset]]]);
        $accepted = $found['url'] === $url;
    } catch (RuntimeException $e) {
        $accepted = false;
    }
    if ($accepted !== ($repo === 'LVL-Moodle/moodle-local_connectattendance')) {
        throw new Exception($repo);
    }
}
echo "Migration checks passed\n";
