<?php
// XIRH Academy. GNU GPL v3 or later.
namespace local_xirhexpress\local;
defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/engine/lib.php');

/** Native question usages owned by a browser secret, never by a fabricated Moodle account. */
final class service {
    public static function session(int $id): \stdClass {
        global $DB;
        return $DB->get_record('local_xe_session', ['id' => $id], '*', MUST_EXIST);
    }

    public static function require_staff(int $cmid, bool $manage = false): \context_module {
        $context = \context_module::instance($cmid);
        require_capability($manage ? 'local/xirhexpress:manage' : 'local/xirhexpress:grade', $context);
        return $context;
    }

    public static function create(int $cmid, string $title, int $timeend, string $groups, int $limit = 200,
            bool $drawone = false): \stdClass {
        global $DB, $USER;
        $context = self::require_staff($cmid, true);
        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);
        $quiz = $DB->get_record('quiz', ['id' => $cm->instance], '*', MUST_EXIST);
        $title = self::name($title, 200);
        if ($timeend <= time() || $timeend > time() + 90 * DAYSECS || $limit < 1 || $limit > 1000 || $quiz->grade <= 0) {
            throw new \moodle_exception('invalidsettings', 'local_xirhexpress');
        }
        $structure = \mod_quiz\question\bank\qbank_helper::get_question_structure($quiz->id, $context);
        if (!$structure) { throw new \moodle_exception('noquestions', 'local_xirhexpress'); }
        $sum = 0;
        foreach ($structure as $slot) {
            if (!is_numeric($slot->questionid)) { throw new \moodle_exception('unsupported', 'local_xirhexpress'); }
            $q = \question_bank::load_question((int)$slot->questionid);
            $type = $q->get_type_name();
            if (!in_array($type, ['multichoice', 'truefalse', 'shortanswer', 'numerical', 'match', 'xirhbpmn', 'essay']) ||
                    ($type === 'essay' && ($q->attachments || $q->responseformat !== 'plain'))) {
                throw new \moodle_exception('unsupported', 'local_xirhexpress');
            }
            $sum += (float)$slot->maxmark;
        }
        if ($sum <= 0) { throw new \moodle_exception('noquestions', 'local_xirhexpress'); }
        if ($drawone) {
            $marks = array_unique(array_map(static fn($slot) => (float)$slot->maxmark, $structure));
            if (count($structure) < 2 || count($marks) !== 1) {
                throw new \moodle_exception('invaliddrawpool', 'local_xirhexpress');
            }
            $sum = $marks[array_key_first($marks)];
        }
        $groupnames = [];
        foreach (preg_split('/\R/u', $groups) as $group) {
            if (trim($group) !== '') { $groupnames[] = self::name($group, 100); }
        }
        if (count($groupnames) > 100) { throw new \moodle_exception('invalidsettings', 'local_xirhexpress'); }
        $settings = $DB->get_record('quizaccess_cdexamsave', ['quizid' => $quiz->id]);
        $policy = ['drawone' => $drawone, 'enabled' => !empty($settings->enabled), 'fullscreen' => !empty($settings->requirefullscreen),
            'penalties' => !empty($settings->penaltiesenabled), 'warn' => !empty($settings->warnstudent),
            'grace' => (int)($settings->graceperiodms ?? 0), 'rates' => [(float)($settings->penaltyfirst ?? 0),
                (float)($settings->penaltysecond ?? 2), (float)($settings->penaltylater ?? 3)]];
        $tx = $DB->start_delegated_transaction();
        $session = (object)['cmid' => $cmid, 'createdby' => $USER->id, 'title' => $title,
            'token' => bin2hex(random_bytes(32)), 'state' => 'open', 'timecreated' => time(), 'timeend' => $timeend,
            'maxparticipants' => $limit, 'groupsjson' => json_encode(array_values(array_unique($groupnames))),
            'grademax' => $quiz->grade, 'sumgrades' => $sum, 'policyjson' => json_encode($policy)];
        $session->id = $DB->insert_record('local_xe_session', $session);
        foreach ($structure as $slot) {
            $id = $DB->insert_record('local_xe_slot', (object)['sessionid' => $session->id,
                'slot' => $slot->slot, 'questionid' => $slot->questionid, 'maxmark' => $slot->maxmark]);
            $version = $DB->get_record('question_versions', ['questionid' => $slot->questionid], '*', MUST_EXIST);
            // Pin this exact version and keep Moodle's question-in-use protection effective.
            $DB->insert_record('question_references', (object)['usingcontextid' => $context->id,
                'component' => 'local_xirhexpress', 'questionarea' => 'slot', 'itemid' => $id,
                'questionbankentryid' => $version->questionbankentryid, 'version' => $version->version]);
        }
        $tx->allow_commit();
        return $session;
    }

    public static function name(string $value, int $max = 100): string {
        $value = trim(preg_replace('/\s+/u', ' ', clean_param($value, PARAM_NOTAGS)));
        if ($value === '' || \core_text::strlen($value) > $max) { throw new \moodle_exception('invalididentity', 'local_xirhexpress'); }
        return $value;
    }

    public static function join(\stdClass $session, string $firstname, string $lastname, string $group): \stdClass {
        global $DB, $SESSION;
        $lock = self::lock('session:' . $session->id);
        try {
            $session = self::session((int)$session->id);
            // One persistent participation per browser/session; changing a URL cannot change its owner.
            if ($existing = self::current($session)) { return $existing; }
            if ($session->state !== 'open' || $session->timeend <= time() ||
                    $DB->count_records('local_xe_participant', ['sessionid' => $session->id]) >= $session->maxparticipants) {
                throw new \moodle_exception('sessionclosed', 'local_xirhexpress');
            }
            $firstname = self::name($firstname); $lastname = self::name($lastname); $group = self::name($group);
            $groups = json_decode($session->groupsjson, true);
            if ($groups && !in_array($group, $groups, true)) { throw new \moodle_exception('invalididentity', 'local_xirhexpress'); }
            $tx = $DB->start_delegated_transaction();
            $quba = \question_engine::make_questions_usage_by_activity('local_xirhexpress', \context_module::instance($session->cmid));
            $quba->set_preferred_behaviour('deferredfeedback');
            $slots = $DB->get_records('local_xe_slot', ['sessionid' => $session->id], 'slot ASC');
            if (!empty(json_decode($session->policyjson, true)['drawone'])) {
                $slots = array_values($slots);
                $slots = [$slots[random_int(0, count($slots) - 1)]];
            }
            foreach ($slots as $slot) {
                $quba->add_question(\question_bank::load_question((int)$slot->questionid), $slot->maxmark);
            }
            $quba->start_all_questions(null, time(), 0);
            \question_engine::save_questions_usage_by_activity($quba);
            $secret = bin2hex(random_bytes(32));
            $participant = (object)['sessionid' => $session->id, 'tokenhash' => hash('sha256', $secret),
                'firstname' => $firstname, 'lastname' => $lastname, 'groupname' => $group, 'state' => 'inprogress',
                'qubaid' => $quba->get_id(), 'timecreated' => time(), 'timemodified' => time(), 'timefinish' => 0,
                'lastseen' => 0, 'activated' => 0, 'pageid' => '', 'points' => 0, 'pending' => 0, 'penalty' => 0];
            $participant->id = $DB->insert_record('local_xe_participant', $participant);
            $tx->allow_commit();
            $SESSION->local_xe_secrets[$session->id] = $secret;
            return $participant;
        } finally { $lock->release(); }
    }

    public static function owns(\stdClass $participant): bool {
        global $SESSION;
        $secret = $SESSION->local_xe_secrets[$participant->sessionid] ?? '';
        return $secret !== '' && hash_equals($participant->tokenhash, hash('sha256', $secret));
    }

    public static function current(\stdClass $session): ?\stdClass {
        global $DB, $SESSION;
        $secret = $SESSION->local_xe_secrets[$session->id] ?? '';
        return $secret === '' ? null : ($DB->get_record('local_xe_participant',
            ['sessionid' => $session->id, 'tokenhash' => hash('sha256', $secret)]) ?: null);
    }

    public static function participant(int $id): \stdClass {
        global $DB;
        $participant = $DB->get_record('local_xe_participant', ['id' => $id]);
        if (!$participant || !self::owns($participant)) { throw new \moodle_exception('notyourcopy', 'local_xirhexpress'); }
        return $participant;
    }

    public static function close(int $id): void {
        global $DB;
        $session = self::session($id); self::require_staff((int)$session->cmid, true);
        $DB->set_field('local_xe_session', 'state', 'closed', ['id' => $id]);
    }

    public static function display_options(bool $feedback = false): \question_display_options {
        $options = new \question_display_options();
        $options->flags = \question_display_options::HIDDEN;
        $options->marks = \question_display_options::MAX_ONLY;
        foreach (['correctness', 'feedback', 'generalfeedback', 'rightanswer', 'history', 'manualcomment'] as $field) {
            $options->$field = \question_display_options::HIDDEN;
        }
        $options->readonly = $feedback;
        if ($feedback) {
            $options->correctness = \question_display_options::VISIBLE;
            $options->marks = \question_display_options::MARK_AND_MAX;
            $options->feedback = \question_display_options::VISIBLE;
            $options->generalfeedback = \question_display_options::VISIBLE;
            $options->rightanswer = \question_display_options::VISIBLE;
        }
        return $options;
    }

    public static function save(int $id, array $postdata, bool $finish = false): array {
        self::participant($id);
        return self::process($id, $postdata, $finish);
    }

    private static function process(int $id, array $postdata, bool $finish): array {
        global $DB;
        $lock = self::lock('participant:' . $id);
        try {
            $tx = $DB->start_delegated_transaction();
            $p = $DB->get_record('local_xe_participant', ['id' => $id], '*', MUST_EXIST);
            $session = self::session((int)$p->sessionid);
            $quba = \question_engine::load_questions_usage_by_activity($p->qubaid);
            if ($p->state === 'inprogress') {
                $policy = json_decode($session->policyjson, true);
                if ($postdata && !$p->activated && $policy['enabled']) { throw new \moodle_exception('startfirst', 'local_xirhexpress'); }
                if ($session->timeend <= time()) {
                    // Finish using only the last answers saved before the advertised deadline.
                    $finish = true;
                } else if ($postdata) {
                    $allowed = [];
                    foreach ($quba->get_slots() as $slot) {
                        $qa = $quba->get_question_attempt($slot);
                        // Accept question responses only. Never accept manual grades or behaviour commands from guests.
                        $prefix = $qa->get_field_prefix();
                        foreach ($qa->get_question()->get_expected_data() as $field => $type) {
                            if (array_key_exists($prefix . $field, $postdata)) { $allowed[$prefix . $field] = $postdata[$prefix . $field]; }
                        }
                        $allowed[$prefix . ':sequencecheck'] = $postdata[$prefix . ':sequencecheck'] ?? -1;
                    }
                    $quba->process_all_actions(time(), $allowed);
                }
                if ($finish) { $quba->finish_all_questions(min(time(), (int)$session->timeend)); }
                \question_engine::save_questions_usage_by_activity($quba);
                $p->timemodified = time();
                if ($finish) { $p->state = 'submitted'; $p->timefinish = min(time(), (int)$session->timeend); }
                self::totals($p, $session, $quba);
                $DB->update_record('local_xe_participant', $p);
            }
            $sequences = [];
            foreach ($quba->get_slots() as $slot) {
                $qa = $quba->get_question_attempt($slot);
                $sequences[$qa->get_control_field_name('sequencecheck')] = $qa->get_sequence_check_count();
            }
            $tx->allow_commit();
            return ['ok' => true, 'state' => $p->state, 'sequences' => $sequences];
        } finally { $lock->release(); }
    }

    public static function expire(int $id): void {
        global $DB;
        $p = $DB->get_record('local_xe_participant', ['id' => $id], '*', MUST_EXIST);
        if (self::session((int)$p->sessionid)->timeend <= time()) { self::process($id, [], true); }
    }

    private static function totals(\stdClass $p, \stdClass $session, \question_usage_by_activity $quba): void {
        $sum = 0; $p->pending = 0;
        foreach ($quba->get_slots() as $slot) {
            $sum += (float)($quba->get_question_mark($slot) ?? 0);
            if ($quba->get_question_state($slot) === \question_state::$needsgrading) { $p->pending++; }
        }
        $p->points = $sum / (float)$session->sumgrades * (float)$session->grademax;
    }

    public static function grade(int $id, array $grades): void {
        global $DB;
        $p = $DB->get_record('local_xe_participant', ['id' => $id], '*', MUST_EXIST);
        $session = self::session((int)$p->sessionid); self::require_staff((int)$session->cmid);
        if ($p->state !== 'submitted') { throw new \moodle_exception('finishfirst', 'local_xirhexpress'); }
        $lock = self::lock('participant:' . $id);
        try {
            $tx = $DB->start_delegated_transaction();
            $p = $DB->get_record('local_xe_participant', ['id' => $id], '*', MUST_EXIST);
            $quba = \question_engine::load_questions_usage_by_activity($p->qubaid);
            foreach ($grades as $slot => $grade) {
                $qa = $quba->get_question_attempt((int)$slot);
                if (!$qa->get_question()->qtype->is_manual_graded()) { throw new \moodle_exception('invalidsettings', 'local_xirhexpress'); }
                $mark = self::decimal($grade['mark']);
                if ($mark < 0 || $mark > $qa->get_max_mark()) { throw new \moodle_exception('invalidmark', 'local_xirhexpress'); }
                $quba->manual_grade((int)$slot, clean_param($grade['comment'], PARAM_NOTAGS), $mark, FORMAT_PLAIN);
            }
            \question_engine::save_questions_usage_by_activity($quba);
            self::totals($p, $session, $quba); $DB->update_record('local_xe_participant', $p);
            $tx->allow_commit();
        } finally { $lock->release(); }
    }

    public static function decimal($value): float {
        $value = str_replace(',', '.', trim((string)$value));
        if (!preg_match('/^\d+(?:\.\d+)?$/D', $value) || !is_finite((float)$value)) {
            throw new \moodle_exception('invalidmark', 'local_xirhexpress');
        }
        return (float)$value;
    }

    public static function signal(int $id, array $payload): array {
        global $DB;
        self::participant($id);
        $action = $payload['action'] ?? '';
        if (!in_array($action, ['init', 'heartbeat', 'lost', 'returned'], true) || !self::uuid($payload['pagesessionid'] ?? '') ||
                (in_array($action, ['lost', 'returned']) && !self::uuid($payload['eventuuid'] ?? ''))) {
            throw new \moodle_exception('invalidsettings', 'local_xirhexpress');
        }
        $lock = self::lock('participant:' . $id);
        try {
            $tx = $DB->start_delegated_transaction();
            $p = $DB->get_record('local_xe_participant', ['id' => $id], '*', MUST_EXIST);
            $session = self::session((int)$p->sessionid); $policy = json_decode($session->policyjson, true);
            $uuid = strtolower($payload['eventuuid'] ?? '');
            if ($p->state === 'inprogress' && $session->timeend > time() && $policy['enabled']) {
                if ($action === 'init') { $p->activated = 1; $p->pageid = strtolower($payload['pagesessionid']); }
                if (!$p->activated || $p->pageid !== strtolower($payload['pagesessionid'])) {
                    throw new \moodle_exception('startfirst', 'local_xirhexpress');
                }
                $p->lastseen = time();
                if ($action === 'lost' && !$DB->record_exists('local_xe_event', ['participantid' => $id, 'eventuuid' => $uuid])) {
                    $ordinal = $DB->count_records('local_xe_event', ['participantid' => $id]) + 1;
                    $reason = in_array($payload['reason'] ?? '', ['window_blur', 'visibility_hidden', 'fullscreen_exit', 'pagehide', 'freeze']) ?
                        $payload['reason'] : 'unknown';
                    $DB->insert_record('local_xe_event', (object)['participantid' => $id, 'eventuuid' => $uuid,
                        'reason' => $reason, 'ordinal' => $ordinal, 'deduction' => $policy['penalties'] ? $policy['rates'][min(2, $ordinal - 1)] : 0,
                        'timecreated' => time(), 'timereturned' => 0, 'waived' => 0, 'actorid' => 0, 'comment' => '']);
                }
                if ($action === 'returned') {
                    $DB->set_field('local_xe_event', 'timereturned', time(), ['participantid' => $id, 'eventuuid' => $uuid, 'timereturned' => 0]);
                }
                $p->penalty = (float)$DB->get_field_sql('SELECT COALESCE(SUM(deduction),0) FROM {local_xe_event}
                    WHERE participantid=? AND waived=0', [$id]);
                $DB->update_record('local_xe_participant', $p);
            }
            $event = $uuid ? $DB->get_record('local_xe_event', ['participantid' => $id, 'eventuuid' => $uuid]) : false;
            $tx->allow_commit();
            return ['accepted' => true, 'incidentcount' => $DB->count_records('local_xe_event', ['participantid' => $id]),
                'penalty' => (float)$p->penalty, 'eventordinal' => (int)($event->ordinal ?? 0), 'eventpenalty' => (float)($event->deduction ?? 0)];
        } finally { $lock->release(); }
    }

    public static function waive(int $eventid, string $reason): void {
        global $DB, $USER;
        $event = $DB->get_record('local_xe_event', ['id' => $eventid], '*', MUST_EXIST);
        $p = $DB->get_record('local_xe_participant', ['id' => $event->participantid], '*', MUST_EXIST);
        $session = self::session((int)$p->sessionid); self::require_staff((int)$session->cmid);
        $reason = self::name($reason, 500);
        $lock = self::lock('participant:' . $p->id);
        try {
            $tx = $DB->start_delegated_transaction();
            $event = $DB->get_record('local_xe_event', ['id' => $eventid], '*', MUST_EXIST);
            if (!$event->waived) {
                $DB->update_record('local_xe_event', (object)['id' => $eventid, 'waived' => 1, 'comment' => $reason, 'actorid' => $USER->id]);
                $penalty = $DB->get_field_sql('SELECT COALESCE(SUM(deduction),0) FROM {local_xe_event} WHERE participantid=? AND waived=0', [$p->id]);
                $DB->set_field('local_xe_participant', 'penalty', $penalty, ['id' => $p->id]);
            }
            $tx->allow_commit();
        } finally { $lock->release(); }
    }

    public static function uuid(string $value): bool {
        return (bool)preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD', $value);
    }

    /** Internal lifecycle cleanup, used only after controller capability checks or core privacy approval. */
    public static function erase_participant_data(int $id): void {
        global $DB;
        $p = $DB->get_record('local_xe_participant', ['id' => $id]);
        if (!$p) { return; }
        $lock = self::lock('participant:' . $id);
        try {
            $tx = $DB->start_delegated_transaction();
            \question_engine::delete_questions_usage_by_activity($p->qubaid);
            $DB->delete_records('local_xe_event', ['participantid' => $id]);
            $DB->delete_records('local_xe_participant', ['id' => $id]);
            $tx->allow_commit();
        } finally { $lock->release(); }
    }

    /** Internal cleanup for a deleted quiz or a core privacy request. */
    public static function erase_session_data(int $id): void {
        global $DB;
        foreach ($DB->get_records('local_xe_participant', ['sessionid' => $id], '', 'id') as $p) {
            self::erase_participant_data((int)$p->id);
        }
        foreach ($DB->get_records('local_xe_slot', ['sessionid' => $id], '', 'id') as $slot) {
            $DB->delete_records('question_references', ['component' => 'local_xirhexpress', 'questionarea' => 'slot', 'itemid' => $slot->id]);
        }
        $DB->delete_records('local_xe_slot', ['sessionid' => $id]);
        $DB->delete_records('local_xe_session', ['id' => $id]);
    }

    private static function lock(string $key): \core\lock\lock {
        $lock = \core\lock\lock_config::get_lock_factory('local_xirhexpress')->get_lock($key, 10);
        if (!$lock) { throw new \moodle_exception('locktimeout'); }
        return $lock;
    }
}
