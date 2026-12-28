<?php
defined('MOODLE_INTERNAL') || die();
echo $OUTPUT->header();
echo '<section class="lca" dir="rtl"><h2>گزارش تجمیعی حضور و غیاب</h2>';
if ($canexport && $activities) {
    echo html_writer::link(new moodle_url('/local/connectattendance/register.php',['category'=>$category]),'سیاهه و کیفیت حضور',['class'=>'btn btn-outline-primary m-1']);
    if ($individual) {
        echo html_writer::link(new moodle_url('/local/connectattendance/student.php',['category'=>$category]),'جزئیات دانش‌آموزان',['class'=>'btn btn-outline-primary m-1']);
    }
}
echo '<form class="lca-fields" method="get"><label>شاخه یا سال تحصیلی'.
    html_writer::select($branches,'category',$category,false).'</label><button class="btn btn-outline-primary">باز کردن شاخه</button></form>';
echo '<p>شاخهٔ انتخابی و زیرشاخه‌های مجاز آن · '.count($courses).' درس · '.count($activities).' فعالیت انتخاب‌شده</p>';
if (!$courses) {
    echo $OUTPUT->notification('درس قابل دسترس با فعالیت ادوبی در این شاخه یافت نشد.','info');
} else {
    echo '<form method="post" class="lca-fields" id="lca-filter" data-panel="1">
        <input type="hidden" name="category" value="'.$category.'">
        <input type="hidden" name="sesskey" value="'.sesskey().'">
        <details style="width:100%"><summary>انتخاب درس‌ها · '.($selected?count($selected).' درس':'کل شاخه').'</summary>
        <p>برای کل شاخه، هیچ درسی را تیک نزنید. پس از تغییر درس‌ها فهرست افراد را بازخوانی کنید.</p>
        <div style="max-height:16rem;overflow:auto">';
    foreach ($courses as $id=>$course) {
        echo '<label style="display:flex;align-items:center;gap:.6rem"><input type="checkbox" name="courses[]" value="'.$id.'"'.
            (in_array($id,$selected)?' checked':'').'>'.s($course).'</label>';
    }
    echo '</div><button type="submit" class="btn btn-outline-secondary" name="reload" value="1">بازخوانی افراد</button></details>';
    if ($individual) {
        asort($people);
        echo '<label>گزارش فردی'.html_writer::select([0=>'همه افراد']+$people,'person',$person,false).'</label>';
    }
    echo '<label>گروه افراد'.html_writer::select($roles,'role',$role,false).'</label>';
    echo '<label>نوع گزارش'.html_writer::select($modes,'mode',$mode,false).'</label>';
    echo \local_connectattendance\persian_date::picker('from','از تاریخ شمسی',$fields,$now);
    echo \local_connectattendance\persian_date::picker('to','تا تاریخ شمسی',$fields,$now);
    if ($limit) {
        echo '<label style="display:flex;align-items:center"><input type="checkbox" name="allcounts" value="1"'.
            ($allcounts?' checked':'').'>شامل جلسات پایان‌یافته با '.$limit.' نفر یا کمتر</label>';
    }
    echo '<button class="btn btn-primary" name="run" value="1">دریافت گزارش</button>';
    if ($canexport && $activities) {
        echo '<button class="btn btn-outline-primary" name="xlsx" value="1">دریافت اکسل</button>';
    }
    echo '</form>';
}
if ($error) {
    echo $OUTPUT->notification($error,'warning');
} else if ($run) {
    $render = function(array $head,array $data,array $urls=[]) {
        $table = new html_table();
        $table->head = $head;
        foreach ($data as $i=>$line) {
            $cells = array_map(fn($v)=>s((string)$v),$line);
            if (isset($urls[$i])) {
                $cells[0] = html_writer::link($urls[$i],$cells[0]);
            }
            $table->data[] = $cells;
        }
        echo html_writer::div(html_writer::table($table),'table-responsive');
    };
    echo '<p>'.count($summary).' نفر به تفکیک نقش · '.count($rows).' ردیف حضور · '.count($issues).' مورد نیازمند بررسی</p>';
    if ($issues) {
        echo '<details'.(!$rows?' open':'').'><summary>نیازمند بررسی · برای مشاهده یا ثبت ساعت روی نام درس بزنید</summary>';
        $render($issuehead,array_map(fn($i)=>array_slice($i,0,4),$issues),array_column($issues,4));
        echo '</details>';
    }
    if ($summary) {
        echo '<h3>جمع درس‌ها به تفکیک نقش</h3>';
        $render($coursehead,$coursebody);
        echo '<h3>جمع افراد در نتایج فیلترشده</h3><p>درصد کل از مجموع حضور مفید تقسیم بر مجموع زمان مبنا محاسبه می‌شود. گزارش زنده تا همین لحظه است.</p>';
        $render($summaryhead,$summary);
        echo '<h3>ریز جلسات</h3>';
        $render($head,$rows,$links);
    } else if (!$issues) {
        echo '<p>نتیجه‌ای برای این فیلترها پیدا نشد.</p>';
    }
}
echo '</section>';
echo $OUTPUT->footer();
