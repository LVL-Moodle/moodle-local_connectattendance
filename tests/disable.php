<?php
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/approval.php';
class admin_setting_configcheckbox {
    public function write_setting($data) { $GLOBALS['enabled']=$data; return ''; }
}
function get_config($plugin,$name) { return $GLOBALS['enabled']; }
function confirm_sesskey() { return true; }
require __DIR__.'/../classes/autohours_setting.php';
$enabled = '1';
$setting = new \local_connectattendance\autohours_setting();
$DB = new class {
    public $rows = [[0,0],[23,0],[42,1],[null,0],[null,1]];
    public function start_delegated_transaction() { return $this; }
    public function allow_commit() {}
    public function delete_records($table,$where) {
        if ($table!=='local_connectattendance' || $where!==['registeredby'=>0,'systemapproved'=>0]) {
            throw new Exception('Unsafe deletion');
        }
        $this->rows = array_values(array_filter($this->rows,fn($r)=>$r!==[0,0]));
    }
};
if (!$setting->write_setting('0') || count($DB->rows)!==5 || $enabled!=='1') throw new Exception('Missing confirmation');
$_POST['lca_confirm_disable']='1';
if ($setting->write_setting('0') || $enabled!=='0' || $DB->rows!==[[23,0],[42,1],[null,0],[null,1]]) throw new Exception('Protection failed');
echo "Disable OK\n";
