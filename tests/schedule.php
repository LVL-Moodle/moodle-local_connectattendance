<?php
if (PHP_SAPI !== 'cli') {
    exit;
}
define('MOODLE_INTERNAL',true);
require __DIR__.'/../classes/schedule.php';
use local_connectattendance\schedule;
date_default_timezone_set('Asia/Tehran');
$target = ['sco'=>100,'a'=>strtotime('2026-12-23 08:00'),'b'=>strtotime('2026-12-23 11:00')];
$make = function($id,$days,$room=100,$hour=8) use ($target) {
    $t = strtotime("$days days",$target['a']) + ($hour-8)*3600;
    return (object)['id'=>$id,'timestart'=>$t,'timeend'=>$t+7200,'sessionkey'=>"k$id",'roomscoid'=>$room];
};
$old = $make(1,-14);
$near = $make(2,-7);
$future = $make(3,7);
$wrong = [$make(4,-1),$make(5,-7,101),$make(6,0)];
$legacy = $make(7,-7,null);
$slot = $make(8,-7,100,15);
foreach ([
    [$wrong,[],false,null],
    [[$old,$future,$near],[],false,2],
    [[$slot,$old],[],false,8],
    [[$future],[],false,null],
    [[$legacy],[],true,7],
    [[$legacy],[],false,null],
    [[$legacy],['k7'=>['sco'=>100]],false,7],
] as [$saved,$list,$single,$expected]) {
    if (schedule::suggest($target,$saved,$list,$single)?->id !== $expected) {
        throw new Exception('Unexpected weekly suggestion');
    }
}
echo "Schedule checks passed\n";
$four = $make(11,-28,100,9);
$four->timestart += 900;
$four->timeend -= 1800;
$four->breaktimes = json_encode([[$four->timestart+1200,$four->timestart+1800]]);
$now = ['sco'=>100,'a'=>strtotime('2026-12-23 09:10'),'b'=>strtotime('2026-12-23 10:35')];
if (schedule::suggest($now,[$future,$four],[],false)!==$four) {
    throw new Exception('Four week gap');
}
$plan = schedule::plan($now,$four);
if (!$plan->match || date('H:i',$plan->timestart)!=='09:15' || date('H:i',$plan->timeend)!=='10:30'
    || json_decode($plan->breaktimes,true)[0][0]!==$plan->timestart+1200) {
    throw new Exception('Unexpected rounding or breaks');
}
$now['b']=strtotime('2026-12-23 10:20');
$plan = schedule::plan($now,$four);
if ($plan->match || date('H:i',$plan->timeend)!=='10:15' ||
    schedule::read($now['a'],'۱۴:۰۵')!==strtotime('2026-12-23 14:05') ||
    schedule::plan(['b'=>null]+$now,$four)->match) {
    throw new Exception('Approval guard or clock conversion failed');
}
echo "Quarter hour tests passed\n";
