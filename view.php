<?php
defined('MOODLE_INTERNAL') || die();
$labels = \local_connectattendance\calculator::LABELS;
$palette = \local_connectattendance\calculator::COLORS;
$head = ['جلسه','کلاس','نام کاربری','نام','نام خانوادگی','شروع محاسبه','پایان محاسبه','مدت مبنا','اولین ورود مؤثر','آخرین خروج مؤثر','تأخیر','تعجیل','تعداد قطعی','زمان قطعی','حضور مفید','درصد','وضعیت پذیرش'];
$body = $colors = $extra = [];
array_splice($head,2,0,['نقش']);
array_splice($head,8,0,['زنگ تفریح']);
$breaklabel = fn($items)=>implode('، ',array_map(fn($pair)=>$clock($pair[0]).' تا '.$clock($pair[1]),$items)) ?: '—';
$counts = ['معلم'=>array_fill(0,5,0),'دانش‌آموز'=>array_fill(0,5,0)];
$title = fn($s) => $date($s['a']).' · '.$clock($s['a']).(!$s['b']?' · زنده':'');
foreach ($rows as $r) {
    $u = $r['user'];
    $s = $r['s'];
    $j = $r['status'];
    $counts[$u->kind][$j]++;
    $status = $labels[$j].(!$s['b']?' تا این لحظه':'');
    $colors[] = $palette[$j];
    $line = [$title($s),$s['room'],$u->username,$u->firstname,$u->lastname,$clock($r['start']),$clock($r['end']),
        $breaklabel($r['breaks']),lca_duration($r['duration']),$clock($r['first']),$clock($r['last']),
        lca_duration($r['late']),lca_duration(!$s['b'] && $now <= ($windows[$hours[$r['k']] ?? 0]->timeend ?? $now) ? null : $r['early']),
        $r['count'],lca_duration($r['gap']),lca_duration($r['seconds']),$export ? $r['percent'] : round($r['percent']),$status];
    array_splice($line,2,0,[$u->kind]);
    $body[] = $line;
    $info = '';
    foreach ($r['events'] as [$a,$b,$open]) {
        $exit = $open ? 'آنلاین' : $clock($b);
        $info .= '<div dir="ltr">'.$clock($a).' → '.$exit.'</div>';
    }
    $extra[] = '<details><summary>جزئیات</summary><div>تعداد قطعی · '.$r['count'].'</div>'.
        '<div>اولین ورود مؤثر · '.$clock($r['first']).'</div><div>آخرین خروج مؤثر · '.$clock($r['last']).'</div>'.
        '<div>مبنای حضور · '.lca_duration($r['duration']).'</div>'.($info ?: 'اتصالی ثبت نشده').'</details>';
}
$summary = [];
foreach ($labels as $i=>$label) {
    $summary[] = [$label,$counts['دانش‌آموز'][$i]];
}
if ($export && $token && !$temporary) {
    redirect($url(['previewid'=>'']),'ساعت موقت منقضی شده یا ساعت رسمی تغییر کرده است. گزارش را دوباره بررسی کنید.');
}
if ($export && $key && isset($coverageissues[$key])) {
    redirect($url(),$coverageissues[$key]);
}
if ($export && $key && \local_connectattendance\schedule::excluded($windows[$hours[$key]??0]??null,$cfg)) {
    redirect($url(),'ابتدا ساعت پیشنهادی سیستم را تأیید کنید.');
}
if ($export && ($key || $uid)) {
    $times = array_map(fn($row)=>$row['s']['a'],$rows);
    foreach ($missing as $k=>$message) {
        $times[] = $sessions[$k]['a'];
    }
    $filename = ($temporary?'موقت - ':'').lca_filename(format_string($course->fullname),format_string($cm->name),
        $times ?: array_column($visible,'a'),$date);
    $columns = [0,2,4,5,6,7,8,9,10,11,12,13,14,16,17,18];
    $headers = ['جلسه','نقش','نام','نام خانوادگی','شروع کلاس','پایان کلاس','زنگ تفریح','مبنا حضور',
        'اولین ورود مؤثر','آخرین خروج مؤثر','تأخیر','تعجیل','تعداد قطعی','حضور مفید','درصد حضور','وضعیت پذیرش'];
    $exportrows = array_map(fn($line)=>array_map(fn($col)=>$line[$col],$columns),$body);
    $book = \local_connectattendance\register_book::course([['حضور',$headers,$exportrows],
        ['خلاصه',['وضعیت در نتایج فیلترشده','تعداد یا توضیح'],$summary]],mb_substr($filename,0,-5));
    lca_send_book($book,$filename);
}
$PAGE->requires->js(new moodle_url('/local/connectattendance/filters.js',['v'=>2026122321]));
if (!$key && !$uid) {
    $PAGE->requires->js(new moodle_url('/local/connectattendance/hosts.js',['v'=>2026123008]));
    $PAGE->requires->js(new moodle_url('/local/connectattendance/coverage.js',['v'=>2026122331]));
}
echo $OUTPUT->header();
if ($key && isset($sessions[$key]) && !$sessions[$key]['b'] && !$save) {
    $target = json_encode($url()->out(false), JSON_HEX_TAG | JSON_HEX_AMP);
    $PAGE->requires->js_init_code("var dirty=false;document.querySelectorAll('.lca-fields').forEach(function(f){
        f.addEventListener('input',function(){dirty=true;});});
        setTimeout(function(){if(!dirty && !document.querySelector('.lca details[open]')) location.replace($target);},60000);");
}
echo '<section dir="rtl" class="lca"><h2>گزارش حضور و غیاب · '.s($cm->name).'</h2>';
$link = fn($href,$text)=>html_writer::link($href,$text,['class'=>'btn btn-outline-primary m-1']);
if ($fromlive) {
    echo $link(new moodle_url('/local/connectattendance/live.php'),'بازگشت به کلاس‌های در حال برگزاری');
} else if ($key || $uid) {
    echo $link($url(['session'=>'','student'=>0,'status'=>-1,'q'=>'']),'بازگشت به فهرست جلسات');
}
if ($key && isset($sessions[$key]) && !$sessions[$key]['b']) {
    $groupid = (int)$sessions[$key]['gid'];
    if (!$cm->groupmode || has_capability('moodle/site:accessallgroups',$ctx) ||
            ($groupid && groups_is_member($groupid,$USER->id))) {
        $join = new moodle_url('/mod/adobeconnect/join.php',[
            'id'=>$id,'groupid'=>$groupid,'sesskey'=>sesskey(),
        ]);
        echo html_writer::link($join,'پیوستن به کلاس',[
            'class'=>'btn btn-success m-1','target'=>'_blank','rel'=>'noopener noreferrer',
        ]);
    }
}
if ($edit) {
    echo $link($url(['refresh'=>1,'sesskey'=>sesskey()]),'بازخوانی از ادوبی');
}
echo '<p>زمان تهران · '.$date($now).' · '.$clock($now).' | فقط حضور آنلاین</p>';
if ($key && isset($coverageissues[$key])) {
    $session = $sessions[$key];
    echo '<h4>'.s($title($session)).' · '.s($session['room']).'</h4>';
    echo html_writer::div(s($coverageissues[$key]),'alert alert-warning');
    $raw = new html_table();
    $raw->head = ['نقش','نام','نام خانوادگی','ورود','خروج','مدت اتصال'];
    foreach ($session['members'] as $member) {
        $login = $logins[$member] ?? '';
        if (($uid && $uid!=$member) || $login==='' || ($duplicates[$login]??0)!==1) {
            continue;
        }
        $person = $users[$member];
        $intervals = $directevents[$login] ?? [];
        sort($intervals);
        foreach ($intervals as [$in,$out]) {
            $raw->data[] = [s($person->kind),s($person->firstname),s($person->lastname),
                $clock($in),$clock($out),lca_duration($out-$in)];
        }
    }
    if ($raw->data) {
        echo '<p>سوابق خام اتصال به وقت تهران · بدون محاسبهٔ حضور، غیبت یا تأخیر</p>';
        echo html_writer::div(html_writer::table($raw),'table-responsive');
    } else {
        echo '<p>سابقهٔ قابل نمایش برای اعضای این کلاس پیدا نشد.</p>';
    }
    echo '</section>';
    echo $OUTPUT->footer();
    return;
}
echo '<form method="get" id="lca-filter" class="lca-fields"><input type="hidden" name="id" value="'.$id.'">';
if ($key) {
    echo '<input type="hidden" name="session" value="'.s($key).'">';
    echo html_writer::empty_tag('input',['type'=>'hidden','name'=>'fromlive','value'=>(int)$fromlive]);
    foreach ($datefields + compact('state','showall','order','official') as $name=>$value) {
        echo html_writer::empty_tag('input',['type'=>'hidden','name'=>$name,'value'=>$value]);
    }
}
$select = function($field,$label,$options,$value) {
    echo '<label>'.$label.html_writer::select($options,$field,$value,false,['class'=>'form-select']).'</label>';
};
$select('student','گزارش فردی',[0=>'همه افراد']+$people,$uid);
if ($temporary) {
    echo html_writer::empty_tag('input',['type'=>'hidden','name'=>'previewid','value'=>$token]);
}
if (!$key) {
    if ($uid) {
        $select('state','جلسه',[''=>'همه','live'=>'در حال برگزاری','done'=>'پایان‌یافته'],$state);
    }
    echo \local_connectattendance\persian_date::picker('from','از تاریخ شمسی',$datefields,$now);
    echo \local_connectattendance\persian_date::picker('to','تا تاریخ شمسی',$datefields,$now);
}
if ($key || $uid) {
    $select('status','وضعیت',[-1=>'همه']+$labels,$filter);
    $select('sort','مرتب‌سازی',['name'=>$uid?'تازه‌ترین':'نام خانوادگی','percent'=>'درصد','seconds'=>'حضور مفید',
        'late'=>'تأخیر','early'=>'تعجیل'],$sort);
    echo '<label>جستجو<input name="q" value="'.s($search).'"></label>';
}
echo '<noscript><button>اعمال فیلتر</button></noscript></form>';
foreach ($errors as $message) {
    echo $OUTPUT->notification(s($message),'warning');
}
if (!$key && $dateerror) {
    echo $OUTPUT->notification($dateerror,'warning');
} else if (!$visible) {
    echo '<p>جلسه‌ای پیدا نشد. فیلترها و دسترسی گروه را بررسی کنید.</p>';
}
$sessionurl = fn($k)=>$url(['session'=>$k,'status'=>-1,'q'=>'']);
if (!$key && !$uid) {
    $editorids = array_unique(array_filter(array_column($windows,'registeredby')));
    $editors = $editorids ? $DB->get_records_list('user','id',$editorids,'','id,firstname,lastname') : [];
    $table = new html_table();
    $column = function($label,$field,$choices,$value) {
        $current = $choices[$value] ?? reset($choices);
        $active = $current !== reset($choices) ? ' is-filtered' : '';
        return '<label class="lca-heading'.$active.'" title="'.s($current).'">'.$label.
            '<span aria-hidden="true">▾</span>'.
            html_writer::select($choices,$field,$value,false,['form'=>'lca-filter','class'=>'lca-column','aria-label'=>$label]).
            '</label>';
    };
    $limitlabel = str_replace(range(0,9),['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],(string)$participantlimit);
    $table->head = [
        $column('تاریخ جلسه','order',['new'=>'جدیدترین','old'=>'قدیمی‌ترین'],$order),
        $column('وضعیت','state',[''=>'همه','live'=>'در حال برگزاری','done'=>'پایان‌یافته'],$state),
        'ساعت شروع','ساعت پایان',
        $participantlimit ? $column('شرکت‌کننده','showall',[0=>'بیش از '.$limitlabel.' نفر',1=>'نمایش همه'],(int)$showall) : 'شرکت‌کننده',
        $column('ساعت رسمی','official',[''=>'همه','yes'=>'ثبت شده','no'=>'ثبت نشده'],$official),'وضعیت ثبت','گزارش'];
    foreach ($visible as $k=>$s) {
        $w = $windows[$hours[$k]??0]??null;
        $by = $w->registeredby ?? null;
        $source = !$w ? 'ثبت نشده' : ($by===null ? 'ثبت‌کننده نامشخص' :
            ((int)$by===0 ? '<span class="lca-system">ثبت شده توسط سیستم</span>' :
            (isset($editors[$by]) ? 'ثبت شده توسط '.s($editors[$by]->firstname.' '.$editors[$by]->lastname) : 'ثبت‌کننده نامشخص')));
        if (!empty($w->systemapproved)) {
            $source = 'تأیید شده توسط '.
                (isset($editors[$by]) ? s($editors[$by]->firstname.' '.$editors[$by]->lastname) : 'کاربر ناشناس');
        }
        $action = html_writer::link($sessionurl($k),$w?'مشاهده':($edit?'تعیین ساعت':'تعیین ساعت موقت'),
            ['class'=>'btn btn-outline-primary lca-session-action '.($w?'lca-view':'lca-set')]);
        if (\local_connectattendance\schedule::pending($w)) {
            if (empty($cfg->includepending)) {
                $action = 'در انتظار تأیید';
            }
            if ($edit) {
                $dialog = 'lca-confirm-'.(int)$w->id;
                $action = '<div class="lca-hour-actions">'.
                    html_writer::link($url(['session'=>$k,'status'=>-1,'q'=>'','manual'=>1]),'تعیین ساعت',['class'=>'btn btn-outline-primary lca-session-action lca-set']).
                    '<button type="button" class="btn btn-outline-primary lca-session-action lca-approve" data-hours="'.$dialog.'" aria-haspopup="dialog"
                    aria-controls="'.$dialog.'">تأیید سیستم و مشاهده</button></div>'.
                    '<dialog class="lca-dialog" dir="rtl" id="'.$dialog.'" aria-labelledby="'.$dialog.'-title">'.
                    '<h4 id="'.$dialog.'-title">تأیید ساعت رسمی جلسه</h4>'.
                    '<p>'.s($s['room']).' · '.$date($s['a']).'</p>'.
                    '<p>شروع رسمی <bdi>'.$clock($w->timestart).'</bdi> · پایان رسمی <bdi>'.$clock($w->timeend).'</bdi></p>'.
                    '<p>زنگ تفریح · '.$breaklabel(json_decode($w->breaktimes??'[]',true)).'</p>'.
                    '<p>سیستم این ساعت را به‌صورت خودکار تعیین کرده و ممکن است اشتباه باشد. آیا درستی این برنامه را تأیید می‌کنید؟</p>'.
                    '<div class="lca-confirm-actions"><button type="button" class="btn btn-outline-secondary" data-close autofocus>خیر</button>';
                $confirm = ['session'=>$k,'confirmhours'=>1,'accepted'=>1,
                    'snapshot'=>\local_connectattendance\schedule::snapshot($w)];
                $action .= $OUTPUT->single_button($url($confirm+['staylist'=>1]),'تأیید','post').
                    $OUTPUT->single_button($url($confirm+['status'=>-1,'q'=>'']),'تأیید و مشاهده','post').'</div></dialog>';
            }
        }
        if (!$s['b']) {
            $action = html_writer::link($sessionurl($k),'مشاهده آنلاین',
                ['class'=>'btn btn-outline-primary lca-session-action lca-view','data-lca-hosts'=>$s['sco']]);
        } else {
            $action = '<div data-lca-check="'.s($k).'"><span data-wait>'.
                $link($sessionurl($k),'بررسی داده‌ها…').'</span><div data-actions hidden>'.$action.'</div></div>';
        }
        $table->data[] = [$date($s['a']),$s['b']?'پایان‌یافته':'<span class="lca-live">در حال برگزاری</span>',
            $clock($s['a']),$s['b']?$clock($s['b']):'—',$s['n'],
            $w ? $clock($w->timestart).' تا '.$clock($w->timeend) : 'ثبت نشده',
            html_writer::span($source,'',['id'=>'lca-session-'.$k]),$action];
    }
    echo html_writer::div(html_writer::table($table),'table-responsive');
} else {
    if ($key && isset($sessions[$key])) {
        $s = $sessions[$key];
        $w = $windows[$hours[$key]??0]??null;
        echo '<h4>'.$title($s).' تا '.($s['b']?$clock($s['b']):'اکنون').'</h4>';
        if (!$s['b'] && !$w) {
            echo '<p>گزارش زنده از شروع واقعی جلسه تا ساعت '.$clock($now).' محاسبه شده است. این بازه به‌عنوان ساعت رسمی ذخیره نمی‌شود.</p>';
        }
        if (!empty($teaching)) {
            echo '<p>بازهٔ دانش‌آموزان با توجه به حضور معلم · '.$clock($teaching[0]).' تا '.$clock($teaching[1]).'</p>';
        }
        $savedbreaks = json_decode($w->breaktimes ?? '[]',true);
        if (\local_connectattendance\schedule::pending($w)) {
            echo '<p class="lca-system">پیشنهاد سیستم در انتظار تأیید است و طبق تنظیمات در گزارش '.(empty($cfg->includepending)?'محاسبه نمی‌شود':'محاسبه می‌شود').'. </p>';
        }
        if ($w) {
            $net = $w->timeend-$w->timestart-array_sum(array_map(fn($pair)=>$pair[1]-$pair[0],$savedbreaks));
            echo '<p>'.($temporary?'ساعت موقت':'ساعت رسمی').' · '.$clock($w->timestart).' تا '.$clock($w->timeend).
                ' | زنگ تفریح · '.$breaklabel($savedbreaks).' | کل زمان آموزشی · '.lca_duration($net).'</p>';
        }
        if (!$edit && (!$w || $temporary)) {
            echo '<p>ساعت و زنگ‌های تفریح موقت فقط برای گزارش و اکسل شما استفاده می‌شوند و تا ۳۰ دقیقه در همین نشست قابل استفاده‌اند. ساعت رسمی کلاس تغییر نمی‌کند.</p>';
            echo lca_hours_form($url(),$s,$temporary,null,false,false,true);
            if ($s['b'] && !$w && empty($coverageissues[$key])) {
                unset($missing[$key]);
            }
        }
        if ($edit) {
            $proposal = $w ? null : \local_connectattendance\schedule::suggest($s,$windows,$sessions,count($rooms)===1);
            echo lca_hours_form($url(),$s,$w,$proposal,false,optional_param('manual',0,PARAM_BOOL));
            if ($s['b'] && (!$w || \local_connectattendance\schedule::excluded($w,$cfg)) && empty($coverageissues[$key])) {
                unset($missing[$key]);
            }
        }
    }
    foreach ($missing as $k=>$message) {
        echo '<div class="alert alert-warning">'.$link($sessionurl($k),$title($sessions[$k])).s($message).'</div>';
    }
    if ($body) {
        echo '<div class="lca-fields">';
        foreach ($counts as $kind=>$totals) {
            if (!array_sum($totals)) {
                continue;
            }
            echo '<div>'.$kind.' ';
            foreach ($labels as $i=>$label) {
                echo html_writer::span($label.' · '.$totals[$i],'mx-2');
            }
            echo '</div>';
        }
        echo $link($url(['xlsx'=>1,'sesskey'=>sesskey()]),'دریافت اکسل');
        echo '</div><div class="table-responsive"><table class="table"><thead><tr>';
        $displayhead = ['نقش','نام','نام خانوادگی','تأخیر','تعجیل','حضور مفید','درصد'];
        if (!$key) {
            array_unshift($displayhead,'جلسه');
        }
        $columns = array_map(fn($name)=>array_search($name,$head,true),$displayhead);
        foreach (array_merge($displayhead,['وضعیت پذیرش','ریز ورود و خروج']) as $h) {
            echo '<th>'.$h.'</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($body as $i=>$line) {
            $status = array_pop($line);
            echo '<tr>';
            foreach ($columns as $col) {
                echo '<td>'.s((string)$line[$col]).'</td>';
            }
            echo '<td><strong style="background:#'.$colors[$i].';color:'.(in_array($colors[$i],['166534','991B1B'])?'white':'#172132').'">'.
                $status.'</strong></td><td>'.$extra[$i].'</td></tr>';
        }
        echo '</tbody></table></div>';
    } else if (!$missing && empty($proposal)) {
        echo '<p>ردیفی مطابق فیلترها و گروه کلاس پیدا نشد.</p>';
    }
}
echo '</section>';
echo $OUTPUT->footer();
