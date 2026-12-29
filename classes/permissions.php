<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class permissions {
    public static function matches(string $department, string $lines): bool {
        $department = trim($department);
        return $department!=='' && in_array($department,array_map('trim',preg_split('/\R/u',$lines)),true);
    }

    private static function department(string $name): bool {
        global $DB,$USER;
        static $users = [];
        $list = (string)get_config('local_connectattendance','departments'.$name);
        if (trim($list)==='' || !empty($USER->access['rsw'])) {
            return false;
        }
        $user = $users[$USER->id] ??= $DB->get_record('user',['id'=>$USER->id],'id,department,auth',MUST_EXIST);
        if (!self::matches($user->department??'',$list)) {
            return false;
        }
        // A self-editable profile field is not an authority for student data.
        return !has_capability('moodle/user:editownprofile',\context_system::instance()) ||
            (get_auth_plugin($user->auth)->config->field_lock_department ?? '')==='locked';
    }

    public static function allows(string $name, \context $ctx): bool {
        global $DB;
        if (!isloggedin() || isguestuser() || !in_array($name,['view','edit','panel','settings'],true)) {
            return false;
        }
        $cap = 'local/connectattendance:'.$name;
        if (has_capability($cap,$ctx)) {
            return true;
        }
        if ($name==='settings' || !self::department($name)) {
            return false;
        }
        // Do not bypass a role's explicit denial in this branch.
        $ids = array_column(get_user_roles_with_special($ctx),'roleid');
        if (!$ids) {
            return true;
        }
        [$roles,$rp] = $DB->get_in_or_equal(array_unique($ids));
        [$contexts,$cp] = $DB->get_in_or_equal(explode('/',trim($ctx->path,'/')));
        return !$DB->record_exists_select('role_capabilities',
            "capability=? AND permission<0 AND roleid $roles AND contextid $contexts",array_merge([$cap],$rp,$cp));
    }

    public static function course(\context $ctx): bool {
        return self::allows('view',$ctx) || self::allows('edit',$ctx);
    }
}
