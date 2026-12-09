<?php
namespace local_xirhexpress\privacy;
defined('MOODLE_INTERNAL') || die();
use core_privacy\local\metadata\collection;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;
final class provider implements \core_privacy\local\metadata\provider, \core_privacy\local\request\plugin\provider,
        \core_privacy\local\request\core_userlist_provider {
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_xe_session', array_fill_keys(['cmid', 'createdby', 'title', 'timecreated', 'timeend'],
            'privacy:metadata:field'), 'privacy:metadata:session');
        $collection->add_database_table('local_xe_participant', array_fill_keys(['sessionid', 'firstname', 'lastname', 'groupname',
            'qubaid', 'timecreated', 'timefinish', 'lastseen', 'points', 'penalty', 'pending'], 'privacy:metadata:field'), 'privacy:metadata:participant');
        $collection->add_database_table('local_xe_event', array_fill_keys(['participantid', 'reason', 'deduction', 'timecreated',
            'timereturned', 'actorid', 'comment'], 'privacy:metadata:field'), 'privacy:metadata:event');
        $collection->add_subsystem_link('core_question', [], 'privacy:metadata:question');
        return $collection;
    }
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        $list->add_from_sql('SELECT ctx.id FROM {context} ctx JOIN {local_xe_session} s ON s.cmid=ctx.instanceid
            WHERE ctx.contextlevel=:level AND (s.createdby=:uid OR EXISTS
                (SELECT 1 FROM {local_xe_participant} p JOIN {local_xe_event} e ON e.participantid=p.id
                 WHERE p.sessionid=s.id AND e.actorid=:actor))', ['level' => CONTEXT_MODULE, 'uid' => $userid, 'actor' => $userid]);
        return $list;
    }
    public static function get_users_in_context(userlist $list): void {
        if ($list->get_context()->contextlevel !== CONTEXT_MODULE) { return; }
        $list->add_from_sql('createdby', 'SELECT createdby FROM {local_xe_session} WHERE cmid=? AND createdby>0', [$list->get_context()->instanceid]);
        $list->add_from_sql('actorid', 'SELECT e.actorid FROM {local_xe_event} e JOIN {local_xe_participant} p ON p.id=e.participantid
            JOIN {local_xe_session} s ON s.id=p.sessionid WHERE s.cmid=? AND e.actorid>0', [$list->get_context()->instanceid]);
    }
    public static function export_user_data(approved_contextlist $list): void {
        global $DB;
        $uid = $list->get_user()->id;
        foreach ($list->get_contexts() as $context) {
            if ($context->contextlevel !== CONTEXT_MODULE) { continue; }
            // Guest identity data has no Moodle user ID. Instructors handle its access/deletion by copy reference.
            $sessions = $DB->get_records('local_xe_session', ['cmid' => $context->instanceid, 'createdby' => $uid], '', 'id,title,timecreated,timeend');
            $waivers = $DB->get_records_sql('SELECT e.id,e.comment,e.timecreated FROM {local_xe_event} e
                JOIN {local_xe_participant} p ON p.id=e.participantid JOIN {local_xe_session} s ON s.id=p.sessionid
                WHERE s.cmid=? AND e.actorid=?', [$context->instanceid, $uid]);
            writer::with_context($context)->export_data([get_string('privacy:path', 'local_xirhexpress')],
                (object)['sessionscreated' => array_values($sessions), 'waivers' => array_values($waivers)]);
        }
    }
    public static function delete_data_for_all_users_in_context(\context $context): void {
        global $DB;
        if ($context->contextlevel !== CONTEXT_MODULE) { return; }
        foreach ($DB->get_records('local_xe_session', ['cmid' => $context->instanceid], '', 'id') as $session) {
            \local_xirhexpress\local\service::erase_session_data((int)$session->id);
        }
    }
    private static function anonymise(\context $context, array $ids): void {
        global $DB;
        if ($context->contextlevel !== CONTEXT_MODULE || !$ids) { return; }
        [$in, $params] = $DB->get_in_or_equal($ids);
        $DB->set_field_select('local_xe_session', 'createdby', 0, 'cmid=? AND createdby ' . $in,
            array_merge([$context->instanceid], $params));
        $events = $DB->get_records_sql('SELECT e.id FROM {local_xe_event} e JOIN {local_xe_participant} p ON p.id=e.participantid
            JOIN {local_xe_session} s ON s.id=p.sessionid WHERE s.cmid=? AND e.actorid ' . $in,
            array_merge([$context->instanceid], $params));
        foreach ($events as $event) { $DB->update_record('local_xe_event', (object)['id' => $event->id, 'actorid' => 0, 'comment' => '']); }
    }
    public static function delete_data_for_user(approved_contextlist $list): void {
        foreach ($list->get_contexts() as $context) { self::anonymise($context, [$list->get_user()->id]); }
    }
    public static function delete_data_for_users(approved_userlist $list): void { self::anonymise($list->get_context(), $list->get_userids()); }
}
