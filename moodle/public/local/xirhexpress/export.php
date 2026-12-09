<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/csvlib.class.php');
use local_xirhexpress\local\service;
$id = required_param('id', PARAM_INT); $session = service::session($id);
[$course, $cm] = get_course_and_cm_from_cmid($session->cmid, 'quiz'); require_login($course, false, $cm);
service::require_staff((int)$session->cmid);
$csv = new csv_export_writer('semicolon'); $csv->set_filename('evaluation-express-' . $id);
$csv->add_data(['Prénom', 'Nom', 'Groupe', 'Statut', 'Note', 'Sur', 'Retrait de points', 'À corriger', 'Copie']);
foreach ($DB->get_records('local_xe_participant', ['sessionid' => $id], 'lastname ASC, firstname ASC') as $p) {
    $row = [$p->firstname, $p->lastname, $p->groupname, $p->state,
        $p->state === 'submitted' && !$p->pending ? max(0, $p->points - $p->penalty) : '',
        $session->grademax, $p->penalty, $p->pending, $p->id];
    $csv->add_data(array_map(fn($v) => preg_match('/^\s*[=+\-@]/u', (string)$v) ? "'" . $v : $v, $row));
}
header('Cache-Control: no-store, private'); $csv->download_file();
