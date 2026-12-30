<?php
if (PHP_SAPI !== 'cli') exit;
define('MOODLE_INTERNAL',true);
require __DIR__.'/../classes/online_people.php';
use local_connectattendance\online_people;
$s = ['a'=>strtotime('2026-01-01T09:00:00Z'),'b'=>null,'sco'=>12];
$row = fn($id,$status='in-progress',$room=12)=>simplexml_load_string(
    "<row principal-id='$id' sco-id='$room'><login>user$id</login><status>$status</status>".
    "<date-created>2026-01-01T09:02:00Z</date-created></row>");
$rows = [$row(1),$row(1),$row(2,'completed'),$row(3),$row(4),$row(5,'in-progress',13)];
$hosts = array_map(fn($id)=>simplexml_load_string(
    "<principal principal-id='$id' permission-id='host'><name>Host$id</name></principal>"),[1,2,5]);
$teachers = ['user3'=>'Teacher','user2'=>'Absent'];
$data = online_people::match($s,$rows,$hosts,$teachers);
if ($data !== ['hosts'=>['Host1'],'teachers'=>['Teacher']] ||
        online_people::match($s,$rows,null,$teachers)['hosts'] !== null) {
    throw new Exception('Invalid host or teacher list');
}
echo "Online host checks passed\n";
