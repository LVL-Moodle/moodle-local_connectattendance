<?php
use local_connectattendance\permissions;
use local_connectattendance\source;

require_once(__DIR__.'/../../config.php');
require_login();
require_once($CFG->dirroot.'/mod/adobeconnect/locallib.php');
require_once($CFG->dirroot.'/mod/adobeconnect/connect_class.php');
require_once($CFG->dirroot.'/mod/adobeconnect/connect_class_dom.php');
require_once(__DIR__.'/output.php');
require_once(__DIR__.'/roster.php');

$heading = 'کلاس‌های در حال برگزاری';
$PAGE->set_url('/local/connectattendance/live.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_title($heading);
$PAGE->set_heading($heading);
$sql = "SELECT c.* FROM {course} c WHERE EXISTS (
    SELECT 1 FROM {course_modules} cm JOIN {modules} m ON m.id=cm.module
    WHERE cm.course=c.id AND m.name=? AND m.visible=1 AND cm.deletioninprogress=0)
    ORDER BY c.sortorder";
$rooms = [];
$permitted = false;
foreach ($DB->get_records_sql($sql,['adobeconnect']) as $course) {
    if (!can_access_course($course,null,'',true) ||
            (!$course->visible && !has_capability('moodle/course:viewhiddencourses',context_course::instance($course->id)))) {
        continue;
    }
    $cat = core_course_category::get($course->category,IGNORE_MISSING);
    if (!$cat) {
        continue;
    }
    foreach (get_fast_modinfo($course)->get_instances_of('adobeconnect') as $cm) {
        $ctx = context_module::instance($cm->id);
        if (!$cm->uservisible || $cm->deletioninprogress || !permissions::course($ctx)) {
            continue;
        }
        $permitted = true;
        $allowed = groups_get_activity_allowed_groups($cm);
        foreach ($DB->get_records('adobeconnect_meeting_groups',['instanceid'=>$cm->instance]) as $room) {
            $gid = (int)$room->groupid;
            if (lca_room_allowed($cm,$ctx,$gid,$allowed)) {
                $rooms[(int)$room->meetingscoid][] = [$cm->id,$cat->name,$course->fullname,$cm->name,$gid];
            }
        }
    }
}
if (!$permitted && !is_siteadmin()) {
    throw new moodle_exception('nopermissions','error','',$heading);
}
\core\session\manager::write_close();
$api = new source(true,time());
$rows = [];
$failed = 0;
try {
    foreach ($rooms as $sco=>$targets) {
        try {
            $sessions = $api->live($sco);
        } catch (Throwable $e) {
            $failed++;
            continue;
        }
        foreach ($sessions as $key=>$session) {
            foreach ($targets as [$id,$category,$course,$name,$gid]) {
                $rows[] = [$session['a'],$category,$course,$name,$gid,$session['n'],$id,$key,$sco];
            }
        }
    }
} finally {
    $api->close();
}
usort($rows,fn($a,$b)=>$b[0]<=>$a[0]);
$fmt = new IntlDateFormatter('fa_IR@calendar=persian',0,0,'Asia/Tehran',IntlDateFormatter::TRADITIONAL,'EEEE d MMMM yyyy · HH:mm:ss');
$PAGE->requires->js(new moodle_url('/local/connectattendance/hosts.js',['v'=>2026123004]));
echo $OUTPUT->header();
echo '<section dir="rtl" class="lca"><h2>'.$heading.'</h2>';
echo html_writer::link($PAGE->url,'به‌روزرسانی فهرست',['class'=>'btn btn-outline-primary mb-3']);
if ($failed) {
    echo html_writer::div('وضعیت '.$failed.' اتاق از ادوبی دریافت نشد. دوباره فهرست را به‌روزرسانی کنید.','alert alert-warning');
}
if (!$rows) {
    echo '<p>در اتاق‌های بررسی‌شده کلاس در حال برگزاری پیدا نشد.</p>';
} else {
    $table = new html_table();
    $table->head = ['طبقه','درس','کلاس','گروه','شروع به وقت تهران','شرکت‌کننده','وضعیت','گزارش'];
    foreach ($rows as [$start,$category,$course,$name,$gid,$count,$id,$key,$sco]) {
        $url = new moodle_url('/local/connectattendance/index.php',['id'=>$id,'session'=>$key,'fromlive'=>1]);
        $table->data[] = [s($category),s($course),s($name),$gid?s(groups_get_group_name($gid)):'—',
            $fmt->format($start),(int)$count,html_writer::span('در حال برگزاری','lca-live'),
            html_writer::link($url,'مشاهده آنلاین',['class'=>'btn btn-outline-primary lca-session-action lca-view','data-lca-hosts'=>$sco])];
    }
    echo html_writer::div(html_writer::table($table),'table-responsive');
}
echo '</section>',$OUTPUT->footer();
