<?php
use local_connectattendance\lesson;
use local_connectattendance\persian_date;
use local_connectattendance\source;

require_once('../../config.php');
require_login();
require_once($CFG->dirroot.'/mod/adobeconnect/locallib.php');
require_once($CFG->dirroot.'/mod/adobeconnect/connect_class.php');
require_once($CFG->dirroot.'/mod/adobeconnect/connect_class_dom.php');
require_once(__DIR__.'/output.php');
require_once(__DIR__.'/roster.php');

$base = '/local/connectattendance/panel.php';
$category = optional_param('category',0,PARAM_INT);
$selected = array_unique(optional_param_array('courses',[],PARAM_INT));
$person = optional_param('reload',0,PARAM_BOOL) ? 0 : optional_param('person',0,PARAM_INT);
$role = optional_param('role','all',PARAM_ALPHA);
$mode = optional_param('mode','all',PARAM_ALPHA);
$export = optional_param('xlsx',0,PARAM_BOOL);
$run = optional_param('run',0,PARAM_BOOL) || $export;
$allcounts = optional_param('allcounts',0,PARAM_BOOL);
$now = time();
$cfg = get_config('local_connectattendance');
$limits = [(int)($cfg->full??80),(int)($cfg->partial??50),(int)($cfg->low??10)];
$limit = max(0,(int)($cfg->participantlimit??5));
$fmt = new IntlDateFormatter('fa_IR@calendar=persian',0,0,'Asia/Tehran',IntlDateFormatter::TRADITIONAL,'EEEE d MMMM yyyy');
$date = fn($t)=>$fmt->format($t);
$clock = fn($t)=>(new DateTimeImmutable('@'.$t))->setTimezone(new DateTimeZone('Asia/Tehran'))->format('H:i');
$cap = 'local/connectattendance:';
$deny = function() {
    throw new moodle_exception('nopermissions','error','','گزارش تجمیعی');
};
$cats = $branches = [];
foreach ($DB->get_records('course_categories',[], 'sortorder','id,name,path,visible') as $cat) {
    $ctx = context_coursecat::instance($cat->id);
    if (has_capability($cap.'panel',$ctx) && ($cat->visible || has_capability('moodle/category:viewhiddencategories',$ctx))) {
        $cats[$cat->id] = $cat;
    }
}
foreach ($cats as $cid=>$cat) {
    $parts = [];
    foreach (explode('/',$cat->path) as $ancestor) {
        if (isset($cats[$ancestor])) {
            $parts[] = $cats[$ancestor]->name;
        }
    }
    $branches[$cid] = implode(' / ',$parts);
}
if (!$branches || ($category && !isset($branches[$category]))) {
    $deny();
}
$category = $category ?: array_key_first($branches);
$PAGE->set_url($base,['category'=>$category]);
$PAGE->set_context(context_coursecat::instance($category));
$PAGE->set_title('گزارش تجمیعی حضور و غیاب');
$PAGE->set_heading('گزارش تجمیعی Adobe Connect');
$PAGE->requires->js(new moodle_url('/local/connectattendance/filters.js'));

$subtree = array_filter($cats,fn($c)=>str_starts_with($c->path.'/',$cats[$category]->path.'/'));
$courses = $activities = $people = [];
$canexport = $individual = true;
[$inside,$args] = $DB->get_in_or_equal(array_keys($subtree));
$sql = "SELECT c.* FROM {course} c WHERE c.category $inside AND EXISTS (
    SELECT 1 FROM {course_modules} cm JOIN {modules} m ON m.id=cm.module
    WHERE cm.course=c.id AND m.name=? AND cm.deletioninprogress=0) ORDER BY c.sortorder";
$args[] = 'adobeconnect';
foreach ($DB->get_records_sql($sql,$args) as $course) {
    if (!can_access_course($course,null,'',true) ||
            (!$course->visible && !has_capability('moodle/course:viewhiddencourses',context_course::instance($course->id)))) {
        continue;
    }
    foreach (get_fast_modinfo($course)->get_instances_of('adobeconnect') as $cm) {
        $ctx = context_module::instance($cm->id);
        if (!$cm->uservisible || !has_capability($cap.'view',$ctx) || !has_capability($cap.'panel',$ctx)) {
            continue;
        }
        $courses[$course->id] = $branches[$course->category].' / '.$course->fullname.' (#'.$course->id.')';
        if ($selected && !in_array($course->id,$selected)) {
            continue;
        }
        $allowed = has_capability($cap.'individual',$ctx);
        $individual = $individual && $allowed;
        $canexport = $canexport && has_capability($cap.'export',$ctx);
        $roster = lca_roster($cm,$course,$ctx);
        foreach ($roster['activityrooms'] as $room) {
            if ($allowed) {
                foreach ($room['members'] as $member) {
                    $people[$member] = $roster['names'][$member];
                }
            }
        }
        $activities[$cm->id] = compact('course','cm','roster');
    }
}
if (array_diff($selected,array_keys($courses)) || ($person && (!$individual || !isset($people[$person]))) ||
        ($export && (!$canexport || !$activities))) {
    $deny();
}
if ($run) {
    require_sesskey();
}
$fields = $bounds = [];
$error = '';
foreach (['from','to'] as $prefix) {
    foreach (['day','month','year'] as $part) {
        $fields[$prefix.$part] = optional_param($prefix.$part,0,PARAM_INT);
    }
    try {
        $bounds[$prefix] = persian_date::bound($fields[$prefix.'year'],$fields[$prefix.'month'],$fields[$prefix.'day'],$prefix==='to');
    } catch (InvalidArgumentException $e) {
        $error = 'تاریخ شمسی را بررسی کنید.';
    }
}
if (!$error && $bounds['to'] && $bounds['from']>$bounds['to']) {
    $error = 'تاریخ پایان پیش از شروع است.';
}
$roles = ['all'=>'همه افراد','teachers'=>'معلم','students'=>'دانش‌آموز'];
$modes = ['all'=>'همه سوابق','absent'=>'غایبان','late'=>'تأخیر','early'=>'تعجیل','low'=>'حضور کمتر از حد کامل',
    'gap'=>'دارای قطعی','missing'=>'ساعت ثبت نشده'];
if (!isset($roles[$role],$modes[$mode])) {
    throw new invalid_parameter_exception();
}
$labels = ['کامل','ناقص','کم','غایب'];
$rows = $issues = $totals = $times = $links = $colors = $bycourse = [];
$coursehead = ['درس','نقش','جلسات','نفرجلسه','غیبت','تأخیر','تعجیل','درصد حضور'];
$head = ['جلسه','درس','کلاس','نقش','نام و نام خانوادگی','شروع مبنا','پایان مبنا','مدت مبنا','حضور مفید','تأخیر','تعجیل','قطعی','درصد','وضعیت'];
$summaryhead = ['نام و نام خانوادگی','نقش','جلسات','غیبت','دفعات تأخیر','مجموع تأخیر','مجموع تعجیل','مبنای کل','حضور مفید','درصد کل'];
if ($run && !$error) {
    \core_php_time_limit::raise(300);
    $api = new source(false,$now);
    foreach ($activities as $cmid=>['course'=>$course,'cm'=>$cm,'roster'=>$roster]) {
        $saved = array_column($DB->get_records('local_connectattendance',['cmid'=>$cmid]),null,'sessionkey');
        foreach ($roster['activityrooms'] as ['room'=>$room,'gid'=>$gid,'members'=>$members]) {
            if (!$members || ($person && !in_array($person,$members))) {
                continue;
            }
            $title = $cm->name.($gid?' · '.groups_get_group_name($gid):'');
            $url = new moodle_url('/local/connectattendance/index.php',['id'=>$cmid]);
            try {
                $sessions = $api->sessions((int)$room->meetingscoid,0);
            } catch (Throwable $e) {
                $issues[] = [$course->fullname,$title,'—','فهرست جلسه‌ها دریافت نشد',$url];
                continue;
            }
            foreach ($sessions as $key=>$s) {
                $day = persian_date::key($s['a']);
                if ($day<$bounds['from'] || ($bounds['to'] && $day>$bounds['to']) ||
                        (!$allcounts && $s['b'] && $limit && $s['n']<=$limit)) {
                    continue;
                }
                $link = new moodle_url($url,['session'=>$key]);
                $when = $date($s['a']).' · '.$clock($s['a']).(!$s['b']?' · زنده':'');
                $warn = function($message) use (&$issues,$course,$title,$when,$link) {
                    $issues[] = [$course->fullname,$title,$when,$message,$link];
                };
                $w = $saved[$key] ?? null;
                if (!$w) {
                    $warn('ساعت رسمی ثبت نشده');
                    continue;
                }
                if ($mode==='missing') {
                    continue;
                }
                $end = $s['b'] ? (int)$w->timeend : min($now,(int)$w->timeend);
                if ($end <= $w->timestart) {
                    $warn('هنوز شروع نشده');
                    continue;
                }
                $live = !$s['b'] && $now <= $w->timeend;
                $breaks = json_decode($w->breaktimes??'[]',true);
                try {
                    $events = $api->events($key,$s,DAYSECS*($cfg->days??30));
                    if ($s['b'] && !array_intersect_key($events,$roster['duplicates'])) {
                        throw new RuntimeException();
                    }
                    $window = lesson::window($members,$roster['users'],$roster['logins'],$roster['duplicates'],
                        $events,$w->timestart,$end,$limits,$breaks);
                } catch (Throwable $e) {
                    $warn('دادهٔ ناقص یا خطای دریافت و محاسبه');
                    continue;
                }
                if (!$window) {
                    $warn('حضور معلم احراز نشد، دانش‌آموزان محاسبه نشدند');
                }
                foreach ($person ? [$person] : $members as $id) {
                    $u = $roster['users'][$id];
                    if ($role!=='all' && $u->kind!==$roles[$role]) {
                        continue;
                    }
                    $login = $roster['logins'][$id];
                    if (!$login || $roster['duplicates'][$login]!==1) {
                        $warn('شناسهٔ ورود مبهم است');
                        continue;
                    }
                    $r = lesson::grade($u->kind==='معلم',$window,$events[$login]??[],$w->timestart,$end,$limits,$breaks);
                    if (!$r || ($mode==='absent' && $r['status']!==3) || ($mode==='late' && !$r['late']) ||
                            ($mode==='early' && ($live || !$r['early'])) || ($mode==='gap' && !$r['count']) ||
                            ($mode==='low' && !$r['status'])) {
                        continue;
                    }
                    $early = $live ? null : $r['early'];
                    $name = $u->firstname.' '.$u->lastname.' (#'.$id.')';
                    $rows[] = [$when,$course->fullname,$title,$u->kind,$name,$clock($r['start']),$clock($r['end']),
                        lca_duration($r['duration']),lca_duration($r['seconds']),lca_duration($r['late']),lca_duration($early),
                        $r['count'],round($r['percent'],2),$labels[$r['status']]];
                    $links[] = $link;
                    $times[] = $s['a'];
                    $colors[] = ['BBF7D0','FED7AA','FECACA','991B1B'][$r['status']];
                    $bucket = $course->id.'-'.$u->kind;
                    $bycourse[$bucket] ??= [$course->fullname.' (#'.$course->id.')',$u->kind,[],0,0,0,0,0,0];
                    $bycourse[$bucket][2][$cmid.'-'.$key] = true;
                    $bycourse[$bucket][3]++;
                    $bycourse[$bucket][4] += (int)($r['status']===3);
                    $bycourse[$bucket][5] += (int)($r['late']>0);
                    $bycourse[$bucket][6] += (int)($early>0);
                    $bycourse[$bucket][7] += $r['seconds'];
                    $bycourse[$bucket][8] += $r['duration'];
                    $k = $id.'-'.$u->kind;
                    $totals[$k] ??= [$name,$u->kind,0,0,0,0,0,0,0];
                    foreach ([1,(int)($r['status']===3),(int)($r['late']>0),$r['late']??0,$early??0,$r['duration'],$r['seconds']] as $n=>$value) {
                        $totals[$k][$n+2] += $value;
                    }
                }
            }
        }
    }
    $api->close();
}
$summary = [];
foreach ($totals as $line) {
    $line[] = round(100*$line[8]/$line[7],2);
    foreach ([5,6,7,8] as $i) {
        $line[$i] = lca_duration($line[$i]);
    }
    $summary[] = $line;
}
$issuehead = ['درس','کلاس','جلسه','نیازمند بررسی'];
$coursebody = [];
foreach ($bycourse as $line) {
    $line[2] = count($line[2]);
    $line[7] = round(100*$line[7]/$line[8],2);
    $coursebody[] = array_slice($line,0,8);
}
if ($export && !$error) {
    lca_export([['جلسات',$head,$rows],['جمع افراد',$summaryhead,$summary],
        ['جمع درس‌ها',$coursehead,$coursebody],
        ['نیازمند بررسی',$issuehead,array_map(fn($i)=>array_slice($i,0,4),$issues)]],
        $colors,lca_filename($cats[$category]->name,'گزارش تجمیعی',$times,$date));
}
require __DIR__.'/panel_view.php';
