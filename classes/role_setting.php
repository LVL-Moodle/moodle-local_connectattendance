<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

// The controls edit Moodle's role definitions directly, never a second permission list.
final class role_setting extends \admin_setting_configmulticheckbox {
    public function __construct(private string $cap, string $label, string $description, array $roles) {
        parent::__construct('local_connectattendance/roles'.$cap,$label,$description,null,$roles);
    }

    private function permissions(): array {
        global $DB;
        return $DB->get_records_menu('role_capabilities',['contextid'=>\context_system::instance()->id,
            'capability'=>'local/connectattendance:'.$this->cap],'roleid','roleid,permission');
    }

    public function get_setting() {
        return array_fill_keys(array_keys(array_filter($this->permissions(),fn($v)=>(int)$v===CAP_ALLOW)),1);
    }

    public function write_setting($data) {
        $ctx = \context_system::instance();
        if (!is_array($data) || !isset($data['xxxxx']) || !confirm_sesskey() ||
                !has_capability('local/connectattendance:settings',$ctx)) {
            return get_string('accessdenied','admin');
        }
        $current = $this->permissions();
        foreach ($this->choices as $id=>$name) {
            if (!empty($data[$id]) && (int)($current[$id]??0)===CAP_PROHIBIT) {
                return 'برای این نقش ممنوعیت قطعی وجود دارد. ابتدا آن را در ویرایش نقش‌های مودل بررسی کنید.';
            }
        }
        foreach ($this->choices as $id=>$name) {
            $allow = !empty($data[$id]);
            if ($allow!==((int)($current[$id]??0)===CAP_ALLOW)) {
                role_change_permission($id,$ctx,'local/connectattendance:'.$this->cap,$allow ? CAP_ALLOW : CAP_INHERIT);
            }
        }
        return '';
    }
}
