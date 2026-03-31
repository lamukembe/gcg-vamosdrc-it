<?php
/* Copyright (C) 2026 */

if (!defined('NOREQUIREUSER')) {
    define('NOREQUIREUSER', '1');
}
if (!defined('NOREQUIREDB')) {
    define('NOREQUIREDB', '0');
}
if (!defined('NOREQUIRESOC')) {
    define('NOREQUIRESOC', '1');
}
if (!defined('NOCSRFCHECK')) {
    define('NOCSRFCHECK', '1');
}

require '../../../main.inc.php';
require_once DOL_DOCUMENT_ROOT . '/core/lib/functions.lib.php';
require_once DOL_DOCUMENT_ROOT . '/user/class/user.class.php';
require_once DOL_DOCUMENT_ROOT . '/custom/congesrh/class/CongesRHService.class.php';

/**
 * Return JSON payload.
 *
 * @param int $status Http status.
 * @param array<string,mixed> $payload Payload.
 * @return void
 */
function congesrh_json_response($status, array $payload)
{
    if (!headers_sent()) {
        header('Content-Type: application/json; charset=utf-8');
        http_response_code((int) $status);
    }
    print json_encode($payload);
    exit;
}

/**
 * Read bearer token.
 *
 * @return string
 */
function congesrh_get_bearer_token()
{
    $hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if ($hdr === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        if (isset($headers['Authorization'])) {
            $hdr = $headers['Authorization'];
        }
    }
    if (stripos($hdr, 'Bearer ') === 0) {
        return trim(substr($hdr, 7));
    }
    return '';
}

/**
 * Decode json body.
 *
 * @return array<string,mixed>
 */
function congesrh_read_json_body()
{
    $raw = file_get_contents('php://input');
    if (!$raw) {
        return array();
    }
    $json = json_decode($raw, true);
    return is_array($json) ? $json : array();
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$token = congesrh_get_bearer_token();
$expectedToken = (string) getDolGlobalString('CONGESRH_API_SHARED_TOKEN', '');

if ($expectedToken === '' || $token === '' || !hash_equals($expectedToken, $token)) {
    congesrh_json_response(401, array(
        'error' => 'Unauthorized',
        'message' => 'Token API invalide.',
    ));
}

$action = GETPOST('action', 'alpha') ?: ($_GET['action'] ?? '');
$payload = congesrh_read_json_body();

$service = new CongesRHService($db);
$apiActor = new User($db);
$apiActor->id = (int) ($payload['api_actor_id'] ?? GETPOST('api_actor_id', 'int'));
$apiActor->admin = !empty($payload['api_actor_admin']) ? 1 : 0;
$apiActor->rights = (object) array(
    'congesrh' => (object) array(
        'validate_manager' => !empty($payload['can_validate_manager']) ? 1 : 0,
        'validate_rh' => !empty($payload['can_validate_rh']) ? 1 : 0,
    ),
);
if ($apiActor->id <= 0) {
    congesrh_json_response(400, array(
        'error' => 'BadRequest',
        'message' => 'api_actor_id obligatoire.',
    ));
}

try {
    if ($method === 'POST' && $action === 'submit') {
        $res = $service->submitRequest($apiActor, $payload, 'mobile');
        congesrh_json_response(201, array('success' => true, 'data' => $res));
    }

    if ($method === 'POST' && $action === 'manager_decision') {
        $requestId = (int) ($payload['request_id'] ?? 0);
        $approve = !empty($payload['approve']);
        $comment = (string) ($payload['comment'] ?? '');
        $res = $service->managerDecision($requestId, $apiActor, $approve, $comment, 'mobile');
        congesrh_json_response(200, array('success' => true, 'data' => $res));
    }

    if ($method === 'POST' && $action === 'rh_decision') {
        $requestId = (int) ($payload['request_id'] ?? 0);
        $approve = !empty($payload['approve']);
        $comment = (string) ($payload['comment'] ?? '');
        $res = $service->rhDecision($requestId, $apiActor, $approve, $comment, 'mobile');
        congesrh_json_response(200, array('success' => true, 'data' => $res));
    }

    if ($method === 'GET' && $action === 'list') {
        $fkUser = (int) GETPOST('fk_user', 'int');
        $dateFrom = GETPOST('date_from', 'alphanohtml');
        $dateTo = GETPOST('date_to', 'alphanohtml');
        $status = GETPOST('status', 'alphanohtml');
        $rows = $service->listRequests($fkUser, $dateFrom, $dateTo, $status);
        congesrh_json_response(200, array('success' => true, 'data' => $rows));
    }

    if ($method === 'GET' && $action === 'history') {
        $requestId = (int) GETPOST('request_id', 'int');
        $rows = $service->getHistory($requestId);
        congesrh_json_response(200, array('success' => true, 'data' => $rows));
    }

    if ($method === 'GET' && $action === 'calendar') {
        $dateFrom = GETPOST('date_from', 'alphanohtml');
        $dateTo = GETPOST('date_to', 'alphanohtml');
        $fkUser = (int) GETPOST('fk_user', 'int');
        if ($dateFrom === '' || $dateTo === '') {
            congesrh_json_response(400, array(
                'error' => 'BadRequest',
                'message' => 'date_from et date_to obligatoires.',
            ));
        }
        $rows = $service->getCalendarEvents($dateFrom, $dateTo, $fkUser);
        congesrh_json_response(200, array('success' => true, 'data' => $rows));
    }

    if ($method === 'GET' && $action === 'balance') {
        $fkUser = (int) GETPOST('fk_user', 'int');
        $year = (int) GETPOST('year', 'int');
        if ($fkUser <= 0) {
            $fkUser = (int) $apiActor->id;
        }
        if ($year <= 0) {
            $year = (int) date('Y');
        }
        $rows = $service->getUserBalance($fkUser, $year);
        congesrh_json_response(200, array('success' => true, 'data' => $rows));
    }

    congesrh_json_response(404, array(
        'error' => 'NotFound',
        'message' => 'Action API inconnue.',
    ));
} catch (Throwable $e) {
    congesrh_json_response(422, array(
        'success' => false,
        'error' => 'ValidationError',
        'message' => $e->getMessage(),
    ));
}
