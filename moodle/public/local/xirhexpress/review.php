<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/question/engine/lib.php');
use local_xirhexpress\local\service;
use local_xirhexpress\local\page;
$id = required_param('id', PARAM_INT);
$p = $DB->get_record('local_xe_participant', ['id' => $id], '*', MUST_EXIST); $session = service::session((int)$p->sessionid);
[$course, $cm] = get_course_and_cm_from_cmid($session->cmid, 'quiz'); require_login($course, false, $cm);
service::require_staff((int)$session->cmid);
page::setup('review.php', ['id' => $id], $session->title, (int)$session->cmid);
if (data_submitted()) {
    page::csrf();
    if ($eventid = optional_param('waive', 0, PARAM_INT)) {
        $event = $DB->get_record('local_xe_event', ['id' => $eventid, 'participantid' => $id], '*', MUST_EXIST);
        service::waive((int)$event->id, required_param('reason', PARAM_TEXT));
    } else {
        $marks = optional_param_array('mark', [], PARAM_RAW_TRIMMED); $comments = optional_param_array('comment', [], PARAM_TEXT);
        $grades = [];
        foreach ($marks as $slot => $mark) { if ($mark !== '') { $grades[(int)$slot] = ['mark' => $mark, 'comment' => $comments[$slot] ?? '']; } }
        service::grade($id, $grades);
    }
    redirect($PAGE->url);
}
$quba = question_engine::load_questions_usage_by_activity($p->qubaid);
foreach ($quba->get_slots() as $slot) { $quba->render_question_head_html($slot); }
page::header($p->firstname . ' ' . $p->lastname, $p->groupname . ' · ' . $session->title);
echo html_writer::link(new moodle_url('/local/xirhexpress/session.php', ['id' => $session->id]), get_string('backresults', 'local_xirhexpress'), ['class' => 'btn btn-secondary mb-4']);
echo html_writer::div(get_string('declaredidentity', 'local_xirhexpress'), 'alert alert-info');
if ($p->state !== 'submitted') { echo html_writer::div(get_string('finishfirst', 'local_xirhexpress'), 'alert alert-warning'); }
echo html_writer::start_tag('form', ['method' => 'post']); echo page::postfields(['id' => $id]);
$options = service::display_options($p->state === 'submitted'); $options->readonly = true;
foreach ($quba->get_slots() as $slot) {
    echo $quba->render_question($slot, $options, $slot);
    $qa = $quba->get_question_attempt($slot);
    if ($p->state === 'submitted' && $qa->get_question()->qtype->is_manual_graded()) {
        echo html_writer::start_div('xe-card xe-manual-grade');
        echo html_writer::tag('label', get_string('markoutof', 'local_xirhexpress', page::number($qa->get_max_mark())), ['for' => 'mark-' . $slot]);
        echo page::input('text', 'mark[' . $slot . ']', $qa->get_mark() === null ? '' : (string)$qa->get_mark(),
            ['id' => 'mark-' . $slot, 'class' => 'form-control', 'inputmode' => 'decimal']);
        echo html_writer::tag('label', get_string('comment', 'local_xirhexpress'), ['for' => 'comment-' . $slot]);
        $existingcomment = $qa->get_manual_comment()[0] ?? '';
        echo html_writer::tag('textarea', s($existingcomment), ['name' => 'comment[' . $slot . ']', 'id' => 'comment-' . $slot,
            'class' => 'form-control', 'rows' => 3, 'maxlength' => 5000]);
        echo html_writer::end_div();
    }
}
if ($p->state === 'submitted') { echo html_writer::tag('button', get_string('savegrades', 'local_xirhexpress'), ['type' => 'submit', 'class' => 'btn btn-primary']); }
echo html_writer::end_tag('form');
echo $OUTPUT->heading(get_string('incidents', 'local_xirhexpress'), 2);
if (has_capability('local/xirhexpress:manage', context_module::instance($session->cmid))) {
    echo html_writer::link(new moodle_url('/local/xirhexpress/delete.php', ['id' => $id]),
        get_string('deletecopy', 'local_xirhexpress'), ['class' => 'btn btn-secondary mb-3']);
}
foreach ($DB->get_records('local_xe_event', ['participantid' => $id], 'ordinal ASC') as $event) {
    echo html_writer::start_div('xe-card');
    echo html_writer::tag('p', s('#' . $event->ordinal . ' · ' . userdate($event->timecreated) . ' · −' . page::number((float)$event->deduction)));
    if ($event->waived) {
        echo html_writer::tag('p', get_string('waived', 'local_xirhexpress') . ' · ' . s($event->comment));
    } else {
        echo html_writer::start_tag('form', ['method' => 'post', 'class' => 'xe-actions']); echo page::postfields(['id' => $id, 'waive' => $event->id]);
        echo html_writer::tag('label', get_string('waivereason', 'local_xirhexpress'), ['for' => 'reason-' . $event->id]);
        echo page::input('text', 'reason', '', ['required' => true, 'id' => 'reason-' . $event->id, 'maxlength' => 500, 'class' => 'form-control']);
        echo html_writer::tag('button', get_string('waive', 'local_xirhexpress'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
        echo html_writer::end_tag('form');
    }
    echo html_writer::end_div();
}
page::footer();
