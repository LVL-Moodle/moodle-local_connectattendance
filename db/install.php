<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_connectattendance_install() {
    update_capabilities('local_connectattendance');
    local_connectattendance_staff_defaults();
}

function local_connectattendance_staff_defaults() {
    global $DB;
    $system = context_system::instance();
    foreach ($DB->get_records('role') as $role) {
        $staff = in_array($role->archetype,['teacher','editingteacher','manager'],true);
        if (!$staff && $role->archetype === '') {
            $names = ['معلم','دبیر','آموزگار','معاون','معاون اجرایی','معاون آموزشی','اجرایی','کارشناس اجرایی','مسئول اجرایی',
                'deputy','executive','viceprincipal'];
            $staff = in_array(trim($role->name),$names,true) || in_array($role->shortname,$names,true);
        }
        if ($staff) {
            foreach (['view','individual','export'] as $name) {
                assign_capability('local/connectattendance:'.$name,CAP_ALLOW,$role->id,$system,false);
            }
        }
    }
}
