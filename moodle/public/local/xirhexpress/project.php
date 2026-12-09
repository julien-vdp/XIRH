<?php
require_once(__DIR__ . '/../../config.php');
use local_xirhexpress\local\service;
use local_xirhexpress\local\page;
$id = required_param('id', PARAM_INT); $session = service::session($id);
[$course, $cm] = get_course_and_cm_from_cmid($session->cmid, 'quiz'); require_login($course, false, $cm);
service::require_staff((int)$session->cmid);
page::setup('project.php', ['id' => $id], $session->title, (int)$session->cmid);
$PAGE->set_pagelayout('embedded');
page::header($session->title, get_string('projectintro', 'local_xirhexpress'));
echo html_writer::start_div('xe-projection');
echo html_writer::empty_tag('img', ['src' => (new moodle_url('/local/xirhexpress/qr.php', ['id' => $id]))->out(false),
    'alt' => get_string('qralt', 'local_xirhexpress'), 'class' => 'xe-qr', 'width' => 480, 'height' => 480]);
echo html_writer::tag('p', get_string('projectsteps', 'local_xirhexpress'), ['class' => 'xe-project-steps']);
echo html_writer::tag('p', get_string($session->state === 'open' && $session->timeend > time() ? 'open' : 'closed', 'local_xirhexpress'), ['class' => 'xe-pill']);
echo html_writer::tag('p', get_string('endat', 'local_xirhexpress', userdate($session->timeend)));
echo html_writer::end_div(); page::footer();
