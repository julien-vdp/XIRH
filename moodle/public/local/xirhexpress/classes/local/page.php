<?php
namespace local_xirhexpress\local;
defined('MOODLE_INTERNAL') || die();
final class page {
    public static function setup(string $path, array $params, string $title, ?int $cmid = null): void {
        global $PAGE;
        $PAGE->set_url(new \moodle_url('/local/xirhexpress/' . $path, $params));
        $PAGE->set_context($cmid ? \context_module::instance($cmid) : \context_system::instance());
        if ($cmid) {
            [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'quiz');
            $PAGE->set_cm($cm, $course); $PAGE->set_course($course);
        } else {
            // Public XIRH cohorts use French, including visitors without a Moodle language preference.
            force_current_language('fr');
            $PAGE->set_pagelayout('embedded');
        }
        $PAGE->set_title($title); $PAGE->set_heading($title);
        $PAGE->set_cacheable(false); $PAGE->set_popup_notification_allowed(false);
        $PAGE->add_body_class('xe-page');
        $PAGE->requires->css(new \moodle_url('/local/xirhexpress/styles.css'));
        header('Referrer-Policy: no-referrer');
        header('Cache-Control: no-store, private');
    }
    public static function header(string $title, string $subtitle = ''): void {
        global $OUTPUT;
        echo $OUTPUT->header();
        echo \html_writer::start_div('xe-shell');
        echo \html_writer::start_div('xe-hero');
        echo \html_writer::tag('p', 'XIRH ACADEMY · ÉVALUATION EXPRESS', ['class' => 'xe-eyebrow']);
        echo \html_writer::tag('h1', s($title));
        if ($subtitle !== '') { echo \html_writer::tag('p', s($subtitle), ['class' => 'xe-subtitle']); }
        echo \html_writer::end_div();
    }
    public static function footer(): void {
        global $OUTPUT;
        echo \html_writer::end_div(); echo $OUTPUT->footer();
    }
    public static function input(string $type, string $name, string $value, array $extra = []): string {
        return \html_writer::empty_tag('input', ['type' => $type, 'name' => $name, 'value' => $value] + $extra);
    }
    public static function postfields(array $params): string {
        $html = self::input('hidden', 'sesskey', sesskey());
        foreach ($params as $name => $value) { $html .= self::input('hidden', $name, (string)$value); }
        return $html;
    }
    public static function number(float $value): string { return format_float($value, 2); }
    public static function csrf(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { throw new \moodle_exception('invalidsesskey'); }
        require_sesskey();
    }
    public static function monitor(\stdClass $session, \stdClass $p): void {
        global $DB, $PAGE;
        $policy = json_decode($session->policyjson, true);
        if (!$policy['enabled']) { return; }
        $PAGE->add_body_class('xa-exam-loading');
        $PAGE->requires->css(new \moodle_url('/mod/quiz/accessrule/cdexamsave/styles.css'));
        $strings = [];
        foreach (['gateTitle', 'gateText', 'start', 'resume', 'warningTitle', 'warningText', 'statusActive',
                'statusOffline', 'statusPending', 'counter', 'totalPenalty', 'policy', 'fullscreenUnavailable',
                'syncRequired', 'technicalError', 'noPenalty', 'deductionNotice', 'warningOnly', 'warningRate', 'close', 'statusSending'] as $key) {
            $strings[$key] = get_string('ui_' . strtolower($key), 'quizaccess_cdexamsave');
        }
        $config = ['attemptId' => (int)$p->id, 'cmId' => (int)$session->cmid, 'gracePeriodMs' => $policy['grace'],
            'heartbeatMs' => 10000, 'warnStudent' => $policy['warn'], 'requireFullscreen' => $policy['fullscreen'],
            'penaltiesEnabled' => $policy['penalties'], 'rates' => $policy['rates'], 'gradeMax' => (float)$session->grademax,
            'strings' => $strings, 'incidentcount' => $DB->count_records('local_xe_event', ['participantid' => $p->id]),
            'penalty' => (float)$p->penalty,
            'collectorUrl' => (new \moodle_url('/local/xirhexpress/signal.php'))->out(false),
            'queueScope' => 'express-' . $session->id . '-' . substr($p->tokenhash, 0, 16)];
        $PAGE->requires->data_for_js('M.quizaccess_cdexamsaveConfig', $config);
        // Expose its flush function to the public form, so submission cannot outrun pending signals.
        $PAGE->requires->js_call_amd('local_xirhexpress/attempt', 'init', [(int)$p->id, true]);
    }
}
