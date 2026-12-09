<?php
defined('MOODLE_INTERNAL') || die();
$capabilities = [
    'local/xirhexpress:manage' => ['captype' => 'write', 'contextlevel' => CONTEXT_MODULE,
        'riskbitmask' => RISK_PERSONAL, 'archetypes' => ['editingteacher' => CAP_ALLOW, 'manager' => CAP_ALLOW]],
    'local/xirhexpress:grade' => ['captype' => 'write', 'contextlevel' => CONTEXT_MODULE,
        'riskbitmask' => RISK_PERSONAL, 'archetypes' => ['teacher' => CAP_ALLOW, 'editingteacher' => CAP_ALLOW, 'manager' => CAP_ALLOW]],
];
