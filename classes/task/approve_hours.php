<?php
namespace local_connectattendance\task;
defined('MOODLE_INTERNAL') || die();

use local_connectattendance\schedule;
use local_connectattendance\source;

final class approve_hours extends \core\task\scheduled_task {
    public function get_name() {
        return 'تطبیق ساعت جلسات پایان‌یافته با همه هفته‌های هم‌روز';
    }

    public function execute() {
        global $DB,$CFG;
        if (!schedule::enabled()) {
            return;
        }
        require_once($CFG->dirroot.'/mod/adobeconnect/locallib.php');
        require_once($CFG->dirroot.'/mod/adobeconnect/connect_class.php');
        require_once($CFG->dirroot.'/mod/adobeconnect/connect_class_dom.php');
        $now = time();
        $tz = new \DateTimeZone('Asia/Tehran');
        $weekday = fn($stamp)=>(new \DateTimeImmutable('@'.$stamp))->setTimezone($tz)->format('N');
        $days = [$weekday($now),$weekday($now-DAYSECS)];
        $sql = "SELECT DISTINCT cm.id, cm.instance
                  FROM {local_connectattendance} h
                  JOIN {course_modules} cm ON cm.id=h.cmid
                  JOIN {modules} m ON m.id=cm.module
                 WHERE m.name=? AND cm.deletioninprogress=0 AND m.visible=1";
        $api = new source(false,$now);
        try {
            foreach ($DB->get_records_sql($sql,['adobeconnect']) as $cm) {
                $valid = \local_connectattendance\coverage::task_validator($api,(int)$cm->id);
                $rooms = $DB->get_records('adobeconnect_meeting_groups',['instanceid'=>$cm->instance]);
                $saved = array_column($DB->get_records('local_connectattendance',['cmid'=>$cm->id]),null,'sessionkey');
                $candidates = array_filter($saved,fn($w)=>in_array($weekday($w->timestart),$days,true));
                foreach ($rooms as $room) {
                    if (!array_filter($candidates,fn($w)=>!$w->roomscoid || $w->roomscoid==$room->meetingscoid)) {
                        continue;
                    }
                    try {
                        $sessions = $api->sessions((int)$room->meetingscoid,0);
                        foreach ($sessions as $key=>$s) {
                            if (!$s['b'] || $s['b']<$now-DAYSECS || isset($saved[$key])) {
                                continue;
                            }
                            schedule::automatic($cm->id,$key,$s,$saved,$sessions,count($rooms)===1,$valid);
                        }
                    } catch (\Throwable $e) {
                        mtrace('Could not check Adobe Connect activity '.$cm->id);
                    }
                }
            }
        } finally {
            $api->close();
        }
    }
}
