<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/question/engine/lib.php');
use local_xirhexpress\local\service;
use local_xirhexpress\local\page;
$id = required_param('id', PARAM_INT);
$p = service::participant($id); $session = service::session((int)$p->sessionid);
service::expire($id); $p = service::participant($id);
page::setup('attempt.php', ['id' => $id], $session->title);
if (data_submitted()) {
    page::csrf();
    $finish = required_param('action', PARAM_ALPHA) === 'finish';
    service::save($id, $_POST, $finish);
    redirect(new moodle_url('/local/xirhexpress/attempt.php', ['id' => $id]));
}
$quba = question_engine::load_questions_usage_by_activity($p->qubaid);
if ($p->state === 'inprogress') {
    $PAGE->requires->data_for_js('M.local_xirhexpressStrings', array_combine(
        ['saving', 'saved', 'failed', 'pending', 'confirm'], array_map(fn($key) => get_string($key, 'local_xirhexpress'),
            ['saving', 'saved', 'failed', 'pending', 'confirm'])));
    foreach ($quba->get_slots() as $slot) { $quba->render_question_head_html($slot); }
    $policy = json_decode($session->policyjson, true);
    page::monitor($session, $p);
    if (!$policy['enabled']) { $PAGE->requires->js_call_amd('local_xirhexpress/attempt', 'init', [$id, false]); }
}
page::header($session->title, $p->firstname . ' ' . $p->lastname . ' · ' . $p->groupname);
echo html_writer::tag('p', get_string('endat', 'local_xirhexpress', userdate($session->timeend)), ['class' => 'xe-deadline']);
if ($p->state === 'submitted') {
    echo html_writer::start_div('xe-card');
    echo $OUTPUT->heading(get_string('submitted', 'local_xirhexpress'), 2);
    echo html_writer::tag('p', get_string('receiptnumber', 'local_xirhexpress', $p->id));
    echo html_writer::tag('p', get_string('receivedat', 'local_xirhexpress', userdate($p->timefinish)));
    echo html_writer::tag('p', get_string($p->pending ? 'pendinggrade' : 'finalgrade', 'local_xirhexpress',
        (object)['grade' => page::number(max(0, (float)$p->points - (float)$p->penalty)),
            'max' => page::number((float)$session->grademax)]));
    if ($p->penalty > 0) { echo html_writer::tag('p', get_string('deduction', 'local_xirhexpress', page::number((float)$p->penalty))); }
    foreach ($quba->get_slots() as $slot) {
        [$comment, $format] = $quba->get_question_attempt($slot)->get_manual_comment();
        if ($comment !== null && $comment !== '') {
            echo html_writer::tag('h3', get_string('questionlabel', 'local_xirhexpress') . ' ' . $slot);
            echo format_text($comment, $format);
        }
    }
    echo html_writer::tag('p', get_string('keepbrowser', 'local_xirhexpress'), ['class' => 'xe-muted']);
    echo html_writer::end_div();
} else {
    echo html_writer::start_tag('form', ['method' => 'post', 'action' => (new moodle_url('/local/xirhexpress/attempt.php'))->out(false),
        'id' => 'xe-answer-form', 'accept-charset' => 'utf-8']);
    echo page::postfields(['id' => $id, 'action' => 'finish']);
    echo html_writer::tag('div', get_string('savehint', 'local_xirhexpress'), ['id' => 'xe-save-status', 'role' => 'status', 'class' => 'xe-save-status']);
    $display = service::display_options();
    foreach ($quba->get_slots() as $slot) { echo $quba->render_question($slot, $display, $slot); }
    echo html_writer::tag('button', get_string('submitcopy', 'local_xirhexpress'), ['type' => 'submit', 'class' => 'btn btn-primary xe-submit']);
    echo html_writer::end_tag('form');
}
page::footer();
