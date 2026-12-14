<?php
require_once(__DIR__ . '/../../config.php');
use local_xirhexpress\local\service;
use local_xirhexpress\local\page;
$cmid = required_param('cmid', PARAM_INT);
[$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
require_login($course, false, $cm);
$context = context_module::instance($cmid);
$manage = has_capability('local/xirhexpress:manage', $context);
if (!$manage) { service::require_staff($cmid); }
$quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
page::setup('index.php', ['cmid' => $cmid], get_string('pluginname', 'local_xirhexpress'), $cmid);
$form = $manage ? new \local_xirhexpress\form\session_form(null, ['cmid' => $cmid, 'title' => $quiz->name]) : null;
$data = $form ? $form->get_data() : false;
if ($data) {
    $session = service::create($cmid, $data->title, (int)$data->timeend, $data->groups, (int)$data->maxparticipants,
        !empty($data->drawone));
    redirect(new moodle_url('/local/xirhexpress/session.php', ['id' => $session->id]));
}
page::header(get_string('pluginname', 'local_xirhexpress'), $quiz->name);
echo html_writer::div(get_string('twomodes', 'local_xirhexpress'), 'xe-card');
echo html_writer::link(new moodle_url('/mod/quiz/view.php', ['id' => $cmid]),
    get_string('nativequiz', 'local_xirhexpress'), ['class' => 'btn btn-secondary mb-4']);
echo $OUTPUT->heading(get_string('sessions', 'local_xirhexpress'), 2);
$sessions = $DB->get_records('local_xe_session', ['cmid' => $cmid], 'timecreated DESC');
if (!$sessions) { echo html_writer::tag('p', get_string('nosessions', 'local_xirhexpress')); }
foreach ($sessions as $session) {
    echo html_writer::start_div('xe-card xe-session-row');
    echo html_writer::tag('strong', s($session->title));
    echo html_writer::tag('span', get_string($session->state === 'open' && $session->timeend > time() ? 'open' : 'closed', 'local_xirhexpress'), ['class' => 'xe-pill']);
    echo html_writer::tag('span', userdate($session->timeend));
    echo html_writer::link(new moodle_url('/local/xirhexpress/session.php', ['id' => $session->id]),
        get_string('opensession', 'local_xirhexpress'), ['class' => 'btn btn-primary']);
    echo html_writer::end_div();
}
if ($form) {
    echo $OUTPUT->heading(get_string('createsession', 'local_xirhexpress'), 2);
    echo html_writer::div(get_string('snapshotnotice', 'local_xirhexpress'), 'alert alert-info');
    $form->display();
}
page::footer();
