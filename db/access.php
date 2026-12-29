<?php
defined('MOODLE_INTERNAL') || die();
$capabilities['local/connectattendance:panel'] = [
    'captype'=>'read','contextlevel'=>CONTEXT_COURSECAT,'riskbitmask'=>RISK_PERSONAL,'archetypes'=>[],
];
$capabilities['local/connectattendance:settings'] = [
    'captype'=>'write','contextlevel'=>CONTEXT_SYSTEM,'riskbitmask'=>RISK_CONFIG | RISK_PERSONAL,'archetypes'=>[],
];
foreach (['view', 'edit'] as $name) {
    $capabilities['local/connectattendance:'.$name] = [
        'captype' => $name==='edit' ? 'write' : 'read',
        'contextlevel' => CONTEXT_MODULE,
        'riskbitmask' => RISK_PERSONAL,
        'archetypes' => $name==='view'
            ? ['teacher'=>CAP_ALLOW,'editingteacher'=>CAP_ALLOW,'manager'=>CAP_ALLOW] : [],
    ];
}
