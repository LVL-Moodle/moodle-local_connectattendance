<?php
defined('MOODLE_INTERNAL') || die();
$definitions = ['reports' => ['mode' => cache_store::MODE_APPLICATION, 'ttl' => 90 * DAYSECS],
    'liverooms'=>['mode'=>cache_store::MODE_APPLICATION,'ttl'=>30,'simplekeys'=>true]];
