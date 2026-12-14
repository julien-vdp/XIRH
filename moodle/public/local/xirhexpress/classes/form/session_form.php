<?php
namespace local_xirhexpress\form;
defined('MOODLE_INTERNAL') || die();
global $CFG;
require_once($CFG->libdir . '/formslib.php');
final class session_form extends \moodleform {
    public function definition() {
        $m = $this->_form; $c = 'local_xirhexpress';
        $m->addElement('hidden', 'cmid', $this->_customdata['cmid']); $m->setType('cmid', PARAM_INT);
        $m->addElement('text', 'title', get_string('sessiontitle', $c), ['size' => 60, 'maxlength' => 200]);
        $m->setType('title', PARAM_TEXT); $m->addRule('title', null, 'required');
        $m->setDefault('title', $this->_customdata['title']);
        $m->addElement('date_time_selector', 'timeend', get_string('deadline', $c));
        $m->setDefault('timeend', time() + DAYSECS);
        $m->addElement('textarea', 'groups', get_string('allowedgroups', $c), ['rows' => 3, 'cols' => 45]);
        $m->setType('groups', PARAM_TEXT);
        $m->addElement('static', 'groupshelp', '', get_string('groupshelp', $c));
        $m->addElement('text', 'maxparticipants', get_string('limit', $c), ['size' => 5]);
        $m->setType('maxparticipants', PARAM_INT); $m->setDefault('maxparticipants', 200);
        $m->addElement('advcheckbox', 'drawone', get_string('drawone', $c));
        $m->addElement('advcheckbox', 'publishconfirm', get_string('publishconfirm', $c));
        $m->addRule('publishconfirm', null, 'required', null, 'client');
        $this->add_action_buttons(false, get_string('createsession', $c));
    }
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (empty($data['publishconfirm'])) { $errors['publishconfirm'] = get_string('required'); }
        if ($data['timeend'] <= time() || $data['timeend'] > time() + 90 * DAYSECS) {
            $errors['timeend'] = get_string('invalidsettings', 'local_xirhexpress');
        }
        if ($data['maxparticipants'] < 1 || $data['maxparticipants'] > 1000) {
            $errors['maxparticipants'] = get_string('invalidsettings', 'local_xirhexpress');
        }
        return $errors;
    }
}
