<?php
defined('MOODLE_INTERNAL') || die();
$tasks = [[
    'classname' => '\local_connectattendance\task\check_updates',
    'blocking' => 0, 'minute'=>'R', 'hour'=>'4', 'day'=>'*', 'month'=>'*', 'dayofweek'=>'*',
 ],[
    'classname' => '\local_connectattendance\task\approve_hours',
    'blocking' => 0, 'minute'=>'*/30', 'hour'=>'*', 'day'=>'*', 'month'=>'*', 'dayofweek'=>'*',
],[
    'classname'=>'\local_connectattendance\task\collect_sessions',
    'blocking'=>0,'minute'=>'R','hour'=>'*','day'=>'*','month'=>'*','dayofweek'=>'*',
]];
