<?php
namespace local_connectattendance\task;
defined('MOODLE_INTERNAL') || die();

use local_connectattendance\archive;
use local_connectattendance\source;

final class collect_sessions extends \core\task\scheduled_task {
    public function get_name() {
        return 'ذخیره و پاک‌سازی سوابق حضور ادوبی کانکت';
    }

    public function execute() {
        global $DB,$CFG;
        $now = time();
        $cut = archive::cutoff($now);
        archive::purge($cut);
        if ($cut >= $now) {
            return;
        }
        require_once($CFG->dirroot.'/mod/adobeconnect/locallib.php');
        require_once($CFG->dirroot.'/mod/adobeconnect/connect_class.php');
        require_once($CFG->dirroot.'/mod/adobeconnect/connect_class_dom.php');
        $rooms = $DB->get_fieldset_sql("SELECT DISTINCT g.meetingscoid
            FROM {adobeconnect_meeting_groups} g JOIN {course_modules} cm ON cm.instance=g.instanceid
            JOIN {modules} m ON m.id=cm.module WHERE m.name=? AND m.visible=1 AND cm.deletioninprogress=0",['adobeconnect']);
        $api = new source(false,$now);
        try {
            foreach ($rooms as $room) {
                try {
                    $list = $api->sessions((int)$room,0);
                } catch (\Throwable $e) {
                    mtrace('Room unavailable: '.$room);
                    continue;
                }
                uasort($list,fn($a,$b)=>$b['b']<=>$a['b']);
                foreach ($list as $key=>$s) {
                    if (!$s['b'] || $s['b'] < $cut || $s['b'] > $now) {
                        continue;
                    }
                    try {
                        $api->events($key,$s,$now-$cut);
                    } catch (\local_connectattendance\incomplete_events $e) {
                        continue;
                    } catch (\Throwable $e) {
                        mtrace('Attendance unavailable: '.$key);
                    }
                }
            }
        } finally {
            $api->close();
        }
    }
}
