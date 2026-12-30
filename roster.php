<?php
defined('MOODLE_INTERNAL') || die();

function lca_room_allowed($cm,$ctx,int $gid,array $allowed,bool $background=false): bool {
    if (!$gid || $background) {
        return true;
    }
    $restricted = groups_get_activity_groupmode($cm) == SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups',$ctx);
    return (!$restricted && !$cm->groupingid) || isset($allowed[$gid]);
}

function lca_roster($cm,$course,$ctx,$background=false) {
    global $DB;
    $activityrooms = [];
    $fields = \core_user\fields::for_userpic()->including('username','email','department')
        ->get_sql('u',false,'','id',false)->selects;
    $users = get_enrolled_users($ctx,'',0,$fields,'u.lastname,u.firstname',0,0,true);
    $eligible = (new core_availability\info_module($cm))->filter_user_list($users);
    $teachers = [];
    foreach (['editingteacher','teacher'] as $type) {
        foreach (get_archetype_roles($type) as $role) {
            $teachers += get_role_users($role->id,$ctx,true,'u.id','u.id');
        }
    }
    $roles = array_keys(get_archetype_roles('student'));
    $students = [];
    foreach ($roles as $role) {
        $students += get_role_users($role,$ctx,true,'u.id','u.id');
    }
    $users = array_intersect_key($users,$teachers) + array_intersect_key($eligible,$students);
    $allowed = groups_get_activity_allowed_groups($cm);
    $restricted = !$background && groups_get_activity_groupmode($cm) == SEPARATEGROUPS && !has_capability('moodle/site:accessallgroups',$ctx);
    $names = $logins = $groups = [];
    foreach ($users as $u) {
        $g = groups_get_user_groups($course->id,$u->id,true);
        $groupids = $g[$cm->groupingid] ?? [];
        if ($restricted) {
            $groupids = array_intersect($groupids,array_keys($allowed));
        }
        $shared = isset($teachers[$u->id]) && !$restricted && empty($g[0]);
        if (!$shared && (($restricted || $cm->groupingid) && !$groupids || !isset($eligible[$u->id]))) {
            continue;
        }
        $u->kind = isset($teachers[$u->id]) ? 'معلم' : 'دانش‌آموز';
        $u->shared = $shared;
        $groups[$u->id] = $groupids;
        $names[$u->id] = $u->kind.' · '.$u->lastname.'، '.$u->firstname.' ('.$u->username.')';
        $logins[$u->id] = mb_strtolower(trim(set_username($u->username,$u->email)));
    }
    $duplicates = array_count_values($logins);
    $rooms = $DB->get_records('adobeconnect_meeting_groups',['instanceid'=>$cm->instance]);
    foreach ($rooms as $room) {
        $gid = (int)$room->groupid;
        if (!lca_room_allowed($cm,$ctx,$gid,$allowed,$background)) {
            continue;
        }
        $members = array_keys(array_filter($groups, fn($ids,$i)=>!$gid || in_array($gid,$ids) || $users[$i]->shared, ARRAY_FILTER_USE_BOTH));

        $activityrooms[] = compact('room','gid','members');
    }
    return compact('users','names','logins','duplicates','rooms','activityrooms');
}
