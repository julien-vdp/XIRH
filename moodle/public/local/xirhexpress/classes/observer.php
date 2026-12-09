<?php
namespace local_xirhexpress;
defined('MOODLE_INTERNAL') || die();
final class observer {
    public static function module_deleted(\core\event\course_module_deleted $event): void {
        global $DB;
        foreach ($DB->get_records('local_xe_session', ['cmid' => $event->objectid], '', 'id') as $session) {
            \local_xirhexpress\local\service::erase_session_data((int)$session->id);
        }
    }
}
