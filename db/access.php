<?php
defined('MOODLE_INTERNAL') || die();
$capabilities['local/connectattendance:panel'] = [
    'captype'=>'read','contextlevel'=>CONTEXT_COURSECAT,'riskbitmask'=>RISK_PERSONAL,'archetypes'=>[],
];
foreach (['view', 'individual', 'edit', 'export', 'refresh'] as $name) {
    $capabilities['local/connectattendance:'.$name] = [
        'captype' => in_array($name, ['edit', 'refresh']) ? 'write' : 'read',
        'contextlevel' => CONTEXT_MODULE,
        'riskbitmask' => RISK_PERSONAL,
        'archetypes' => in_array($name,['view','individual','export'],true)
            ? ['teacher'=>CAP_ALLOW,'editingteacher'=>CAP_ALLOW,'manager'=>CAP_ALLOW] : [],
    ];
}
