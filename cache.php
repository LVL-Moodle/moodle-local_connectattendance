<?php
use local_connectattendance\archive;
require_once(__DIR__.'/../../config.php');
require_once($CFG->libdir.'/adminlib.php');
admin_externalpage_setup('local_connectattendance_cache');
require_capability('local/connectattendance:settings',context_system::instance());
$back = new moodle_url('/admin/settings.php',['section'=>archive::PLUGIN]);
$keep = null;
if (data_submitted()) {
    require_sesskey();
    $raw = strtr(trim(required_param('keep',PARAM_RAW)),array_combine(
        preg_split('//u','۰۱۲۳۴۵۶۷۸۹٠١٢٣٤٥٦٧٨٩',-1,PREG_SPLIT_NO_EMPTY),str_split('01234567890123456789')));
    if (!preg_match('/^[0-9]{1,4}$/D',$raw)) {
        redirect($PAGE->url,'تعداد روز باید عدد صحیح بین ۰ و ۹۹۹۹ باشد.',null,\core\output\notification::NOTIFY_ERROR);
    }
    $keep = (int)$raw;
    $before = time()-$keep*DAYSECS;
    if (optional_param('confirm',0,PARAM_BOOL)) {
        $stamp = required_param('stamp',PARAM_INT);
        $pending = $SESSION->lca_cache_pending ?? null;
        if ($pending === [$keep,$stamp] && $stamp <= $before && $stamp >= $before-600) {
            unset($SESSION->lca_cache_pending);
            archive::purge($stamp,true);
            redirect($back,'کش قدیمی پاک شد.',null,\core\output\notification::NOTIFY_SUCCESS);
        }
        redirect($PAGE->url);
    }
    $SESSION->lca_cache_pending = [$keep,$before];
}
echo $OUTPUT->header(), $OUTPUT->heading('پاک‌سازی کش حضور');
echo '<p>حجم داده‌های ذخیره‌شده ‌ <bdi dir="ltr">'.s(archive::size()).'</bdi></p>';
echo '<form method="post"><input type="hidden" name="sesskey" value="'.sesskey().'">';
if ($keep === null) {
    echo '<label for="keep">سوابق چند روز اخیر نگه داشته شود؟</label>
        <input class="form-control mb-3" id="keep" name="keep" inputmode="numeric" required maxlength="4">
        <p>مثلاً ۳۰، فقط سوابق قدیمی‌تر از ۳۰ روز را پاک می‌کند. صفر همهٔ سوابق کش را پاک می‌کند.</p>
        <button class="btn btn-primary">بررسی قبل از حذف</button>';
} else {
    $count = $DB->count_records_select(archive::TABLE,'timeend < ?',[$before]);
    echo '<p>تعداد جلسات برای حذف از کش ‌ <strong>'.$count.'</strong> · روزهای اخیر برای نگهداری ‌ '.$keep.'</p>
        <p>سوابق حذف‌شده دوباره در کش ذخیره نمی‌شوند. اگر ادوبی هم این داده‌ها را نداشته باشد، بازیابی ممکن نیست.
        ساعت‌های رسمی و اطلاعات سرور ادوبی تغییر نمی‌کنند.</p>
        <input type="hidden" name="keep" value="'.$keep.'"><input type="hidden" name="stamp" value="'.$before.'">
        <button class="btn btn-danger" name="confirm" value="1">تأیید و پاک‌سازی کش</button>';
}
echo ' ',html_writer::link($back,'انصراف',['class'=>'btn btn-secondary']),'</form>',$OUTPUT->footer();
