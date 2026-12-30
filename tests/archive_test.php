<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class archive_test extends \advanced_testcase {
    public function test_retention_and_incomplete_refresh(): void {
        $this->resetAfterTest();
        $now = time();
        set_config('days',365,archive::PLUGIN);
        $events = ['student'=>[[$now-200,$now-100,false]]];
        foreach ([1,30,31,364,366] as $day) {
            $end = $now-$day*DAYSECS;
            $s = ['sco'=>7,'a'=>$end-3600,'b'=>$end,'n'=>1];
            archive::store("k$day",$s,$events,true);
            archive::store("k$day",$s,[],false);
        }
        $list = archive::sessions(7,$now);
        $this->assertCount(4,$list);
        $this->assertEmpty(archive::sessions(8,$now));
        archive::purge($now-30*DAYSECS,true);
        archive::store('k31',$list['k31'],$events,true);
        $this->assertCount(2,archive::sessions(7,$now));
        $this->assertSame($events,archive::read('k30')[1]);
        $this->assertNull(archive::read('k31'));
    }
}
