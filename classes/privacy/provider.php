<?php
namespace local_connectattendance\privacy;
defined('MOODLE_INTERNAL') || die();

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

class provider implements \core_privacy\local\metadata\provider,
        \core_privacy\local\request\plugin\provider, \core_privacy\local\request\core_userlist_provider {
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_lca_cache',['payload'=>'privacy:events'],'privacy:cache');
        return $collection->add_database_table('local_connectattendance',
            ['registeredby'=>'privacy:registeredby'],'privacy:metadata');
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql('SELECT c.id FROM {context} c JOIN {local_connectattendance} h
            ON h.cmid=c.instanceid WHERE c.contextlevel=:level AND h.registeredby=:uid',
            ['level'=>CONTEXT_MODULE,'uid'=>$userid]);
        return $list;
    }

    public static function get_users_in_context(userlist $userlist): void {
        $ctx = $userlist->get_context();
        if ($ctx->contextlevel==CONTEXT_MODULE) {
            $userlist->add_from_sql('registeredby','SELECT registeredby FROM {local_connectattendance}
                WHERE cmid=:cm AND registeredby>0',['cm'=>$ctx->instanceid]);
        }
    }

    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $ctx) {
            if ($ctx->contextlevel==CONTEXT_MODULE) {
                $rows = $DB->get_records('local_connectattendance',
                    ['cmid'=>$ctx->instanceid,'registeredby'=>$contextlist->get_user()->id],'','id,timestart,timeend,breaktimes');
                if ($rows) {
                    writer::with_context($ctx)->export_data(['Official hours'],(object)['sessions'=>array_values($rows)]);
                }
            }
        }
    }

    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel==CONTEXT_MODULE) {
            $DB->set_field_select('local_connectattendance','registeredby',null,'cmid=? AND registeredby>0',[$context->instanceid]);
        }
    }

    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        foreach ($contextlist->get_contexts() as $ctx) {
            if ($ctx->contextlevel==CONTEXT_MODULE) {
                $DB->set_field('local_connectattendance','registeredby',null,
                    ['cmid'=>$ctx->instanceid,'registeredby'=>$contextlist->get_user()->id]);
            }
        }
    }

    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $ctx = $userlist->get_context();
        if ($ctx->contextlevel==CONTEXT_MODULE && $userlist->get_userids()) {
            [$in,$params] = $DB->get_in_or_equal($userlist->get_userids());
            $DB->set_field_select('local_connectattendance','registeredby',null,
                "cmid=? AND registeredby>0 AND registeredby $in",array_merge([$ctx->instanceid],$params));
        }
    }
}
