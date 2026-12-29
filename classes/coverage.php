<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class coverage {
    public static function inspect(source $api,string $key,array $session,array $members,array $roster,object $cfg): array {
        try {
            $events = $api->events($key,$session,DAYSECS*($cfg->days??30));
            return [$events,$session['b'] ? self::warning($members,$roster,$events,$cfg) : ''];
        } catch (incomplete_events $e) {
            return [$e->events,'دادهٔ ناکافی · سوابق دریافتی کامل نیست. این جلسه از محاسبات کنار گذاشته شد.'];
        } catch (\Throwable $e) {
            return [[], 'دریافت سوابق جلسه ممکن نشد. بازخوانی از ادوبی را امتحان کنید.'];
        }
    }

    public static function task_validator(source $api,int $cmid): callable {
        global $CFG;
        require_once($CFG->dirroot.'/local/connectattendance/roster.php');
        $cm = get_coursemodule_from_id('adobeconnect',$cmid,0,false,MUST_EXIST);
        $course = get_course($cm->course);
        $roster = lca_roster(get_fast_modinfo($course)->get_cm($cmid),$course,\context_module::instance($cmid),true);
        $cfg = get_config('local_connectattendance');
        return static function($key,$s) use ($api,$roster,$cfg) {
            foreach ($roster['activityrooms'] as $entry) {
                if ($entry['room']->meetingscoid==$s['sco']) {
                    return self::inspect($api,$key,$s,$entry['members'],$roster,$cfg)[1]==='';
                }
            }
            return false;
        };
    }

    // Compare the full room roster with raw logins, before applying any time or report filters.
    public static function warning(array $members, array $roster, array $events, object $cfg): string {
        $total = count($members);
        if (!$total) {
            return 'فهرست اعضای کلاس در دسترس نیست.';
        }
        $missing = 0;
        foreach ($members as $id) {
            $login = $roster['logins'][$id] ?? '';
            if ($login === '' || ($roster['duplicates'][$login] ?? 0) !== 1 || empty($events[$login])) {
                $missing++;
            }
        }
        $limit = (int)($cfg->missingpct ?? -1);
        $over = $limit < 0 ? $missing * 3 > $total : $missing * 100 > $total * $limit;
        if (!$over && $missing < $total) {
            return '';
        }
        return "دادهٔ ناکافی · برای $missing نفر از $total عضو کلاس، سابقهٔ ورود و خروج قابل تطبیق پیدا نشد. این جلسه از محاسبات کنار گذاشته شد.";
    }
}
