<?php
use local_connectattendance\permissions;
use local_connectattendance\source;

require_once(__DIR__.'/../../config.php');
require_login();
require_once(__DIR__.'/roster.php');

$heading = 'کلاس‌های در حال برگزاری';
$PAGE->set_url('/local/connectattendance/live.php');
$PAGE->set_context(context_system::instance());
$PAGE->set_title($heading);
$PAGE->set_heading($heading);
$selected = array_values(array_unique(optional_param_array('branches',[],PARAM_INT)));
$all = optional_param('all',false,PARAM_BOOL);
$run = $all || count($selected);
\core\session\manager::write_close();
$categories = $DB->get_records('course_categories',[],'sortorder,id','id,name,path,visible');
$links = $DB->get_records_sql("SELECT g.id,cm.course,cm.id AS cmid,g.groupid,g.meetingscoid
    FROM {adobeconnect_meeting_groups} g
    JOIN {course_modules} cm ON cm.instance=g.instanceid
    JOIN {modules} m ON m.id=cm.module
    WHERE m.name=? AND m.visible=1 AND cm.deletioninprogress=0 AND g.meetingscoid>0",['adobeconnect']);
$bycourse = [];
foreach ($links as $room) {
    $bycourse[$room->course][$room->cmid][] = $room;
}
unset($links);
$rooms = $paths = $children = $accessible = [];
if ($bycourse) {
    [$in,$params] = $DB->get_in_or_equal(array_keys($bycourse));
    $courses = $DB->get_records_select('course',"id $in",$params,'sortorder');
    foreach ($courses as $course) {
        $cid = (int)$course->category;
        if (!isset($categories[$cid])) {
            continue;
        }
        $path = array_map('intval',explode('/',trim($categories[$cid]->path,'/')));
        $wanted = $all || array_intersect($selected,$path);
        // For the picker one accessible room proves that its branch is eligible.
        if (isset($paths[$cid]) && !$wanted) {
            continue;
        }
        if (!can_access_course($course,null,'',true) ||
                (!$course->visible && !has_capability('moodle/course:viewhiddencourses',context_course::instance($course->id))) ||
                !core_course_category::get($cid,IGNORE_MISSING)) {
            continue;
        }
        $info = get_fast_modinfo($course);
        foreach ($bycourse[$course->id] as $cmid=>$entries) {
            if (!isset($info->cms[$cmid])) {
                continue;
            }
            $cm = $info->get_cm($cmid);
            if (!$cm->uservisible || !permissions::course(context_module::instance($cmid))) {
                continue;
            }
            $ctx = context_module::instance($cmid);
            $allowed = groups_get_activity_allowed_groups($cm);
            foreach ($entries as $room) {
                $gid = (int)$room->groupid;
                if (!lca_room_allowed($cm,$ctx,$gid,$allowed)) {
                    continue;
                }
                if (!isset($paths[$cid])) {
                    $paths[$cid] = [];
                    foreach ($path as $ancestor) {
                        if (isset($categories[$ancestor]) && core_course_category::get($ancestor,IGNORE_MISSING)) {
                            $accessible[$ancestor] = true;
                            $paths[$cid][] = $ancestor;
                        }
                    }
                }
                if (!$wanted) {
                    break 2;
                }
                if ($all || array_intersect($selected,$paths[$cid])) {
                    $rooms[(int)$room->meetingscoid][] = [$cmid,$cid,$course->fullname,$cm->name,$gid];
                }
            }
        }
    }
}
if ((!$accessible && !is_siteadmin()) || array_diff($selected,array_keys($accessible))) {
    throw new moodle_exception('nopermissions','error','',$heading);
}
foreach ($categories as $cid=>$category) {
    if (!isset($accessible[$cid])) {
        continue;
    }
    $ancestors = array_filter(array_map('intval',explode('/',trim($category->path,'/'))),fn($id)=>isset($accessible[$id]));
    array_pop($ancestors);
    $children[end($ancestors) ?: 0][] = $cid;
}
$PAGE->requires->js(new moodle_url('/local/connectattendance/branches.js',['v'=>2026123007]));
$PAGE->requires->js(new moodle_url('/local/connectattendance/hosts.js',['v'=>2026123008]));
echo $OUTPUT->header();
echo '<section dir="rtl" class="lca"><h2>'.$heading.'</h2>';
if (!$accessible) {
    echo '<p>کلاس قابل دسترسی پیدا نشد.</p></section>',$OUTPUT->footer();
    return;
}
if ($run) {
    $scope = $all ? 'همهٔ طبقه‌های مجاز' : implode('، ',array_map(fn($id)=>$categories[$id]->name,$selected));
    echo '<details class="mb-3"><summary>تغییر انتخاب · '.s($scope).'</summary>';
}
echo '<form method="get" class="border rounded p-3 mb-4"><fieldset id="lca-branches"><legend class="h5">انتخاب طبقه‌ها</legend>
    <p>یک یا چند طبقه را انتخاب کنید. زیرطبقه‌های هر انتخاب هم بررسی می‌شوند.</p>';
$tree = function(int $parent) use (&$tree,$categories,$children,$selected,$all) {
    foreach ($children[$parent] ?? [] as $cid) {
        $label = '<label class="m-1"><input type="checkbox" name="branches[]" value="'.$cid.'"'.
            ($all || in_array($cid,$selected,true)?' checked':'').'> '.s($categories[$cid]->name).'</label>';
        if (isset($children[$cid])) {
            echo '<details><summary>'.$label.'</summary><div class="px-4">';
            $tree($cid);
            echo '</div></details>';
        } else {
            echo '<div>'.$label.'</div>';
        }
    }
};
$tree(0);
echo '</fieldset><div class="mt-3"><button class="btn btn-primary m-1">نمایش طبقه‌های انتخابی</button>
    <button class="btn btn-outline-primary m-1" name="all" value="1">نمایش همهٔ طبقه‌های مجاز</button></div></form>';
if ($run) {
    echo '</details>';
    $reload = new moodle_url('/local/connectattendance/live.php',$all ? ['all'=>1] : []);
    if (!$all) {
        foreach ($selected as $index=>$id) {
            $reload->param('branches['.$index.']',$id);
        }
    }
    echo html_writer::link($reload,'به‌روزرسانی فهرست',['class'=>'btn btn-outline-primary mb-2']);
}
if (!$run) {
    echo '</section>',$OUTPUT->footer();
    return;
}
echo '<p>فهرست اتاق‌های فعال حداکثر ۳۰ ثانیه نگه داشته می‌شود.</p>';
require_once($CFG->dirroot.'/mod/adobeconnect/locallib.php');
require_once($CFG->dirroot.'/mod/adobeconnect/connect_class.php');
require_once($CFG->dirroot.'/mod/adobeconnect/connect_class_dom.php');
$cache = cache::make('local_connectattendance','liverooms');
$api = new source(true,time());
$rows = [];
try {
    $snapshot = $cache->get('active');
    if (isset($snapshot['time']) && $snapshot['time'] > time()-30) {
        $active = $snapshot['active'];
    } else {
        $active = $api->active_rooms();
        $cache->set('active',['time'=>time(),'active'=>$active]);
    }
} catch (Throwable $e) {
    $active = null;
} finally {
    $api->close();
}
if ($active === null) {
    echo html_writer::div('دریافت فهرست کلاس‌های فعال از ادوبی ممکن نشد. اتصال و دسترسی حساب سرویس به report-active-meetings را بررسی کنید.','alert alert-warning');
    echo '</section>',$OUTPUT->footer();
    return;
}
foreach (array_intersect_key($active,$rooms) as $sco=>$session) {
    if ($session['n'] === 0) {
        continue;
    }
    foreach ($rooms[$sco] as [$id,$category,$course,$name,$gid]) {
        $rows[$category][] = [$session['a'],$course,$name,$gid,$session['n'],$id,$sco];
    }
}
$fmt = new IntlDateFormatter('fa_IR@calendar=persian',0,0,'Asia/Tehran',IntlDateFormatter::TRADITIONAL,'EEEE d MMMM yyyy · HH:mm:ss');
if (!$rows) {
    echo '<p>در اتاق‌های بررسی‌شده کلاس در حال برگزاری پیدا نشد.</p>';
} else {
    foreach ($categories as $cid=>$cat) {
        if (empty($rows[$cid])) {
            continue;
        }
        $trail = array_map(fn($id)=>$categories[$id]->name,$paths[$cid]);
        echo '<div data-live-group><h3 class="mt-4 mb-2">'.s(implode(' / ',$trail)).'</h3>';
        usort($rows[$cid],fn($a,$b)=>$b[0]<=>$a[0]);
        $table = new html_table();
        $table->head = ['درس','کلاس','گروه','شروع به وقت تهران','شرکت‌کننده','وضعیت','گزارش'];
        foreach ($rows[$cid] as [$start,$course,$name,$gid,$count,$id,$sco]) {
            $url = new moodle_url('/local/connectattendance/index.php',['id'=>$id,'session'=>'current','room'=>$sco,'fromlive'=>1]);
            $table->data[] = [s($course),s($name),$gid?s(groups_get_group_name($gid)):'—',
                $start ? $fmt->format($start) : '—',$count ?? '—',html_writer::span('در حال برگزاری','lca-live'),
                html_writer::link($url,'مشاهده آنلاین',['class'=>'btn btn-outline-primary lca-session-action lca-view','data-lca-hosts'=>$sco])];
        }
        echo html_writer::div(html_writer::table($table),'table-responsive'),'</div>';
    }
    echo '<p hidden data-live-empty role="status">در اتاق‌های بررسی‌شده کلاس در حال برگزاری پیدا نشد.</p>';
}
echo '</section>',$OUTPUT->footer();
