<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class autohours_setting extends \admin_setting_configcheckbox {
    public function output_html($data, $query='') {
        global $PAGE;
        $PAGE->requires->js(new \moodle_url('/local/connectattendance/hoursettings.js',['v'=>2026122329]));
        return parent::output_html($data,$query);
    }

    public function write_setting($data) {
        global $DB;
        $gate = \core\lock\lock_config::get_lock_factory('local_connectattendance')->get_lock('hours-policy',15);
        if (!$gate) {
            return 'ساعت‌ها در حال تغییرند. دوباره تلاش کنید.';
        }
        try {
            if (!in_array((string)$data,['0','1'],true)) {
                return get_string('errorsetting','admin');
            }
            $disable = (string)$data==='0' && schedule::enabled();
            if ($disable && (empty($_POST['lca_confirm_disable']) || $_POST['lca_confirm_disable']!=='1' || !confirm_sesskey())) {
                return 'برای خاموش کردن، حذف ساعت‌های سیستمی تأییدنشده را تأیید کنید.';
            }
            if (!$disable) {
                return parent::write_setting($data);
            }
            $transaction = $DB->start_delegated_transaction();
            $error = parent::write_setting($data);
            if ($error==='') {
                $DB->delete_records('local_connectattendance',['registeredby'=>0,'systemapproved'=>0]);
            }
            $transaction->allow_commit();
            return $error;
        } finally {
            $gate->release();
        }
    }
}
