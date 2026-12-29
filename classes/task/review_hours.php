<?php
namespace local_connectattendance\task;
defined('MOODLE_INTERNAL') || die();

use local_connectattendance\schedule;
use local_connectattendance\source;

final class review_hours extends \core\task\adhoc_task {
    public function get_name() {
        return 'بازبینی سراسری ساعت‌های رسمی';
    }

    public function execute() {
        global $DB,$CFG;
        $lock = \core\lock\lock_config::get_lock_factory('local_connectattendance')->get_lock('review',0);
        if (!$lock) {
            return;
        }
        $result = ['state'=>'running','margin'=>(int)$this->get_custom_data()->margin,
            'added'=>0,'changed'=>0,'removed'=>0,'unmatched'=>0,'protected'=>0,'errors'=>0];
        $publish = static function() use (&$result) {
            set_config('reviewresult',json_encode($result),'local_connectattendance');
        };
        $api = null;
        try {
            $publish();
            require_once($CFG->dirroot.'/mod/adobeconnect/locallib.php');
            require_once($CFG->dirroot.'/mod/adobeconnect/connect_class.php');
            require_once($CFG->dirroot.'/mod/adobeconnect/connect_class_dom.php');
            $now = time();
            $api = new source(true,$now);
            $sql = "SELECT cm.id,cm.instance FROM {course_modules} cm JOIN {modules} m ON m.id=cm.module
                      WHERE m.name=? AND cm.deletioninprogress=0";
            foreach ($DB->get_records_sql($sql,['adobeconnect']) as $cm) {
                if (empty($this->get_custom_data()->removeunmatched) || !schedule::enabled() || schedule::margin()!==$result['margin']) {
                    $result['state']='stopped';
                    return;
                }
                $valid = \local_connectattendance\coverage::task_validator($api,(int)$cm->id);
                $rooms = $DB->get_records('adobeconnect_meeting_groups',['instanceid'=>$cm->instance]);
                $saved = array_column($DB->get_records('local_connectattendance',['cmid'=>$cm->id]),null,'sessionkey');
                // Never use a previous automatic decision to validate itself via another week.
                $templates = array_filter($saved,fn($w)=>!isset($w->registeredby) || (int)$w->registeredby!==0);
                foreach ($rooms as $room) {
                    try {
                        $list = $api->sessions((int)$room->meetingscoid,0);
                    } catch (\Throwable $e) {
                        $result['errors']++;
                        mtrace('Session list unavailable for activity '.$cm->id);
                        continue;
                    }
                    foreach ($list as $key=>$s) {
                        if (!$s['b'] || $s['b']>$now) {
                            continue;
                        }
                        $old = $saved[$key] ?? null;
                        if ($old && (!isset($old->registeredby) || (int)$old->registeredby!==0)) {
                            $result['protected']++;
                            continue;
                        }
                        $record = schedule::matching($s,$templates,$list,count($rooms)===1,$result['margin']);
                        if (!$record) {
                            if (!$old) {
                                $result['unmatched']++;
                            } else if (schedule::remove_automatic($old)) {
                                $result['removed']++;
                            } else {
                                $result['protected']++;
                            }
                            continue;
                        }
                        if ($old && $record->timestart==$old->timestart && $record->timeend==$old->timeend &&
                                $record->breaktimes===$old->breaktimes) {
                            continue;
                        }
                        if (!$valid($key,$s)) {
                            $result['errors']++;
                            continue;
                        }
                        $record->cmid = $cm->id;
                        $record->sessionkey = $key;
                        $record->roomscoid = $s['sco'];
                        $record->registeredby = 0;
                        if (schedule::store($record,true,true)===$record) {
                            $result[$old?'changed':'added']++;
                        } else {
                            $result['protected']++;
                        }
                    }
                }
                $publish();
            }
            $result['state']='done';
        } catch (\Throwable $e) {
            $result['state']='failed';
            throw $e;
        } finally {
            try {
                $publish();
                $api?->close();
            } finally {
                $lock->release();
            }
        }
    }
}
