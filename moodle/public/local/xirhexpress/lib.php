<?php
defined('MOODLE_INTERNAL') || die();

/** Teacher-only entry from each native quiz; public access never changes course enrolment. */
function local_xirhexpress_extend_settings_navigation($settingsnav, $context): void {
    global $PAGE;
    if ($context->contextlevel !== CONTEXT_MODULE || empty($PAGE->cm) || $PAGE->cm->modname !== 'quiz') { return; }
    if (!has_capability('local/xirhexpress:manage', $context) && !has_capability('local/xirhexpress:grade', $context)) { return; }
    if ($node = $settingsnav->find('modulesettings', navigation_node::TYPE_SETTING)) {
        $node->add(get_string('pluginname', 'local_xirhexpress'),
            new moodle_url('/local/xirhexpress/index.php', ['cmid' => $PAGE->cm->id]), navigation_node::TYPE_SETTING);
    }
}

/** Files from a question usage belong to one browser participant or an authorised grader. */
function local_xirhexpress_question_pluginfile($course, $context, $component, $filearea, $qubaid, $slot,
        $args, $forcedownload, array $options = []): void {
    global $DB;
    $participant = $DB->get_record('local_xe_participant', ['qubaid' => $qubaid]);
    if (!$participant) { send_file_not_found(); }
    $session = \local_xirhexpress\local\service::session((int)$participant->sessionid);
    $teacher = isloggedin() && !isguestuser() && has_capability('local/xirhexpress:grade', context_module::instance($session->cmid));
    if (!$teacher && !\local_xirhexpress\local\service::owns($participant)) { send_file_not_found(); }
    $quba = question_engine::load_questions_usage_by_activity($qubaid);
    $display = \local_xirhexpress\local\service::display_options($teacher && $participant->state === 'submitted');
    if (!$quba->check_file_access($slot, $display, $component, $filearea, $args, $forcedownload)) { send_file_not_found(); }
    $file = get_file_storage()->get_file_by_hash(sha1("/$context->id/$component/$filearea/" . implode('/', $args)));
    if (!$file || $file->is_directory()) { send_file_not_found(); }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}
