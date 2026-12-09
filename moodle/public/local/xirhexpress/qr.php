<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/classes/qrcode.php');
$id = required_param('id', PARAM_INT); $session = \local_xirhexpress\local\service::session($id);
[$course, $cm] = get_course_and_cm_from_cmid($session->cmid, 'quiz'); require_login($course, false, $cm);
\local_xirhexpress\local\service::require_staff((int)$session->cmid);
$url = new moodle_url('/local/xirhexpress/join.php', ['token' => $session->token]);
$qr = new core_qrcode($url->out(false));
header('Content-Type: image/svg+xml'); header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'");
header('X-Content-Type-Options: nosniff');
echo $qr->getBarcodeSVGcode(7, 7, 'black');
