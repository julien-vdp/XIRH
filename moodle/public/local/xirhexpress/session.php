<?php
require_once(__DIR__ . '/../../config.php');
use local_xirhexpress\local\service;
use local_xirhexpress\local\page;
$id = required_param('id', PARAM_INT); $session = service::session($id);
[$course, $cm] = get_course_and_cm_from_cmid($session->cmid, 'quiz'); require_login($course, false, $cm);
service::require_staff((int)$session->cmid);
page::setup('session.php', ['id' => $id], $session->title, (int)$session->cmid);
if (data_submitted()) {
    page::csrf(); service::close($id); redirect($PAGE->url);
}
page::header($session->title, get_string('sessiondashboard', 'local_xirhexpress'));
$open = $session->state === 'open' && $session->timeend > time();
echo html_writer::tag('p', get_string($open ? 'open' : 'closed', 'local_xirhexpress'), ['class' => 'xe-pill']);
echo html_writer::tag('p', get_string('endat', 'local_xirhexpress', userdate($session->timeend)));
$joinurl = new moodle_url('/local/xirhexpress/join.php', ['token' => $session->token]);
echo html_writer::start_div('xe-share-grid');
echo html_writer::empty_tag('img', ['src' => (new moodle_url('/local/xirhexpress/qr.php', ['id' => $id]))->out(false),
    'alt' => get_string('qralt', 'local_xirhexpress'), 'class' => 'xe-qr', 'width' => 260, 'height' => 260]);
echo html_writer::start_div('xe-card');
echo $OUTPUT->heading(get_string('share', 'local_xirhexpress'), 2);
echo html_writer::tag('p', get_string('sharehelp', 'local_xirhexpress'));
echo html_writer::link($joinurl, $joinurl->out(false), ['class' => 'xe-share-link', 'target' => '_blank', 'rel' => 'noopener noreferrer']);
echo html_writer::start_div('xe-actions');
echo html_writer::link(new moodle_url('/local/xirhexpress/project.php', ['id' => $id]), get_string('project', 'local_xirhexpress'),
    ['class' => 'btn btn-primary', 'target' => '_blank', 'rel' => 'noopener noreferrer']);
echo html_writer::link(new moodle_url('/local/xirhexpress/export.php', ['id' => $id]), get_string('export', 'local_xirhexpress'), ['class' => 'btn btn-secondary']);
echo html_writer::link($PAGE->url, get_string('refresh', 'local_xirhexpress'), ['class' => 'btn btn-secondary']);
echo html_writer::end_div();
echo html_writer::tag('p', get_string('declaredidentity', 'local_xirhexpress'), ['class' => 'xe-muted']);
if ($open && has_capability('local/xirhexpress:manage', context_module::instance($session->cmid))) {
    echo html_writer::start_tag('form', ['method' => 'post']); echo page::postfields(['id' => $id]);
    echo html_writer::tag('button', get_string('closejoin', 'local_xirhexpress'), ['type' => 'submit', 'class' => 'btn btn-secondary']);
    echo html_writer::tag('p', get_string('closehelp', 'local_xirhexpress'), ['class' => 'xe-muted']); echo html_writer::end_tag('form');
}
echo html_writer::end_div(); echo html_writer::end_div();
$group = optional_param('group', '', PARAM_TEXT);
echo $OUTPUT->heading(get_string('copies', 'local_xirhexpress'), 2);
echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'xe-actions']);
echo page::input('hidden', 'id', (string)$id);
echo html_writer::tag('label', get_string('group', 'local_xirhexpress'), ['for' => 'xe-filter']);
echo page::input('text', 'group', $group, ['id' => 'xe-filter', 'class' => 'form-control']);
echo html_writer::tag('button', get_string('filter', 'local_xirhexpress'), ['class' => 'btn btn-secondary']);
echo html_writer::end_tag('form');
$conditions = ['sessionid' => $id]; if ($group !== '') { $conditions['groupname'] = $group; }
$participants = $DB->get_records('local_xe_participant', $conditions, 'lastname ASC, firstname ASC, id ASC');
echo html_writer::tag('p', get_string('copycount', 'local_xirhexpress', count($participants)));
$table = new html_table(); $table->attributes['class'] = 'generaltable xe-results';
$table->head = [get_string('fullname'), get_string('group', 'local_xirhexpress'), get_string('status'),
    get_string('gradelabel', 'local_xirhexpress'), get_string('deductions', 'local_xirhexpress'), get_string('lastsave', 'local_xirhexpress'), ''];
foreach ($participants as $p) {
    $table->data[] = [s($p->firstname . ' ' . $p->lastname), s($p->groupname),
        get_string($p->state === 'inprogress' ? 'inprogress' : ($p->pending ? 'tograde' : 'submitted'), 'local_xirhexpress'),
        $p->state === 'inprogress' || $p->pending ? '—' : page::number(max(0, $p->points - $p->penalty)) . ' / ' . page::number((float)$session->grademax),
        page::number((float)$p->penalty), userdate($p->timemodified),
        html_writer::link(new moodle_url('/local/xirhexpress/review.php', ['id' => $p->id]), get_string('reviewcopy', 'local_xirhexpress'))];
}
echo html_writer::div(html_writer::table($table), 'xe-table-wrap');
echo html_writer::link(new moodle_url('/local/xirhexpress/index.php', ['cmid' => $session->cmid]), get_string('allsessions', 'local_xirhexpress'), ['class' => 'btn btn-secondary']);
page::footer();
