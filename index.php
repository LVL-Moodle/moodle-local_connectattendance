<?php
use local_connectattendance\source;
use local_connectattendance\coverage;
use local_connectattendance\calculator;

require_once('../../config.php');
require_once($CFG->dirroot.'/mod/adobeconnect/locallib.php');
require_once($CFG->dirroot.'/mod/adobeconnect/connect_class.php');
require_once($CFG->dirroot.'/mod/adobeconnect/connect_class_dom.php');
require_once(__DIR__.'/output.php');

$id = optional_param('id',0,PARAM_INT);
if (!$id) {
    redirect(new moodle_url('/local/connectattendance/panel.php'));
}
$cm = get_coursemodule_from_id('adobeconnect', $id, 0, false, MUST_EXIST);
$course = get_course($cm->course);
require_login($course, true, $cm);
$ctx = context_module::instance($id);
$cm = get_fast_modinfo($course)->get_cm($id);
$edit = \local_connectattendance\permissions::allows('edit',$ctx);
if (!$edit && !\local_connectattendance\permissions::allows('view',$ctx)) {
    throw new moodle_exception('nopermissions','error','','دیدن گزارش یک درس');
}
$checking = optional_param('checkcoverage',0,PARAM_BOOL);
if ($checking) {
    require_sesskey();
    $requested = array_slice(optional_param_array('keys',[],PARAM_ALPHANUM),0,12);
    \core\session\manager::write_close();
}
$key = optional_param('session','',PARAM_ALPHANUM);
$currentroom = $key === 'current' ? required_param('room',PARAM_INT) : null;
$uid = optional_param('student',0,PARAM_INT);
$state = optional_param('state','',PARAM_ALPHA);
$showall = optional_param('showall',0,PARAM_BOOL);
$order = optional_param('order','new',PARAM_ALPHA);
$official = optional_param('official','',PARAM_ALPHA);
$refresh = optional_param('refresh',0,PARAM_BOOL);
$export = optional_param('xlsx',0,PARAM_BOOL);
$save = optional_param('save',0,PARAM_BOOL);
$filter = optional_param('status',-1,PARAM_INT);
$search = trim(optional_param('q','',PARAM_TEXT));
$sort = optional_param('sort','name',PARAM_ALPHA);
$datefields = [];
foreach (['from','to'] as $prefix) {
    foreach (['year','month','day'] as $part) {
        $datefields[$prefix.$part] = optional_param($prefix.$part,0,PARAM_INT);
    }
}
$dateerror = '';
try {
    $from = \local_connectattendance\persian_date::bound($datefields['fromyear'],$datefields['frommonth'],$datefields['fromday'],false);
    $to = \local_connectattendance\persian_date::bound($datefields['toyear'],$datefields['tomonth'],$datefields['today'],true);
    if ($from && $to && $from > $to) {
        $dateerror = 'تاریخ شروع نباید بعد از تاریخ پایان باشد.';
    }
} catch (InvalidArgumentException $e) {
    $dateerror = 'تاریخ شمسی معتبر نیست. سال را انتخاب کنید و روز و ماه را بررسی کنید.';
}
$preview = optional_param('previewhours',0,PARAM_BOOL);
$token = optional_param('previewid','',PARAM_ALPHANUM);
if (($save || $refresh || optional_param('confirmhours',0,PARAM_BOOL)) && !$edit) {
    throw new moodle_exception('nopermissions','error','','تعیین و تأیید ساعت رسمی');
}
if ($save || $refresh || $export || $preview) {
    require_sesskey();
}
$base = '/local/connectattendance/index.php';
$fromlive = optional_param('fromlive',0,PARAM_BOOL);
$args = ['fromlive'=>(int)$fromlive,'id'=>$id,'session'=>$key,'student'=>$uid] + compact('state','sort','showall','order','official') + $datefields + ['q'=>$search,'status'=>$filter];
$url = function($extra=[]) use ($base,&$args) {
    $params = $extra+$args;
    if (empty($params['session'])) {
        unset($params['previewid']);
    }
    return new moodle_url($base,$params);
};
$PAGE->set_url($url());
$PAGE->set_context($ctx);
$PAGE->set_title('گزارش حضور و غیاب');
$PAGE->set_heading($course->fullname);
$cfg = get_config('local_connectattendance');
$participantlimit = max(0,(int)($cfg->participantlimit ?? 5));
$limits = \local_connectattendance\calculator::limits($cfg);
$now = time();
$tz = new DateTimeZone('Asia/Tehran');
$clock = fn($t) => $t ? (new DateTimeImmutable('@'.$t))->setTimezone($tz)->format('H:i:s') : '—';
$jalali = new IntlDateFormatter('fa_IR@calendar=persian',0,0,$tz,IntlDateFormatter::TRADITIONAL,'EEEE d MMMM yyyy');
$date = fn($t) => $jalali->format($t);
$api = new source($refresh,$now);
require_once(__DIR__.'/roster.php');
$roster = lca_roster($cm,$course,$ctx);
$users = $roster['users'];
$names = $roster['names'];
$logins = $roster['logins'];
$duplicates = $roster['duplicates'];
$rooms = $roster['rooms'];
$sessions = $people = $errors = $rows = $missing = [];
foreach ($roster['activityrooms'] as ['room'=>$room,'gid'=>$gid,'members'=>$members]) {
    if ($currentroom !== null && (int)$room->meetingscoid !== $currentroom) {
        continue;
    }
    foreach ($members as $member) {
        $people[$member] = $names[$member];
    }
    if ($uid && !in_array($uid,$members)) {
        continue;
    }
    try {
        // Only a completed-only listing can reuse an older snapshot without missing newly opened rooms.
        $list = $currentroom !== null ? $api->live($currentroom) : $api->sessions((int)$room->meetingscoid, ($checking || ($state==='done' && !$key && !$uid)) ? 60*($cfg->minutes??15) : 0);
        foreach ($list as $k=>$s) {
            $sessions[$k] = ['gid'=>$gid,'members'=>$members,'room'=>$gid ? groups_get_group_name($gid) : $cm->name] + $s;
        }
    } catch (Throwable $e) {
        $errors[] = 'دریافت فهرست جلسات از ادوبی ناموفق بود. اتصال و دسترسی گزارش را بررسی کنید.';
    }
}
if ($currentroom !== null) {
    if (!$sessions || $checking || data_submitted()) {
        $api->close();
        redirect(new moodle_url('/local/connectattendance/live.php'),
            $errors ? reset($errors) : 'این کلاس دیگر فعال یا در دسترس نیست.');
    }
    uasort($sessions,fn($x,$y)=>$y['a']<=>$x['a']);
    $args['session'] = $key = array_key_first($sessions);
    $PAGE->set_url($url());
}
$coverageissues = [];
$check = function($k,$s) use ($api,$cfg,$roster,&$coverageissues) {
    [$events,$warning] = coverage::inspect($api,$k,$s,$s['members'],$roster,$cfg);
    if ($warning!=='') {
        $coverageissues[$k] = $warning;
    }
    return $events;
};
$valid = function($k,$s) use ($check,&$coverageissues) {
    $check($k,$s);
    return !isset($coverageissues[$k]);
};
if ($checking) {
    $results = [];
    foreach ($requested as $k) {
        if (!empty($sessions[$k]['b'])) {
            $check($k,$sessions[$k]);
            $results[$k] = $coverageissues[$k] ?? '';
        }
    }
    $api->close();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($results);
    exit;
}
uasort($sessions,fn($x,$y)=>$y['a']<=>$x['a']);
$windows = $DB->get_records('local_connectattendance',['cmid'=>$id]);
$hours = array_column($windows,'id','sessionkey');
require_once(__DIR__.'/hours.php');
$directevents = null;
if ($key && isset($sessions[$key]) && $sessions[$key]['b']) {
    $directevents = $check($key,$sessions[$key]);
    if (isset($coverageissues[$key]) && data_submitted() &&
            ($preview || $save || optional_param('confirmhours',0,PARAM_BOOL))) {
        $api->close();
        if (optional_param('inline',0,PARAM_BOOL)) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok'=>false,'error'=>$coverageissues[$key]]);
            exit;
        }
        redirect($url(),$coverageissues[$key]);
    }
}

if (data_submitted() && optional_param('confirmhours',0,PARAM_BOOL)) {
    require_sesskey();
    $w = $windows[$hours[$key]??0] ?? null;
    if (empty($_POST['accepted']) || !isset($sessions[$key]) || !\local_connectattendance\schedule::pending($w)) {
        redirect($url(),'وضعیت این جلسه تغییر کرده است.');
    }
    $record = clone $w;
    $record->registeredby = $USER->id;
    try {
        \local_connectattendance\schedule::store($record,true,false,required_param('snapshot',PARAM_ALPHANUM));
    } catch (InvalidArgumentException $e) {
        redirect($url(),$e->getMessage());
    }
    if (optional_param('staylist',0,PARAM_BOOL)) {
        $listurl = $url(['session'=>'']);
        $listurl->set_anchor('lca-session-'.$key);
        redirect($listurl);
    }
    redirect($url());
}
if ($save && data_submitted()) {
    $inline = optional_param('inline',0,PARAM_BOOL);
    $problem = '';
    try {
        if (!isset($sessions[$key])) {
            throw new InvalidArgumentException('جلسه در دسترس نیست.');
        }
        $approved = lca_save_hours($id,$key,$sessions[$key],$inline);
        if (\local_connectattendance\schedule::enabled()) {
            $windows[$approved->id] = $approved;
            foreach ($sessions as $otherkey=>$other) {
                if ($key===$otherkey || isset($hours[$otherkey]) || $other['sco']!==$sessions[$key]['sco'] ||
                        (new DateTimeImmutable('@'.$other['a']))->setTimezone($tz)->format('N') !==
                        (new DateTimeImmutable('@'.$approved->timestart))->setTimezone($tz)->format('N')) {
                    continue;
                }
                \local_connectattendance\schedule::automatic($id,$otherkey,$other,$windows,$sessions,count($rooms)===1,$valid);
            }
        }
    } catch (InvalidArgumentException $e) {
        $problem = $e->getMessage();
    }
    if ($inline) {
        $api->close();
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok'=>!$problem,'error'=>$problem]);
        exit;
    }
    if (!$problem) {
        $api->close();
        redirect($url());
    }
    $errors[] = $problem;
}
// A temporary window is scoped to this login and session. Never pass it to the scheduler.
$temporary = null;
if (!$edit && $key && !isset($coverageissues[$key]) && isset($sessions[$key]) && !isset($hours[$key]) && ($preview || $token)) {
    $drafts = array_filter($SESSION->lca_previews ?? [],fn($item)=>$item['expires']>$now && $item['user']==$USER->id);
    if ($preview && data_submitted()) {
        try {
            $temporary = lca_read_hours($id,$key,$sessions[$key]);
            $token = bin2hex(random_bytes(16));
            $drafts[$token] = ['user'=>$USER->id,'expires'=>$now+1800,'window'=>$temporary];
            $SESSION->lca_previews = array_slice($drafts,-20,null,true);
        } catch (InvalidArgumentException $e) {
            $errors[] = $e->getMessage();
        }
    } else if (isset($drafts[$token])) {
        $candidate = $drafts[$token]['window'];
        if ($candidate->cmid==$id && $candidate->sessionkey===$key) {
            $temporary = $candidate;
        }
    }
    if ($temporary) {
        $args['previewid'] = $token;
    } else if ($token) {
        $errors[] = 'گزارش موقت منقضی شده است. ساعت را دوباره وارد کنید.';
    }
}
$templates = $windows;
foreach ($sessions as $k=>$s) {
    if ($temporary || $preview || $token || isset($hours[$k]) || !$s['b'] || ($key && $key!==$k)) {
        continue;
    }
    $auto = \local_connectattendance\schedule::automatic($id,$k,$s,$templates,$sessions,count($rooms)===1,
        $directevents!==null ? fn($k,$s)=>!isset($coverageissues[$k]) : $valid);
    if ($auto) {
        $windows[$auto->id] = $auto;
        $hours[$k] = $auto->id;
    }
}
if ($temporary) {
    $windows[-1] = $temporary;
    $hours[$key] = -1;
}
$visible = [];
if (!$key && !$uid && $order==='old') {
    $sessions = array_reverse($sessions,true);
}
foreach ($sessions as $k=>$s) {
    if (!$key && !$uid && ((!$showall && $s['b'] && $participantlimit && $s['n'] <= $participantlimit) ||
            ($official==='yes' && !isset($hours[$k])) || ($official==='no' && isset($hours[$k])))) {
        continue;
    }
    $day = \local_connectattendance\persian_date::key($s['a']);
    if ($key ? $key !== $k : ($dateerror || ($from && $day<$from) || ($to && $day>$to) ||
            ($state==='live' && $s['b']) || ($state==='done' && !$s['b']))) {
        continue;
    }
    $visible[$k] = $s;
    if (!$uid && !$key) {
        continue;
    }
    $events = $directevents ?? $check($k,$s);
    if (isset($coverageissues[$k])) {
        $missing[$k] = $coverageissues[$k];
        continue;
    }
    $w = $windows[$hours[$k]??0] ?? null;
    if (!$w && !$s['b'] && $key) {
        // A live snapshot is never persisted or used as an official-hours template.
        $w = (object)['timestart'=>$s['a'],'timeend'=>$now,'breaktimes'=>'[]'];
    }
    if (!$w) {
        $missing[$k] = 'ساعت رسمی وارد نشده است. برای محاسبه، ساعت جلسه را ثبت کنید.';
        continue;
    }
    if (\local_connectattendance\schedule::excluded($w,$cfg)) {
        $missing[$k] = 'ساعت پیشنهادی سیستم در انتظار تأیید است.';
        continue;
    }
    $start = (int)$w->timestart;
    $end = $s['b'] ? (int)$w->timeend : min($now,(int)$w->timeend);
    if ($end <= $start) {
        $missing[$k] = 'هنوز زمان رسمی کلاس شروع نشده است.';
        continue;
    }
    try {
        $breaks = json_decode($w->breaktimes ?? '[]',true);
        $teaching = \local_connectattendance\lesson::window($s['members'],$users,$logins,$duplicates,
            $events,$start,$end,$limits,$breaks);
        foreach ($uid ? [$uid] : $s['members'] as $i) {
            $user = $users[$i];
            $login = $logins[$i];
            if (!$login || $duplicates[$login]>1) {
                $errors[] = $names[$i].' — شناسه ورود مبهم است. نیاز به بررسی دارد.';
                continue;
            }
            $r = \local_connectattendance\lesson::grade($user->kind==='معلم',$teaching,
                $events[$login]??[],$start,$end,$limits,$breaks,$cfg,!$s['b'] && $now <= $w->timeend);
            if (!$r) {
                $missing[$k] = 'حضور معلم در ساعت رسمی احراز نشد. حضور و غیبت دانش‌آموزان محاسبه نشد.';
                continue;
            }
            if (($filter>=0 && $filter!==$r['status']) || ($search!=='' && mb_stripos($names[$i],$search)===false)) {
                continue;
            }
            $rows[] = $r + compact('user','s','start','end','k');
        }
    } catch (InvalidArgumentException $e) {
        $missing[$k] = 'حد نصاب‌ها را در تنظیمات اصلاح کنید.';
    } catch (Throwable $e) {
        $missing[$k] = 'داده‌های حضور کامل نیست یا شناسه‌ها تطبیق ندارند. بازخوانی کنید. غیبت محاسبه نشد.';
    }
}
$api->close();
if (in_array($sort,['percent','late','early','seconds'])) {
    usort($rows,fn($x,$y)=>(($y['user']->kind==='معلم')<=>($x['user']->kind==='معلم')) ?: ($y[$sort]<=>$x[$sort]));
} else if (!$uid) {
    $collator = new Collator('fa_IR');
    usort($rows, function($x,$y) use ($collator) {
        $a = $x['user'];
        $b = $y['user'];
        if ($a->kind==='معلم' || $b->kind==='معلم') {
            return ($b->kind==='معلم')<=>($a->kind==='معلم');
        }
        return $collator->compare($a->lastname.' '.$a->firstname,$b->lastname.' '.$b->firstname);
    });
}
require(__DIR__.'/view.php');
