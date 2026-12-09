<?php
namespace local_xirhexpress;
defined('MOODLE_INTERNAL') || die();
use local_xirhexpress\local\service;
#[\PHPUnit\Framework\Attributes\CoversClass(service::class)]
final class service_test extends \advanced_testcase {
    private function fixture(): array {
        global $CFG, $DB;
        $this->resetAfterTest(); $this->setAdminUser();
        require_once($CFG->dirroot . '/mod/quiz/locallib.php');
        $course = $this->getDataGenerator()->create_course();
        $quiz = $this->getDataGenerator()->create_module('quiz', ['course' => $course->id, 'grade' => 20,
            'cdexamsaveenabled' => 1, 'cdexamsaverequirefullscreen' => 1, 'cdexamsavepenaltiesenabled' => 1,
            'cdexamsavepenaltyfirst' => 0, 'cdexamsavepenaltysecond' => 2, 'cdexamsavepenaltylater' => 3]);
        $qg = $this->getDataGenerator()->get_plugin_generator('core_question');
        $category = $qg->create_question_category(['contextid' => \context_course::instance($course->id)->id]);
        $mc = $qg->create_question('multichoice', 'one_of_four', ['category' => $category->id]);
        $bpmn = $qg->create_question('xirhbpmn', 'simple', ['category' => $category->id]);
        quiz_add_quiz_question($mc->id, $quiz, 1, 10); quiz_add_quiz_question($bpmn->id, $quiz, 2, 10);
        \mod_quiz\quiz_settings::create($quiz->id)->get_grade_calculator()->recompute_quiz_sumgrades();
        $cm = get_coursemodule_from_instance('quiz', $quiz->id);
        $session = service::create((int)$cm->id, 'Évaluation sans compte', time() + HOURSECS, "1A\n1B\n1C");
        return [$session, $quiz, $cm, $mc, $bpmn];
    }
    private function join($session) {
        $this->setGuestUser(); return service::join($session, 'Camille', 'Essai', '1A');
    }
    private function payload($p, string $action, int $n = 1): array {
        return ['attemptid' => $p->id, 'pagesessionid' => '123e4567-e89b-42d3-a456-426614174000',
            'eventuuid' => sprintf('123e4567-e89b-42d3-a456-%012d', $n), 'reason' => 'window_blur', 'action' => $action];
    }
    private function responses($p, bool $bpmn = true): array {
        global $CFG;
        $quba = \question_engine::load_questions_usage_by_activity($p->qubaid); $data = [];
        foreach ($quba->get_slots() as $slot) {
            $qa = $quba->get_question_attempt($slot);
            $data[$qa->get_control_field_name('sequencecheck')] = $qa->get_sequence_check_count();
            $response = $slot === 1 ? $quba->get_correct_response($slot) :
                ['answer' => $bpmn ? file_get_contents($CFG->dirroot . '/question/type/xirhbpmn/tests/fixtures/process.bpmn') : ''];
            foreach ($response as $key => $value) { $data[$qa->get_qt_field_name($key)] = $value; }
        }
        return $data;
    }
    public function test_anonymous_native_save_resume_grade_and_no_course_side_effects(): void {
        global $DB;
        [$s] = $this->fixture();
        $before = [];
        foreach (['user', 'user_enrolments', 'quiz_attempts', 'quiz_grades', 'grade_grades'] as $table) { $before[$table] = $DB->count_records($table); }
        $p = $this->join($s); service::signal($p->id, $this->payload($p, 'init'));
        $data = $this->responses($p); service::save($p->id, $data);
        $quba = \question_engine::load_questions_usage_by_activity($p->qubaid);
        $this->assertStringContainsString('Traiter la demande', $quba->get_question_attempt(2)->get_last_qt_var('answer'));
        $this->assertEquals($p->id, service::join($s, 'Autre', 'Nom', '1B')->id);
        service::save($p->id, $this->responses($p), true);
        $saved = service::participant($p->id);
        $this->assertEquals(1, $saved->pending); $this->assertEquals(10, $saved->points);
        $this->setAdminUser(); service::grade($p->id, [2 => ['mark' => '8,5', 'comment' => 'Processus clair.']]);
        $saved = $DB->get_record('local_xe_participant', ['id' => $p->id]);
        $this->assertEquals(0, $saved->pending); $this->assertEquals(18.5, $saved->points);
        foreach ($before as $table => $count) { $this->assertSame($count, $DB->count_records($table), $table); }
    }
    public function test_public_identity_does_not_authorise_reading_another_copy(): void {
        global $SESSION;
        [$s] = $this->fixture(); $p = $this->join($s);
        unset($SESSION->local_xe_secrets[$s->id]);
        $this->assertFalse(service::owns($p));
        $this->expectException(\moodle_exception::class); service::participant($p->id);
    }
    public function test_source_versions_and_policy_are_frozen(): void {
        global $DB;
        [$s, $quiz] = $this->fixture();
        $DB->set_field('quiz', 'grade', 100, ['id' => $quiz->id]);
        $DB->set_field('quizaccess_cdexamsave', 'penaltysecond', 9, ['quizid' => $quiz->id]);
        $this->assertEquals(20, service::session($s->id)->grademax);
        $this->assertEquals(2, json_decode(service::session($s->id)->policyjson, true)['rates'][1]);
        $this->assertEquals(2, $DB->count_records('question_references', ['component' => 'local_xirhexpress']));
    }
    public function test_server_penalties_uuid_retries_and_waiver(): void {
        global $DB;
        [$s] = $this->fixture(); $p = $this->join($s);
        service::signal($p->id, $this->payload($p, 'init'));
        foreach ([0, 2, 5] as $i => $expected) {
            $response = service::signal($p->id, $this->payload($p, 'lost', $i + 1));
            $this->assertEquals($expected, $response['penalty']);
            $retry = service::signal($p->id, $this->payload($p, 'lost', $i + 1));
            $this->assertEquals($response, $retry);
            service::signal($p->id, $this->payload($p, 'returned', $i + 1));
        }
        $this->setAdminUser();
        $event = $DB->get_record('local_xe_event', ['participantid' => $p->id, 'ordinal' => 2]);
        service::waive($event->id, 'Fenêtre technique autorisée.'); service::waive($event->id, 'Nouvel essai du même remboursement.');
        $this->assertEquals(3, $DB->get_field('local_xe_participant', 'penalty', ['id' => $p->id]));
        $this->assertEquals(3, $DB->count_records('local_xe_event', ['participantid' => $p->id]));
    }
    public function test_closed_registration_keeps_existing_copy_and_rejects_new_browser(): void {
        global $SESSION;
        [$s] = $this->fixture(); $p = $this->join($s);
        $guestsecret = $SESSION->local_xe_secrets[$s->id];
        $this->setAdminUser(); service::close($s->id);
        $this->setGuestUser(); $SESSION->local_xe_secrets[$s->id] = $guestsecret;
        $this->assertEquals($p->id, service::current($s)->id);
        unset($SESSION->local_xe_secrets[$s->id]);
        $this->expectException(\moodle_exception::class); service::join($s, 'Nouveau', 'Participant', '1B');
    }
    public function test_guest_cannot_create_or_grade_a_session(): void {
        [$s] = $this->fixture(); $p = $this->join($s);
        $this->expectException(\required_capability_exception::class);
        service::grade($p->id, []);
    }
    public function test_student_cannot_publish_public_access(): void {
        [$s] = $this->fixture(); $this->setUser($this->getDataGenerator()->create_user());
        $this->expectException(\required_capability_exception::class);
        service::create($s->cmid, 'Forbidden', time() + HOURSECS, '');
    }
    public function test_guest_cannot_inject_marks_or_change_finalised_responses(): void {
        [$s] = $this->fixture(); $p = $this->join($s); service::signal($p->id, $this->payload($p, 'init'));
        $quba = \question_engine::load_questions_usage_by_activity($p->qubaid); $data = [];
        foreach ($quba->get_slots() as $slot) {
            $qa = $quba->get_question_attempt($slot);
            $data[$qa->get_control_field_name('sequencecheck')] = $qa->get_sequence_check_count();
            $data[$qa->get_behaviour_field_name('mark')] = 10;
            $data[$qa->get_behaviour_field_name('comment')] = 'Fake teacher grade';
        }
        service::save($p->id, $data, true);
        $this->assertEquals(0, service::participant($p->id)->points);
        service::save($p->id, $this->responses($p), true);
        $this->assertEquals(0, service::participant($p->id)->points);
    }
    public function test_expiration_finishes_saved_answers_without_accepting_late_changes(): void {
        global $DB;
        [$s] = $this->fixture(); $p = $this->join($s); service::signal($p->id, $this->payload($p, 'init'));
        service::save($p->id, $this->responses($p));
        $DB->set_field('local_xe_session', 'timeend', time() - 1, ['id' => $s->id]);
        service::save($p->id, $this->responses($p, false));
        $this->assertSame('submitted', service::participant($p->id)->state);
        $this->assertEquals(1, service::participant($p->id)->pending);
    }
    public function test_out_of_sequence_does_not_overwrite_newer_work(): void {
        [$s] = $this->fixture(); $p = $this->join($s); service::signal($p->id, $this->payload($p, 'init'));
        $old = $this->responses($p); service::save($p->id, $old);
        $this->expectException(\question_out_of_sequence_exception::class); service::save($p->id, $old);
    }
    public function test_deletion_removes_answers_and_events_only_for_this_copy(): void {
        global $DB;
        [$s] = $this->fixture(); $p = $this->join($s); service::signal($p->id, $this->payload($p, 'init'));
        service::signal($p->id, $this->payload($p, 'lost'));
        service::erase_participant_data($p->id);
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $p->qubaid]));
        $this->assertFalse($DB->record_exists('local_xe_event', ['participantid' => $p->id]));
        $this->assertTrue($DB->record_exists('local_xe_session', ['id' => $s->id]));
    }
    public function test_wrong_group_is_rejected_without_creating_a_copy(): void {
        global $DB;
        [$s] = $this->fixture(); $this->setGuestUser();
        try { service::join($s, 'Camille', 'Essai', 'Inconnu'); $this->fail('Group was accepted'); }
        catch (\moodle_exception $e) { $this->assertSame('invalididentity', $e->errorcode); }
        $this->assertEquals(0, $DB->count_records('local_xe_participant'));
    }
    public function test_capacity_is_enforced_between_browsers(): void {
        global $DB, $SESSION;
        [$s] = $this->fixture(); $DB->set_field('local_xe_session', 'maxparticipants', 1, ['id' => $s->id]);
        $this->join($s); unset($SESSION->local_xe_secrets[$s->id]);
        $this->expectException(\moodle_exception::class); service::join($s, 'Autre', 'Participant', '1B');
    }
    public function test_teacher_permission_is_scoped_to_the_source_quiz(): void {
        [$s] = $this->fixture();
        $teacher = $this->getDataGenerator()->create_user();
        $course = $this->getDataGenerator()->create_course();
        global $DB;
        role_assign($DB->get_field('role', 'id', ['shortname' => 'editingteacher']), $teacher->id,
            \context_course::instance($course->id));
        $this->setUser($teacher); $this->expectException(\required_capability_exception::class);
        service::create($s->cmid, 'Wrong course', time() + HOURSECS, '');
    }
    public function test_privacy_metadata_and_context_cleanup(): void {
        global $DB;
        [$s] = $this->fixture(); $p = $this->join($s);
        $collection = new \core_privacy\local\metadata\collection('local_xirhexpress');
        $this->assertInstanceOf(\core_privacy\local\metadata\collection::class,
            \local_xirhexpress\privacy\provider::get_metadata($collection));
        $this->assertCount(4, $collection->get_collection());
        \local_xirhexpress\privacy\provider::delete_data_for_all_users_in_context(\context_module::instance($s->cmid));
        $this->assertFalse($DB->record_exists('local_xe_session', ['id' => $s->id]));
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $p->qubaid]));
        $this->assertEquals(0, $DB->count_records('question_references', ['component' => 'local_xirhexpress']));
    }
}
