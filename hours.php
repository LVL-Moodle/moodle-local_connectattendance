<?php
defined('MOODLE_INTERNAL') || die();
use local_connectattendance\schedule;

function lca_hours_form($url,$s,$w,$prior,$modal=false,$manual=false,$temporary=false) {
    $plan = $w ?: schedule::plan($s,$prior);
    $breaks = json_decode($plan->breaktimes??'[]',true);
    $tz = new DateTimeZone('Asia/Tehran');
    $input = static function($name,$time,$label,$required=false) use ($tz) {
        $value = $time ? (new DateTimeImmutable('@'.$time))->setTimezone($tz)->format('H:i:s') : '';
        $value = preg_replace('/:00$/','',$value);
        return '<label>'.$label.'<input type="text" dir="ltr" placeholder="14:30" maxlength="8" autocomplete="off" '.
            'class="lca-hour" name="'.$name.'" value="'.$value.'"'.($required?' required':'').'></label>';
    };
    $approval = schedule::pending($w) ? schedule::snapshot($w) : '';
    $html = '<form method="post" class="lca-fields lca-hours" action="'.$url->out().'">
        <input type="hidden" name="sesskey" value="'.sesskey().'"><input type="hidden" name="'.($temporary?'previewhours':'save').'" value="1">'.
        ($manual && $approval?'<input type="hidden" name="manual" value="1">':'').
        ($approval?'<input type="hidden" name="approval" value="'.$approval.'">':'').
        ($modal?'<input type="hidden" name="inline" value="1">':'').
        $input('start',$plan->timestart,'شروع رسمی',true).$input('end',$plan->timeend,'پایان رسمی',true);
    if (!$w && $prior) {
        $fmt = new IntlDateFormatter('fa_IR@calendar=persian',0,0,$tz,IntlDateFormatter::TRADITIONAL,'EEEE d MMMM yyyy');
        $clock = fn($time)=>(new DateTimeImmutable('@'.$time))->setTimezone($tz)->format('H:i:s');
        $times = array_map($clock,array_merge([$prior->timestart,$prior->timeend],array_merge(...json_decode($prior->breaktimes??'[]',true))));
        $html .= '<div class="lca-prior">نزدیک‌ترین برنامهٔ ثبت‌شده · '.$fmt->format($prior->timestart).' · '.
            $times[0].' تا '.$times[1].'<button type="button" class="btn btn-link" data-prior="'.s(json_encode($times)).'">استفاده از این ساعت و زنگ‌ها</button></div>';
    }
    $html .= '<div class="lca-pauses">';
    foreach ($breaks ?: [[null,null]] as [$p,$r]) {
        $html .= '<div class="lca-break">'.$input('pause[]',$p,'شروع زنگ تفریح (اختیاری)').
            $input('resume[]',$r,'پایان زنگ تفریح').'<button type="button" class="btn btn-link">حذف زنگ تفریح</button></div>';
    }
    return $html.'</div><button type="button" class="btn btn-outline-primary lca-add">افزودن زنگ تفریح</button>
        <button class="btn btn-primary" type="submit">'.($temporary?'محاسبهٔ موقت بدون ثبت':($approval && !$manual?'تأیید سیستم و مشاهده':'ثبت ساعت و محاسبه')).'</button>
        <div class="lca-hours-error" role="alert"></div></form>';
}

function lca_read_hours($cmid,$key,$s) {
    $read = fn($v)=>schedule::read($s['a'],$v);
    $a = $read(required_param('start', PARAM_RAW_TRIMMED));
    $b = $read(required_param('end', PARAM_RAW_TRIMMED));
    if ($b <= $a || $b <= $s['a'] || ($s['b'] && $a >= $s['b'])) {
        throw new InvalidArgumentException('پایان باید پس از شروع باشد و بازه با جلسه هم‌پوشانی داشته باشد.');
    }
    $pauses = optional_param_array('pause',[],PARAM_RAW_TRIMMED);
    $resumes = optional_param_array('resume',[],PARAM_RAW_TRIMMED);
    $breaks = [];
    foreach (array_keys($pauses + $resumes) as $i) {
        $p = $pauses[$i] ?? '';
        $r = $resumes[$i] ?? '';
        if ($p!=='' || $r!=='') {
            $breaks[] = [$read($p),$read($r)];
        }
    }
    try {
        $breaks = \local_connectattendance\calculator::validate_breaks($breaks,$a,$b);
    } catch (InvalidArgumentException $e) {
        throw new InvalidArgumentException('زمان زنگ‌های تفریح باید داخل کلاس و بدون هم‌پوشانی باشد.');
    }
    return (object)['cmid'=>$cmid,'sessionkey'=>$key,'timestart'=>$a,'timeend'=>$b,'roomscoid'=>$s['sco'],
        'breaktimes'=>json_encode($breaks)];
}

function lca_save_hours($cmid,$key,$s,$inline) {
    global $USER;
    $approval = optional_param('approval','',PARAM_ALPHANUM);
    $record = lca_read_hours($cmid,$key,$s);
    $record->registeredby = $USER->id;
    $record->systemapproved = 0;
    if (schedule::store($record,!$inline || $approval!=="",false,$approval ?: null,!$inline && optional_param('manual',0,PARAM_BOOL))!==$record) {
        throw new InvalidArgumentException('ساعت این جلسه قبلاً ثبت شده است. پیش‌نمایش را تازه کنید.');
    }
    return $record;
}
