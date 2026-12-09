<?php
require_once(__DIR__ . '/../../config.php');
use local_xirhexpress\local\service;
use local_xirhexpress\local\page;
$id = required_param('id', PARAM_INT); $p = $DB->get_record('local_xe_participant', ['id' => $id], '*', MUST_EXIST);
$session = service::session((int)$p->sessionid);
[$course, $cm] = get_course_and_cm_from_cmid($session->cmid, 'quiz'); require_login($course, false, $cm);
service::require_staff((int)$session->cmid, true);
page::setup('delete.php', ['id' => $id], get_string('deletecopy', 'local_xirhexpress'), (int)$session->cmid);
if (data_submitted()) {
    page::csrf();
    if (!required_param('confirm', PARAM_BOOL)) { throw new moodle_exception('invalidsesskey'); }
    service::erase_participant_data($id);
    redirect(new moodle_url('/local/xirhexpress/session.php', ['id' => $session->id]));
}
page::header(get_string('deletecopy', 'local_xirhexpress'), $p->firstname . ' ' . $p->lastname);
echo html_writer::div(get_string('deletewarning', 'local_xirhexpress'), 'alert alert-danger');
echo html_writer::start_tag('form', ['method' => 'post']); echo page::postfields(['id' => $id, 'confirm' => 1]);
echo html_writer::tag('button', get_string('confirmdelete', 'local_xirhexpress'), ['type' => 'submit', 'class' => 'btn btn-danger']);
echo html_writer::link(new moodle_url('/local/xirhexpress/review.php', ['id' => $id]), get_string('cancel'), ['class' => 'btn btn-secondary ms-3']);
echo html_writer::end_tag('form'); page::footer();
