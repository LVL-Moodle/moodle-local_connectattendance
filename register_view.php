<?php
defined('MOODLE_INTERNAL') || die();
require_once($CFG->dirroot.'/user/profile/lib.php');
$profileid = (int)($cfg->positionfield??0);
if (!$profileid) {
    foreach ($DB->get_records('user_info_field',[], 'id','id,name') as $field) {
        $normal = preg_replace('/[\s\x{200C}]+/u','',str_replace('ي','ی',$field->name));
        if (in_array($normal,['موقعیتفرد','موقعیت'],true)) {
            $profileid = $field->id;
            if ($normal==='موقعیتفرد') {
                break;
            }
        }
    }
}
$sorter = new Collator('fa_IR');
uasort($pupils,fn($a,$b)=>$sorter->compare($a,$b));
if ($run && !$error) {
    $students = [];
    foreach ($pupils as $id=>$name) {
        if ($personal ? !in_array($id,$chosen) : !isset($records[$id])) {
            continue;
        }
        $class = empty($cfg->positionfield) || $profileid === -1 ? ($departments[$id] ?? '') : '';
        if ($class === '' && $profileid > 0) {
            foreach (profile_get_user_fields_with_data($id) as $custom) {
                if ($custom->field->id == $profileid && $custom->is_visible() && $custom->data !== null) {
                    $class = trim(html_entity_decode(strip_tags($custom->display_data()),ENT_QUOTES,'UTF-8')) ?: '—';
                    break;
                }
            }
        }
        $students[$id] = [...$studentnames[$id],$class === '' ? '—' : $class];
    }
    if ($students) {
        $period = fn($value)=>str_replace(range(0,9),['۰','۱','۲','۳','۴','۵','۶','۷','۸','۹'],
            substr($value,0,4).'/'.substr($value,4,2).'/'.substr($value,6,2));
        $range = $period($bounds['from']).' ـ '.$period($bounds['to']);
        $caption = 'از '.$period($bounds['from']).' تا '.$period($bounds['to']);
        $book = \local_connectattendance\register_book::build($students,$records,$caption,$personal,$date);
        if ($export) {
            if ($issues) {
                $book->getSheet(0)->getComment('A1')->getText()->createTextRun(
                    count($issues).' مورد نیازمند بررسی از محاسبه کنار گذاشته شد.');
            }
            lca_send_book($book,($personal?'جزئیات حضور':'سیاهه حضور').' - '.str_replace('/','-',$range).'.xlsx');
        }
    } else {
        $error = 'در بازه و درس‌های انتخابی، جلسه معتبر برای دانش‌آموزان پیدا نشد.';
    }
}
echo $OUTPUT->header();
echo '<section class="lca" dir="rtl"><h2>'.$heading.'</h2>';
require __DIR__.'/branch.php';
if ($error) {
    echo $OUTPUT->notification($error,'warning');
}
if (!$activities) {
    echo $OUTPUT->notification('در این شاخه فعالیتی با مجوزهای لازم برای این خروجی وجود ندارد.','warning');
} else {
    echo '<form method="post" class="lca-fields" id="lca-filter" data-panel="1">
        <input type="hidden" name="category" value="'.$category.'">
        <input type="hidden" name="sesskey" value="'.sesskey().'">
        <details '.(!$run?'open ':'').'style="width:100%"><summary>انتخاب درس‌ها · '.($selected?count($selected).' درس':'تمام درس‌های مجاز').'</summary>
        <div style="max-height:16rem;overflow:auto">';
    foreach ($courses as $id=>$course) {
        echo '<label style="display:flex;align-items:center"><input type="checkbox" name="courses[]" value="'.$id.'"'.
            (in_array($id,$selected)?' checked':'').'>'.s($course).'</label>';
    }
    echo '</div><button class="btn btn-outline-secondary" name="reload" value="1">اعمال انتخاب درس‌ها</button></details>';
    echo \local_connectattendance\persian_date::picker('from','از تاریخ شمسی',$fields,$now);
    echo \local_connectattendance\persian_date::picker('to','تا تاریخ شمسی',$fields,$now);
    if ($limit) {
        echo '<label style="display:flex;align-items:center"><input type="checkbox" name="allcounts" value="1"'.
            ($allcounts?' checked':'').'>شامل جلسات با '.$limit.' نفر یا کمتر</label>';
    }
    if ($personal) {
        echo '<fieldset style="width:100%"><legend>انتخاب یک یا چند دانش‌آموز</legend>
            <input id="lca-search" type="search" placeholder="جستجو در دانش‌آموزان" aria-label="جستجوی دانش‌آموز">
            <span id="lca-count" aria-live="polite"></span>
            <div id="lca-pupils">';
        $familycounts = array_count_values(array_column($studentnames,1));
        foreach ($pupils as $id=>$name) {
            [$first,$last] = $studentnames[$id];
            $image = new \core\output\user_picture($avatars[$id]);
            $image->size = 100;
            $label = s($people[$id]);
            echo '<label class="lca-person" title="'.$label.'"><input type="checkbox" name="pupils[]" value="'.$id.
                '" aria-label="'.$label.'"'.(in_array($id,$chosen)?' checked':'').'><span>'.
                '<img loading="lazy" width="72" height="72" alt="" src="'.s($image->get_url($PAGE)->out(false)).'">'.
                '<b>'.s($last ?: $first).'</b>'.($last && $familycounts[$last]>1 ? '<small>'.s($first).'</small>' : '').
                '</span></label>';
        }
        echo '</div></fieldset>';
    }
    echo '<p style="width:100%">فقط جلسات پایان‌یافته با ساعت رسمی و حضور تأییدشدهٔ معلم محاسبه می‌شوند.</p>';
    echo '<div id="lca-date-alert" role="alert" class="alert alert-warning w-100" hidden>بازه زمانی انتخاب نشده</div>';
    echo '<button class="btn btn-outline-primary" name="run" value="1">پیش‌نمایش</button>
        <button class="btn btn-primary" name="xlsx" value="1">دانلود اکسل</button></form>';
}
if ($run) {
    echo '<div id="lca-result">';
}
if ($run && !$error) {
    echo '<p>'.count($records).' دانش‌آموز با جلسهٔ معتبر · '.array_sum(array_map('count',$records)).' نفرجلسه</p>';
    require __DIR__.'/preview.php';
    if ($records) {
        echo '<details><summary>بررسی تعداد جلسات هر دانش‌آموز</summary><p>غیبت هم یک جلسه محسوب می‌شود. فهرست بر اساس عضویت فعلی در درس‌ها و گروه‌های مجاز است.</p>';
        foreach ($pupils as $id=>$name) {
            if ($personal && !in_array($id,$chosen)) {
                continue;
            }
            $list = $records[$id] ?? [];
            echo '<details><summary>'.s($name).' · '.count($list).' جلسه</summary><ol>';
            usort($list,fn($a,$b)=>$a['stamp']<=>$b['stamp']);
            foreach ($list as $item) {
                echo '<li>'.s($date($item['stamp']).' · '.$clock($item['stamp']).' · '.$item['course'].' · '.$item['room']).'</li>';
            }
            echo '</ol></details>';
        }
        echo '</details>';
    }
}
if ($run) {
    foreach ($issues as [$course,$room,$when,$warning,$link]) {
        echo html_writer::div(html_writer::link($link,s($course.' · '.$room.' · '.$when)).' — '.s($warning),'alert alert-warning');
    }
    echo '</div>';
}
echo '</section>';
echo $OUTPUT->footer();

