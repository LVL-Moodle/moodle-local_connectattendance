<?php
define('AJAX_SCRIPT',true);
require_once(__DIR__.'/../../config.php');
require_once($CFG->dirroot.'/mod/adobeconnect/locallib.php');
require_once($CFG->dirroot.'/mod/adobeconnect/connect_class.php');
require_once($CFG->dirroot.'/mod/adobeconnect/connect_class_dom.php');
require_once(__DIR__.'/roster.php');

$id = required_param('id',PARAM_INT);
$key = required_param('session',PARAM_ALPHANUM);
$sco = required_param('sco',PARAM_INT);
$cm = get_coursemodule_from_id('adobeconnect',$id,0,false,MUST_EXIST);
$course = get_course($cm->course);
require_login($course,true,$cm,false,true);
require_sesskey();
$ctx = context_module::instance($id);
$cm = get_fast_modinfo($course)->get_cm($id);
if (!$cm->uservisible || !\local_connectattendance\permissions::course($ctx)) {
    throw new moodle_exception('nopermissions','error','','مشاهده آنلاین');
}
$roster = lca_roster($cm,$course,$ctx);
$teachers = [];
$allowed = false;
foreach ($roster['activityrooms'] as $entry) {
    if ((int)$entry['room']->meetingscoid !== $sco) {
        continue;
    }
    $allowed = true;
    foreach ($entry['members'] as $member) {
        $u = $roster['users'][$member];
        $login = $roster['logins'][$member];
        if ($u->kind === 'معلم' && $login !== '' && $roster['duplicates'][$login] === 1) {
            $teachers[$login] = trim($u->firstname.' '.$u->lastname);
        }
    }
}
if (!$allowed) {
    throw new moodle_exception('nopermissions','error','','مشاهده آنلاین');
}
\core\session\manager::write_close();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: private, no-store');
$api = new \local_connectattendance\source(true,time());
try {
    $live = $api->live($sco);
    if ($key === 'current' && $live) {
        uasort($live,fn($x,$y)=>$y['a']<=>$x['a']);
        $key = array_key_first($live);
    }
    $result = isset($live[$key]) ? $api->online_people($live[$key],$teachers) : ['ended'=>true];
} catch (Throwable $e) {
    $result = ['unavailable'=>true];
} finally {
    $api->close();
}
echo json_encode($result);
