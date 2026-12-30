<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_connectattendance_upgrade($oldversion) {
    global $DB;
    if ($oldversion < 2026122303) {
        $manager = $DB->get_manager();
        $table = new xmldb_table('local_connectattendance');
        $field = new xmldb_field('breaktimes', XMLDB_TYPE_TEXT, null, null, null, null, null, 'timeend');
        if (!$manager->field_exists($table,$field)) {
            $manager->add_field($table,$field);
        }
        upgrade_plugin_savepoint(true,2026122303,'local','connectattendance');
    }
    if ($oldversion < 2026122306) {
        $manager = $DB->get_manager();
        $table = new xmldb_table('local_connectattendance');
        $field = new xmldb_field('roomscoid', XMLDB_TYPE_INTEGER, '18', null, null, null, null, 'breaktimes');
        if (!$manager->field_exists($table,$field)) {
            $manager->add_field($table,$field);
        }
        upgrade_plugin_savepoint(true,2026122306,'local','connectattendance');
    }
    if ($oldversion < 2026122312) {
        require_once(__DIR__.'/install.php');
        local_connectattendance_staff_defaults();
        upgrade_plugin_savepoint(true,2026122312,'local','connectattendance');
    }
    if ($oldversion < 2026122320) {
        $manager = $DB->get_manager();
        $table = new xmldb_table('local_connectattendance');
        $field = new xmldb_field('registeredby', XMLDB_TYPE_INTEGER, '10', null, null, null, null, 'roomscoid');
        if (!$manager->field_exists($table,$field)) {
            $manager->add_field($table,$field);
        }
        upgrade_plugin_savepoint(true,2026122320,'local','connectattendance');
    }
    if ($oldversion < 2026122323) {
        $manager = $DB->get_manager();
        $table = new xmldb_table('local_connectattendance');
        $field = new xmldb_field('systemapproved', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'registeredby');
        if (!$manager->field_exists($table,$field)) {
            $manager->add_field($table,$field);
        }
        upgrade_plugin_savepoint(true,2026122323,'local','connectattendance');
    }
    if ($oldversion < 2026122324) {
        $plugin = 'local_connectattendance';
        foreach (['autohours'=>1,'hourmargin'=>15,'includepending'=>0] as $name=>$default) {
            if (get_config($plugin,$name) === false) {
                set_config($name,$default,$plugin);
            }
        }
        upgrade_plugin_savepoint(true,2026122324,'local','connectattendance');
    }
    if ($oldversion < 2026123002) {
        $manager = $DB->get_manager();
        $file = new xmldb_file(__DIR__.'/install.xml');
        $file->loadXMLStructure();
        $table = $file->getStructure()->getTable('local_lca_cache');
        if (!$manager->table_exists($table)) {
            $manager->create_table($table);
        }
        if ((string)get_config('local_connectattendance','days') === '30') {
            set_config('days',60,'local_connectattendance');
        }
        upgrade_plugin_savepoint(true,2026123002,'local','connectattendance');
    }
    return true;
}
