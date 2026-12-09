<?php
define('AJAX_SCRIPT', true);
require_once(__DIR__ . '/../../config.php');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { throw new moodle_exception('invalidsesskey'); }
$data = json_decode(file_get_contents('php://input'), true, 16, JSON_THROW_ON_ERROR);
if (!is_array($data) || !confirm_sesskey($data['sesskey'] ?? '')) { throw new moodle_exception('invalidsesskey'); }
$result = \local_xirhexpress\local\service::signal((int)($data['payload']['attemptid'] ?? 0), $data['payload'] ?? []);
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
echo json_encode($result);
