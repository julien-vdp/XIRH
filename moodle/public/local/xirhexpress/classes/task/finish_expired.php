<?php
namespace local_xirhexpress\task;
defined('MOODLE_INTERNAL') || die();
final class finish_expired extends \core\task\scheduled_task {
    public function get_name() { return get_string('taskfinish', 'local_xirhexpress'); }
    public function execute() {
        global $DB;
        $ids = $DB->get_records_sql('SELECT p.id FROM {local_xe_participant} p
            JOIN {local_xe_session} s ON s.id=p.sessionid WHERE p.state=? AND s.timeend<=?', ['inprogress', time()]);
        foreach ($ids as $row) { \local_xirhexpress\local\service::expire((int)$row->id); }
    }
}
