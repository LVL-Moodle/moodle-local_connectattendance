<?php
namespace local_connectattendance;
defined('MOODLE_INTERNAL') || die();

final class settings_page extends \admin_settingpage {
    public function output_html() {
        $errors = admin_get_root()->errors;
        $groups = [];
        $i = -1;
        foreach ($this->settings as $setting) {
            if ($setting instanceof \admin_setting_heading && $setting->visiblename !== '') {
                $groups[++$i] = ['title'=>$setting->visiblename, 'body'=>'', 'open'=>false];
                if ($setting->name === 'cacheoptions' && get_config('local_connectattendance','version') >= 2026123002) {
                    $groups[$i]['body'] .= '<div class="my-3">'.\html_writer::link(
                        new \moodle_url('/local/connectattendance/cache.php'),'پاک‌سازی کش',
                        ['class'=>'btn btn-outline-danger']).' ‌ حجم داده‌های ذخیره‌شده ‌ <bdi dir="ltr">'.
                        s(archive::size()).'</bdi></div>';
                }
                $setting = clone $setting;
                $setting->visiblename = '';
            }
            $error = $errors[$setting->get_full_name()] ?? null;
            if ($error) {
                $groups[$i]['open'] = true;
            }
            $groups[$i]['body'] .= $setting->output_html($error ? $error->data : $setting->get_setting());
        }
        $html = '<fieldset class="lca-settings">';
        foreach ($groups as $group) {
            $html .= '<details'.($group['open']?' open':'').'><summary>'.s($group['title']).'</summary>'.
                '<div class="px-3 pb-2">'.$group['body'].'</div></details>';
        }
        return $html.'</fieldset>';
    }
}
