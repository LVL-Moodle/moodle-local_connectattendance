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
    [[$slot,$old],[],false,1],
    [[$future],[],false,3],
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
if (date('H:i',$plan->timestart)!=='09:15' || date('H:i',$plan->timeend)!=='10:30'
    || json_decode($plan->breaktimes,true)[0][0]!==$plan->timestart+1200) {
    throw new Exception('Unexpected rounding or breaks');
}
$now['b']=strtotime('2026-12-23 10:20');
$plan = schedule::plan($now,$four);
if (date('H:i',$plan->timeend)!=='10:15' ||
    schedule::read($now['a'],'۱۴:۰۵')!==strtotime('2026-12-23 14:05') ||
    schedule::matching(['b'=>null]+$now,[$four],[],false,15)) {
    throw new Exception('Approval guard or clock conversion failed');
}
echo "Quarter hour tests passed\n";
$later = clone $four;
$later->timestart += 56*86400;
$later->timeend += 56*86400;
$later->breaktimes = json_encode([[$later->timestart+1200,$later->timestart+1800]]);
foreach ([[20,20,20,true],[20,20,15,false],[-20,20,20,true],[0,21,20,false],[21,0,20,false],
        [0,0,0,true],[1,0,0,false],[15,-15,15,true],[20,20,30,true]] as [$a,$b,$limit,$ok]) {
    $session = ['sco'=>100,'a'=>strtotime('2026-12-23 09:15')+$a*60,'b'=>strtotime('2026-12-23 10:30')+$b*60];
    $match = schedule::matching($session,[$slot,$later],[],false,$limit);
    if ((bool)$match!==$ok || ($match && (date('H:i',$match->timestart)!=='09:15' ||
        date('H:i',$match->timeend)!=='10:30' || json_decode($match->breaktimes)[0][0]!==$match->timestart+1200))) {
        throw new Exception('Unexpected tolerance result');
    }
}
$session['a'] = strtotime('2026-12-23 09:35:01');
if (schedule::matching($session,[$four],[],false,20) || schedule::matching($session,$wrong,[],false,60)) {
    throw new Exception('Tolerance or weekday/room failure');
}
echo "Bidirectional matching passed\n";
