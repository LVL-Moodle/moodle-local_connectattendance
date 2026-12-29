<?php
if (PHP_SAPI !== 'cli') exit;
define('MOODLE_INTERNAL',true);
require __DIR__.'/../classes/coverage.php';
use local_connectattendance\coverage;
$roster = ['logins'=>['a','b','c'],'duplicates'=>['a'=>1,'b'=>1,'c'=>1]];
$events = ['a'=>[[1,2,false]], 'b'=>[[2,3,false]], 'outside'=>[[1,8,false]]];
foreach ([[null,false],[33,true],[34,false],[0,true],[100,false]] as [$limit,$blocked]) {
    if ((bool)coverage::warning([0,1,2],$roster,$events,(object)['missingpct'=>$limit]) !== $blocked) {
        throw new Exception('Missing percentage threshold');
    }
}
$roster['duplicates']['a']=2;
if (!coverage::warning([0,1,2],$roster,$events,(object)[]) ||
        !coverage::warning([0,1,2],$roster,[],(object)['missingpct'=>100])) {
    throw new Exception('Unmatched data');
}
echo "Coverage OK\n";
