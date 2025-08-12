<?php
/**
 * JeepNi Secure Authentication API Endpoint
 * Handles login, registration, and session management with proper security
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../auth/secure-auth.php';

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    $auth = new SecureAuth();
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $_GET['action'] ?? $input['action'] ?? '';

    switch ($action) {
        case 'register':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method not allowed');
            }

            $result = $auth->register(
                $input['email'] ?? '',
                $input['password'] ?? '',
                $input['fullName'] ?? '',
                $input['contactNumber'] ?? '',
                $input['role'] ?? 'passenger',
                $input['driverCode'] ?? null
            );
            break;

        case 'login':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method not allowed');
            }

            $result = $auth->login(
                $input['email'] ?? '',
                $input['password'] ?? '',
                $input['rememberMe'] ?? false
            );
            break;

        case 'validate':
            $token = $_SERVER['HTTP_AUTHORIZATION'] ?? $input['token'] ?? '';
            $token = str_replace('Bearer ', '', $token);
            
            $user = $auth->validateSession($token);
            if ($user) {
                $result = ['success' => true, 'user' => $user];
            } else {
                $result = ['success' => false, 'error' => 'Invalid session'];
            }
            break;

        case 'logout':
            $token = $_SERVER['HTTP_AUTHORIZATION'] ?? $input['token'] ?? '';
            $token = str_replace('Bearer ', '', $token);
            
            $result = $auth->logout($token);
            break;

        case 'driver-codes':
            // Get available driver codes (admin only)
            $token = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
            $token = str_replace('Bearer ', '', $token);
            $user = $auth->validateSession($token);
            
            if (!$user || $user['role'] !== 'admin') {
                throw new Exception('Unauthorized');
            }

            $db = getDB();
            $codes = $db->fetchAll("
                SELECT code, route, jeepney_number, driver_name, is_used, used_at
                FROM driver_codes 
                WHERE is_active = true 
                ORDER BY route, code
            ");

            $result = ['success' => true, 'driver_codes' => $codes];
            break;

        default:
            throw new Exception('Invalid action');
    }

    echo json_encode($result);

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>