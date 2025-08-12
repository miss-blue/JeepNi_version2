<?php
/**
 * JeepNi FCM Token Management
 * Stores and manages Firebase Cloud Messaging tokens for push notifications
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../auth/secure-auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    $auth = new SecureAuth();
    $db = getDB();

    // Authenticate user
    $token = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $token = str_replace('Bearer ', '', $token);
    $user = $auth->validateSession($token);

    if (!$user) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Authentication required']);
        exit;
    }

    $input = json_decode(file_get_contents('php://input'), true) ?? [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        // Save or update FCM token
        $fcmToken = $input['fcm_token'] ?? '';
        
        if (empty($fcmToken)) {
            throw new Exception('FCM token is required');
        }

        // Create FCM tokens table if it doesn't exist
        $db->query("
            CREATE TABLE IF NOT EXISTS fcm_tokens (
                id UUID PRIMARY KEY DEFAULT uuid_generate_v4(),
                user_id UUID NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                fcm_token TEXT NOT NULL,
                device_info JSONB DEFAULT '{}'::jsonb,
                is_active BOOLEAN DEFAULT true,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE(user_id, fcm_token)
            )
        ");

        // Deactivate old tokens for this user
        $db->update('fcm_tokens', ['is_active' => false], 'user_id = ?', [$user['id']]);

        // Insert new token
        $tokenData = [
            'user_id' => $user['id'],
            'fcm_token' => $fcmToken,
            'device_info' => json_encode([
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
                'ip_address' => $_SERVER['REMOTE_ADDR'] ?? '',
                'timestamp' => date('Y-m-d H:i:s')
            ]),
            'is_active' => true,
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s')
        ];

        $db->query("
            INSERT INTO fcm_tokens (user_id, fcm_token, device_info, is_active, created_at, updated_at)
            VALUES (?, ?, ?, ?, ?, ?)
            ON CONFLICT (user_id, fcm_token) 
            DO UPDATE SET 
                is_active = EXCLUDED.is_active,
                updated_at = EXCLUDED.updated_at
        ", [
            $tokenData['user_id'],
            $tokenData['fcm_token'],
            $tokenData['device_info'],
            $tokenData['is_active'],
            $tokenData['created_at'],
            $tokenData['updated_at']
        ]);

        // Log FCM token registration
        $db->query("
            INSERT INTO audit_logs (user_id, action, resource_type, new_values, ip_address)
            VALUES (?, 'fcm_token_registered', 'fcm_tokens', ?, ?)
        ", [
            $user['id'],
            json_encode(['token_prefix' => substr($fcmToken, 0, 20) . '...']),
            $_SERVER['REMOTE_ADDR'] ?? null
        ]);

        echo json_encode([
            'success' => true,
            'message' => 'FCM token saved successfully'
        ]);

    } else {
        // Get active FCM tokens for user
        $tokens = $db->fetchAll("
            SELECT fcm_token, device_info, created_at, updated_at
            FROM fcm_tokens 
            WHERE user_id = ? AND is_active = true
            ORDER BY updated_at DESC
        ", [$user['id']]);

        echo json_encode([
            'success' => true,
            'tokens' => $tokens
        ]);
    }

} catch (Exception $e) {
    http_response_code($e->getMessage() === 'Authentication required' ? 401 : 400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>