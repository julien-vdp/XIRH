<?php
define('AJAX_SCRIPT', true);
require_once(__DIR__ . '/../../config.php');
use local_xirhexpress\local\service;
\local_xirhexpress\local\page::csrf();
$id = required_param('id', PARAM_INT);
$result = service::save($id, $_POST, false);
header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
echo json_encode($result);
