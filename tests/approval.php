<?php
namespace core\lock;
if (PHP_SAPI !== 'cli') {
    exit;
}
define('MOODLE_INTERNAL',true);
require __DIR__.'/../classes/schedule.php';
use local_connectattendance\schedule;
class lock_config {
    public static function get_lock_factory($name) { return new self(); }
    public function get_lock($key,$timeout) { return $this; }
    public function release() {}
}
$DB = new class {
    public $row;
    public $disabled = false;
    public function get_record($table,$conditions) { return clone $this->row; }
    public function update_record($table,$record) { $this->row = clone $record; }
    public function get_field($table,$field,$conditions) { return $this->disabled ? '0' : '1'; }
    public function record_exists($table,$conditions) { return !$this->row->registeredby; }
};
$original = (object)['id'=>1,'sessionkey'=>'abc','cmid'=>9,'registeredby'=>'0','timestart'=>100,'timeend'=>200,'breaktimes'=>'[]'];
$DB->row = clone $original;
$confirmed = clone $original;
$confirmed->registeredby = 23;
$token = schedule::snapshot($original);
$DB->row->breaktimes = '[[130,150]]';
try {
    schedule::store($confirmed,true,false,$token);
    throw new \Exception('Stale approval accepted');
} catch (\InvalidArgumentException $e) {}
$DB->row = clone $original;
schedule::store($confirmed,true,false,$token);
if (!$DB->row->systemapproved || schedule::pending($DB->row) || schedule::remove_automatic($original) ||
        schedule::store($original,true,true)->registeredby!==23 || schedule::pending((object)['registeredby'=>null])) {
    throw new \Exception('Approval protection failed');
}
foreach ([null,'0','1'] as $option) {
    $cfg = (object)['includepending'=>$option];
    if (schedule::excluded($original,$cfg)!==empty($option) || schedule::excluded($confirmed,$cfg) ||
            !schedule::pending($original) || schedule::excluded((object)['registeredby'=>null],$cfg)) {
        throw new \Exception('Reporting policy changed approval state');
    }
}
$DB->row = clone $original;
$manual = clone $confirmed;
schedule::store($manual,true,false,$token,true);
if ($DB->row->systemapproved || $DB->row->registeredby!==23 || schedule::remove_automatic($original)) {
    throw new \Exception('Manual entry must remain a protected staff record');
}
$DB->disabled = true;
if (schedule::store($original,true,true)!==null) {
    throw new \Exception('Disabled schedule was recreated');
}
echo "Approval OK\n";
