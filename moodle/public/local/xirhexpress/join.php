<?php
require_once(__DIR__ . '/../../config.php');
use local_xirhexpress\local\service;
use local_xirhexpress\local\page;
$token = required_param('token', PARAM_ALPHANUM);
if (strlen($token) !== 64 || !$session = $DB->get_record('local_xe_session', ['token' => $token])) {
    throw new moodle_exception('sessionclosed', 'local_xirhexpress');
}
page::setup('join.php', ['token' => $token], $session->title);
if ($p = service::current($session)) { redirect(new moodle_url('/local/xirhexpress/attempt.php', ['id' => $p->id])); }
$open = $session->state === 'open' && $session->timeend > time() &&
    $DB->count_records('local_xe_participant', ['sessionid' => $session->id]) < $session->maxparticipants;
$error = '';
if (data_submitted()) {
    page::csrf();
    try {
        $p = service::join($session, required_param('firstname', PARAM_TEXT), required_param('lastname', PARAM_TEXT),
            required_param('groupname', PARAM_TEXT));
        redirect(new moodle_url('/local/xirhexpress/attempt.php', ['id' => $p->id]));
    } catch (moodle_exception $e) { $error = $e->getMessage(); }
}
page::header($session->title, get_string('joinintro', 'local_xirhexpress'));
if (!$open) {
    echo html_writer::div(get_string('sessionclosed', 'local_xirhexpress'), 'xe-card'); page::footer(); exit;
}
if ($error) { echo $OUTPUT->notification($error, 'error'); }
echo html_writer::start_div('xe-join-grid');
echo html_writer::start_div('xe-card');
echo $OUTPUT->heading(get_string('identify', 'local_xirhexpress'), 2);
echo html_writer::start_tag('form', ['method' => 'post', 'class' => 'xe-join-form']);
echo page::postfields(['token' => $token]);
foreach (['firstname', 'lastname'] as $field) {
    echo html_writer::tag('label', get_string($field), ['for' => 'xe-' . $field]);
    echo page::input('text', $field, optional_param($field, '', PARAM_TEXT),
        ['id' => 'xe-' . $field, 'required' => true, 'maxlength' => 100, 'class' => 'form-control',
            'autocomplete' => $field === 'firstname' ? 'given-name' : 'family-name']);
}
echo html_writer::tag('label', get_string('group', 'local_xirhexpress'), ['for' => 'xe-group']);
$groups = json_decode($session->groupsjson, true);
if ($groups) {
    echo html_writer::select(array_combine($groups, $groups), 'groupname', optional_param('groupname', '', PARAM_TEXT),
        ['' => get_string('choosegroup', 'local_xirhexpress')], ['id' => 'xe-group', 'required' => true, 'class' => 'form-select']);
} else {
    echo page::input('text', 'groupname', optional_param('groupname', '', PARAM_TEXT),
        ['id' => 'xe-group', 'required' => true, 'maxlength' => 100, 'class' => 'form-control']);
}
echo html_writer::tag('p', get_string('identitynotice', 'local_xirhexpress'), ['class' => 'xe-muted']);
echo html_writer::tag('button', get_string('enter', 'local_xirhexpress'), ['type' => 'submit', 'class' => 'btn btn-primary']);
echo html_writer::end_tag('form'); echo html_writer::end_div();
echo html_writer::start_div('xe-card');
echo $OUTPUT->heading(get_string('beforestart', 'local_xirhexpress'), 2);
$policy = json_decode($session->policyjson, true);
$questioncount = !empty($policy['drawone']) ? 1 : $DB->count_records('local_xe_slot', ['sessionid' => $session->id]);
echo html_writer::tag('p', get_string('questioncount', 'local_xirhexpress', $questioncount));
echo html_writer::tag('p', get_string('endat', 'local_xirhexpress', userdate($session->timeend)));
echo html_writer::tag('p', get_string($policy['enabled'] ? 'monitored' : 'unmonitored', 'local_xirhexpress'));
if ($policy['enabled'] && $policy['penalties']) {
    echo html_writer::tag('p', get_string('publicpolicy', 'local_xirhexpress', (object)[
        'first' => page::number($policy['rates'][0]), 'second' => page::number($policy['rates'][1]),
        'later' => page::number($policy['rates'][2]), 'max' => page::number((float)$session->grademax)]));
}
echo html_writer::tag('p', get_string('privacyshort', 'local_xirhexpress'), ['class' => 'xe-muted']);
echo html_writer::end_div(); echo html_writer::end_div(); page::footer();
