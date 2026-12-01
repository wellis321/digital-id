<?php
/**
 * Check-In API Endpoint
 * Handles employee check-in and check-out operations
 * 
 * POST /api/check-in.php - Check in employee
 * GET /api/check-in.php?session_id=X&employee_id=Y - Get check-in status
 * DELETE /api/check-in.php?session_id=X&employee_id=Y - Check out employee
 *
 * Rules: only sessions of the signed-in person's own organisation; a member of staff acts only for themselves (an organisation
 * administrator may act for any of their staff); anything that changes a record needs the security token, as the form field
 * csrf_token or the X-CSRF-Token header, however the request is encoded.
 */

require_once dirname(__DIR__, 2) . '/config/config.php';

header('Content-Type: application/json');

// Require authentication for all operations
Auth::requireLogin();
Features::required('check_ins');

$method = $_SERVER['REQUEST_METHOD'];
$result = ['success' => false, 'message' => ''];

require_once SRC_PATH . '/classes/CheckInService.php';
require_once SRC_PATH . '/models/Employee.php';

$refuse = static function (int $status, string $message): never {
    http_response_code($status);
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
};

try {
    if (!in_array($method, ['GET', 'POST', 'DELETE'], true)) {
        $refuse(405, 'Method not allowed');
    }

    // The values sent, however they were encoded
    $input = $method === 'POST' ? $_POST : $_GET;
    if ($method !== 'GET') {
        $raw = file_get_contents('php://input');
        if (str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
            $decoded = json_decode((string) $raw, true);
            $input = array_merge($input, is_array($decoded) ? $decoded : []);
        } elseif ($method === 'DELETE') {
            parse_str((string) $raw, $sent);
            $input = array_merge($input, $sent);
        }
        $csrf = $input[CSRF_TOKEN_NAME] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if (!is_string($csrf) || !CSRF::validateToken($csrf)) {
            $refuse(403, 'Invalid security token');
        }
    }
    foreach ($input as $value) {
        if (!is_scalar($value) && $value !== null) {
            $refuse(400, 'Invalid request');
        }
    }

    $organisationId = (int) Auth::getOrganisationId();
    $sessionId = (int) ($input['session_id'] ?? 0);
    if ($sessionId < 1) {
        $refuse(400, 'Session ID is required');
    }
    $session = CheckInSession::findById($sessionId);
    if (!$session || (int) $session['organisation_id'] !== $organisationId) {
        $refuse(404, 'Check-in session not found.');
    }

    $isAdmin = RBAC::isOrganisationAdmin();
    $me = Employee::findByUserId(Auth::getUserId());
    $myId = $me && (int) $me['organisation_id'] === $organisationId ? (int) $me['id'] : 0;

    // Whose record is being read or ended: your own unless an administrator names one of their staff
    $subject = static function () use ($input, $isAdmin, $myId, $organisationId, $refuse): int {
        $id = (int) ($input['employee_id'] ?? 0) ?: $myId;
        if ($id < 1) {
            $refuse(404, 'Employee not found');
        }
        if ($id !== $myId) {
            if (!$isAdmin || !Employee::findById($id, $organisationId)) {
                $refuse(404, 'Employee not found');
            }
        }
        return $id;
    };

    switch ($method) {
        case 'POST':
            $token = (string) ($input['token'] ?? '') ?: null;
            $employeeReference = (string) ($input['employee_reference'] ?? '') ?: null;
            if (!$isAdmin) {
                // A member of staff checks in themselves: their own code, or no code at all
                if ($myId < 1) {
                    $refuse(404, 'Employee not found');
                }
                if ($token !== null) {
                    $card = DigitalID::findByQrToken($token);
                    if (!$card || (int) $card['employee_id'] !== $myId) {
                        $refuse(403, 'You can only check yourself in.');
                    }
                } elseif ($employeeReference !== null && $employeeReference !== (string) $me['employee_reference']) {
                    $refuse(403, 'You can only check yourself in.');
                }
                $employeeReference = (string) $me['employee_reference'];
            }

            $result = CheckInService::checkIn(
                $sessionId,
                $token,
                $employeeReference,
                $organisationId,
                (string) ($input['method'] ?? 'manual'),
                isset($input['location_lat']) ? (float) $input['location_lat'] : null,
                isset($input['location_lng']) ? (float) $input['location_lng'] : null,
                (string) ($input['device_info'] ?? $_SERVER['HTTP_USER_AGENT'] ?? '') ?: null
            );
            break;

        case 'GET':
            $checkIn = CheckInService::getActiveCheckIn($sessionId, $subject());
            $result = $checkIn
                ? ['success' => true, 'checked_in' => true, 'check_in' => $checkIn]
                : ['success' => true, 'checked_in' => false];
            break;

        case 'DELETE':
            $result = CheckInService::checkOut($sessionId, $subject());
            break;
    }
} catch (Exception $e) {
    error_log("Check-in API error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Something went wrong. Please try again.']);
    exit;
}

http_response_code($result['success'] ? 200 : 400);
echo json_encode($result);
