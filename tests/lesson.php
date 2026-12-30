<?php
if (PHP_SAPI !== 'cli') {
    exit;
}
define('MOODLE_INTERNAL',true);
require __DIR__.'/../classes/calculator.php';
require __DIR__.'/../classes/lesson.php';
use local_connectattendance\lesson;

function expect_lesson($condition) {
    if (!$condition) {
        throw new Exception('Unexpected teaching window or grade');
    }
}
$limits = [90,75,50,30];
$users = [(object)['kind'=>'معلم'],(object)['kind'=>'دانش‌آموز'],(object)['kind'=>'معلم']];
$logins = ['t','s','other'];
$events = ['t'=>[[900,6000]],'s'=>[[-90,7300]]];
$window = fn($events,$breaks=[])=>lesson::window([0,1,2],$users,$logins,array_count_values($logins),$events,0,7200,$limits,$breaks);
$w = $window($events);
expect_lesson($w===[900,6000]);
$t = lesson::grade(true,$w,$events['t'],0,7200,$limits,[]);
expect_lesson($t['late']===900 && $t['early']===1200 && $t['duration']===7200);
$s = lesson::grade(false,$w,$events['s'],0,7200,$limits,[]);
expect_lesson($s['duration']===5100 && $s['seconds']===5100 && $s['percent']==100 && !$s['late'] && !$s['early']);
$s = lesson::grade(false,$w,[[960,2700],[3300,5880]],0,7200,$limits,[[120,240],[2700,3300],[6100,6200]]);
expect_lesson($s['late']===60 && $s['early']===120 && $s['duration']===4500 && !$s['gap']);
expect_lesson($window([])===null && lesson::grade(false,null,[],0,7200,$limits,[])===null);
expect_lesson($window($events+['other'=>[[-60,7800]]])===[0,7200]);
expect_lesson(lesson::grade(false,$w,[],0,7200,$limits,[])['status']===4);
echo "Teacher and student windows passed\n";
$grace = fn($events,$a=3,$b=3,$live=false)=>lesson::grade(false,[0,1200],$events,0,1200,$limits,[],
    (object)['lategrace'=>$a,'earlygrace'=>$b],$live);
$r = $grace([[180,1020]]);
expect_lesson(!$r['late'] && !$r['early'] && $r['seconds']===1200 && $r['first']===180 && $r['last']===1020 && !$r['status']);
$r = $grace([[181,1019]]);
expect_lesson($r['late']===181 && $r['early']===181 && $r['seconds']===838);
$r = $grace([[180,500],[530,1020]],3,0);
expect_lesson($r['gap']===30 && $r['early']===180 && $r['seconds']===990);
expect_lesson($grace([])['status']===4 && $grace([[180,1020]],3,3,true)['seconds']===1020);
expect_lesson($grace([[180,1020]],0,3)['late']===180);
echo "Grace period checks passed\n";

$live = ['t'=>[[100,700,true]], 's'=>[[220,700,true]]];
$span = lesson::window([0,1],$users,$logins,array_count_values($logins),$live,100,700,$limits,[]);
$grade = lesson::grade(false,$span,$live['s'],100,700,$limits,[],null,true);
expect_lesson($grade['seconds']===480 && $grade['duration']===600 && $grade['percent']==80);
expect_lesson(lesson::grade(false,$span,[],100,700,$limits,[],null,true)['percent']==0);
echo "Live snapshot passed\n";
