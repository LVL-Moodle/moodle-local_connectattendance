<?php
use local_connectattendance\schedule;
use local_connectattendance\task\review_hours;
require_once(__DIR__.'/../../config.php');
require_once($CFG->libdir.'/adminlib.php');
admin_externalpage_setup('local_connectattendance_review');
if (!is_siteadmin()) {
    throw new moodle_exception('nopermissions','error','','بازبینی ساعت‌ها');
}
$url = new moodle_url('/local/connectattendance/review.php');
$p = 'local_connectattendance';
$margin = schedule::margin();
$task = new review_hours();
$task->set_component($p);
$task->set_custom_data(['margin'=>$margin,'removeunmatched'=>true]);
$busy = $DB->record_exists('task_adhoc',['classname'=>'\\'.review_hours::class]);
if (data_submitted()) {
    require_sesskey();
    if (schedule::enabled() && !$busy && required_param('margin',PARAM_INT)===$margin) {
        $transaction = $DB->start_delegated_transaction();
        if (\core\task\manager::queue_adhoc_task($task,true)) {
            set_config('reviewresult',json_encode(['state'=>'queued','margin'=>$margin]),$p);
        }
        $transaction->allow_commit();
    }
    redirect($url);
}
echo $OUTPUT->header();
echo '<section dir="rtl"><h2>بازبینی تمام ساعت‌های رسمی</h2>';
echo '<p>حد ذخیره‌شده برای شروع و پایان، هر کدام ±'.$margin.' دقیقه است. همه کلاس‌ها و همه هفته‌ها بررسی می‌شوند.</p>';
echo '<p>ساعت‌های دستی و ثبت‌های قدیمی با ثبت‌کننده نامشخص محفوظ می‌مانند. سیستم برای جلسات خالی و ثبت‌های سیستمی، نزدیک‌ترین برنامه منطبق را از ساعت‌های تأییدشده همان روز هفته و همان اتاق انتخاب می‌کند.</p>';
echo '<p>اگر هیچ برنامه‌ای با حد جدید منطبق نباشد، ساعت رسمی و زنگ‌های تفریح ثبت‌شده توسط سیستم حذف می‌شوند. خود جلسه و سوابق ورود و خروج حفظ می‌شوند.</p>';
$r = json_decode(get_config($p,'reviewresult') ?: '{}',true);
if (isset($r['state'])) {
    $labels = ['queued'=>'در صف اجرای کرون','running'=>'در حال اجرا','done'=>'پایان یافت',
        'failed'=>'خطا در اجرا','stopped'=>'به دلیل تغییر تنظیمات متوقف شد'];
    echo '<h4>آخرین بازبینی · '.$labels[$r['state']].' · ±'.(int)$r['margin'].' دقیقه</h4><ul>';
    foreach (['added'=>'ثبت جدید','changed'=>'اصلاح ثبت سیستمی','removed'=>'ساعت سیستمی حذف‌شده به دلیل نبود تطابق',
            'unmatched'=>'بدون ساعت و بدون تطابق','protected'=>'ثبت محافظت‌شده','errors'=>'اتاق‌های غیرقابل دریافت'] as $key=>$title) {
        if (isset($r[$key])) {
            echo '<li>'.$title.' · '.(int)$r[$key].'</li>';
        }
    }
    echo '</ul>';
}
if (!schedule::enabled()) {
    echo $OUTPUT->notification('تعیین ساعت رسمی توسط سیستم خاموش است.','warning');
} else if ($busy) {
    echo html_writer::link($url,'تازه‌سازی وضعیت',['class'=>'btn btn-primary']);
} else {
    echo $OUTPUT->single_button(new moodle_url($url,['margin'=>$margin]),'تأیید بازبینی و حذف ساعت‌های سیستمی نامنطبق','post');
}
echo '</section>';
echo $OUTPUT->footer();
