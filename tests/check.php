<?php
if (PHP_SAPI !== 'cli') {
    exit;
}
define('MOODLE_INTERNAL',true);
require __DIR__.'/../classes/calculator.php';
require __DIR__.'/../classes/source.php';
use local_connectattendance\calculator;
use local_connectattendance\source;
function check($ok) {
    if (!$ok) {
        throw new Exception('Unexpected attendance result');
    }
}
$start = strtotime('2026-01-01T09:00:00Z');
// Minutes from 08:10. Teaching resumes at 09:10 after a 15-minute break.
$lesson = fn($events,$end=105,$breaks=[[45,60]])=>calculator::evaluate($events,0,$end,[90,75,50,30],$breaks);
foreach ([[[0,105]],[[0,45],[60,105]],[[0,50],[55,105]]] as $connections) {
    $x = $lesson($connections);
    check($x['duration']===90 && $x['seconds']===90 && $x['percent']==100 && !$x['count'] && !$x['gap']);
}
$x = $lesson([[0,45],[65,105]]);
check($x['seconds']===85 && $x['gap']===5 && $x['count']===1);
check($lesson([[45,60]])['status']===4);
check($lesson([[48,105]])['late']===45);
check($lesson([[0,59]])['early']===45);
check($lesson([[0,55]],55)['duration']===45);
check($lesson([[0,105]],105,[[20,30],[45,60]])['seconds']===80);
try {
    calculator::validate_breaks([[10,20],[19,30]],0,105);
    check(false);
} catch (InvalidArgumentException $e) {
    echo "Break checks passed\n";
}
$now = $start+600;
$s = ['a'=>$start,'b'=>null,'sco'=>12,'n'=>1];
$r = simplexml_load_string('<row sco-id="12"><login>Alex</login><date-created>2026-01-01T09:02:00Z</date-created><status>in-progress</status></row>');
$events = source::parse([$r],$s,$now);
$calc = fn($e,$end=600)=>calculator::evaluate($e,$start,$start+$end,[90,75,50,30]);
$x = $calc($events['alex']);
check($x['seconds']===480 && $x['status']===1 && $x['late']===120);
check($calc([])['status']===4);
check($calc($events['alex'],3600)['status']===4);
$x = $calc([[$start+51,$now+60],[$start-10,$start+40],[$start+30,$start+50]]);
check($x['gap']===1 && $x['count']===1 && $x['seconds']===599 && !$x['late'] && !$x['early']);
foreach ([0=>4,179=>4,180=>3,299=>3,300=>2,449=>2,450=>1,539=>1,540=>0,600=>0] as $sec=>$expected) {
    check($calc([[$start,$start+$sec]])['status']===$expected);
}
try {
    source::parse([],$s,$now);
    check(false);
} catch (RuntimeException $e) {
    echo "Attendance tests passed\n";
}
require __DIR__.'/../classes/register_book.php';
[$problems,$quality] = \local_connectattendance\register_book::stats([
    ['late'=>60,'early'=>0,'gap'=>30,'status'=>0],
    ['late'=>0,'early'=>0,'gap'=>90,'status'=>4],
]);
check($problems == [1,0.5,1,0,0,0,2,1,2]);
check($quality == [1,0,0,0,1,0.5,0,0,0,0.5]);
echo "Register checks passed\n";
$partial = simplexml_load_string('<row sco-id="12"><login>Alex</login><date-created>2026-01-01T09:02:00Z</date-created><date-closed>2026-01-01T09:04:00Z</date-closed></row>');
try {
    source::parse([$partial],['b'=>$now,'n'=>2]+$s,$now);
    check(false);
} catch (\local_connectattendance\incomplete_events $e) {
    check($e->events === ['alex'=>[[$start+120,$start+240,false]]]);
    echo "Partial attendance retained for read-only inspection\n";
}

$fixture = new class {
    public int $calls = 0;
    public string $_xmlresponse = '';
    public function get_connection() { return true; }
    public function create_request($params) {
        check($params === ['action'=>'report-active-meetings']);
        $this->calls++;
        $this->_xmlresponse = '<results><status code="ok"/><report-active-meetings>
            <sco sco-id="12" active-participants="2"><date-begin>2026-01-01T09:00:00Z</date-begin></sco>
            <sco sco-id="13" active-participants="0"/><sco sco-id="14" active-participants="1"/>
            <sco sco-id="9000" active-participants=""/></report-active-meetings></results>';
    }
};
$api = (new ReflectionClass(source::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(source::class,'connection'))->setValue($api,$fixture);
$active = $api->active_rooms();
check($fixture->calls === 1 && $active[12]['n'] === 2 && $active[9000]['n'] === null);
check(array_keys(array_intersect_key($active,array_fill(1,1186,true))) === [12,14]);
check($active[14]["n"] === 1 && !isset($active[13]));
echo "Active room lookup passed\n";

require_once __DIR__.'/../classes/room_batch.php';
$rooms = range(1,1186);
$plan = \local_connectattendance\room_batch::class;
[$batch,$queue,$cursor] = $plan::plan($rooms,[],range(1000,1100),0);
check(count($batch)===40 && $cursor===10 && count($queue)===71 && in_array(1000,$batch,true));
$seen = [];
for ($step=0;$step<119;$step++) {
    [$batch,$queue,$cursor] = $plan::plan($rooms,$queue,[1187],$cursor);
    check(count($batch)<=40 && !in_array(1187,$batch,true));
    $seen = array_merge($seen,$batch);
}
check(count(array_unique($seen))===1186 && !$queue);
echo "Bounded cache rotation passed\n";
