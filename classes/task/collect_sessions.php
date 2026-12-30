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
        if (!$rooms) {
            return;
        }
        $api = new source(false,$now);
        $state = json_decode((string)get_config(archive::PLUGIN,'collectorstate'),true) ?: [];
        $since = max($cut,$now-4*3600,($state['last'] ?? $now-3600)-600);
        try {
            try {
                $recent = $api->recently_closed($since);
                $state['last'] = $now;
            } catch (\Throwable $e) {
                mtrace('Recent Adobe transactions unavailable; using bounded rotation.');
                $recent = [];
            }
            [$batch,$queue,$cursor] = \local_connectattendance\room_batch::plan(
                $rooms,$state['queue'] ?? [],$recent,$state['cursor'] ?? 0);
            $errors = 0;
            $deferred = [];
            foreach ($batch as $index=>$room) {
                if ($errors >= 3 || time()-$now >= 90) {
                    $queue = array_merge(array_slice($batch,$index),$queue);
                    mtrace('Remaining Adobe rooms deferred.');
                    break;
                }
                try {
                    $complete = [];
                    $list = $api->sessions((int)$room,0,$complete);
                    uasort($list,fn($a,$b)=>$b['b']<=>$a['b']);
                    $missing = $retry = [];
                    foreach ($list as $key=>$s) {
                        if (!$s['b'] || $s['b'] < $cut || $s['b'] > $now) {
                            continue;
                        }
                        if (!isset($complete[$key])) {
                            $missing[$key] = $s;
                            if (count($missing) >= 3) {
                                break;
                            }
                        } else if ((!$complete[$key][0] || $complete[$key][1] != $s) && !$retry) {
                            $retry[$key] = $s;
                        }
                    }
                    if (count($missing)>2) {
                        $deferred[] = $room;
                    }
                    foreach (array_slice($missing+$retry,0,2,true) as $key=>$s) {
                        try {
                            $api->events($key,$s,$now-$cut);
                        } catch (\local_connectattendance\incomplete_events $e) {
                            continue;
                        }
                    }
                    $errors = 0;
                } catch (\Throwable $e) {
                    $errors++;
                    $deferred[] = $room;
                    mtrace('Adobe room deferred: '.$room);
                }
            }
            $state['cursor'] = $cursor;
            $state['queue'] = array_values(array_unique(array_merge($queue,$deferred)));
            set_config('collectorstate',json_encode($state),archive::PLUGIN);
        } finally {
            $api->close();
        }
    }
}
