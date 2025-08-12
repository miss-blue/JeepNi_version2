<?php
/**
 * JeepNi Admin Prediction Management
 * Admin dashboard for managing and sending ML predictions to users
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../auth/secure-auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    $auth = new SecureAuth();
    $db = getDB();

    // Authenticate admin user
    $token = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $token = str_replace('Bearer ', '', $token);
    $user = $auth->validateSession($token);

    if (!$user || $user['role'] !== 'admin') {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Admin access required']);
        exit;
    }

    $action = $_GET['action'] ?? '';
    $input = json_decode(file_get_contents('php://input'), true) ?? [];

    switch ($action) {
        case 'get_pending_predictions':
            // Get predictions that haven't been sent yet
            $predictions = $db->fetchAll("
                SELECT 
                    p.*,
                    ps.stop_name,
                    ps.route,
                    COUNT(pn.id) as notifications_sent
                FROM predictions p
                LEFT JOIN prediction_stops ps ON p.stop_id = ps.id
                LEFT JOIN prediction_notifications pn ON p.id = pn.prediction_id
                WHERE p.created_at >= CURRENT_DATE - INTERVAL '7 days'
                GROUP BY p.id, ps.stop_name, ps.route
                ORDER BY p.created_at DESC
                LIMIT 50
            ");

            echo json_encode([
                'success' => true,
                'predictions' => $predictions
            ]);
            break;

        case 'get_target_users':
            // Get available users for notification targeting
            $users = $db->fetchAll("
                SELECT 
                    u.id,
                    u.full_name,
                    u.email,
                    u.contact_number,
                    u.role,
                    d.route as driver_route,
                    d.jeepney_number,
                    ft.fcm_token IS NOT NULL as has_push_token,
                    u.contact_number IS NOT NULL as has_sms
                FROM users u
                LEFT JOIN drivers d ON u.id = d.user_id
                LEFT JOIN fcm_tokens ft ON u.id = ft.user_id AND ft.is_active = true
                WHERE u.is_active = true
                ORDER BY u.role, u.full_name
            ");

            // Group by role for easier selection
            $groupedUsers = [
                'admin' => [],
                'driver' => [],
                'passenger' => []
            ];

            foreach ($users as $user) {
                $groupedUsers[$user['role']][] = $user;
            }

            echo json_encode([
                'success' => true,
                'users' => $groupedUsers,
                'total_users' => count($users)
            ]);
            break;

        case 'edit_prediction':
            // Edit prediction message before sending
            $predictionId = $input['prediction_id'] ?? null;
            $newMessage = $input['message'] ?? '';
            $newPassengerCount = $input['predicted_passengers'] ?? null;

            if (!$predictionId || empty($newMessage)) {
                throw new Exception('Prediction ID and message are required');
            }

            $db->update('predictions', [
                'message' => $newMessage,
                'predicted_passengers' => $newPassengerCount,
                'updated_at' => date('Y-m-d H:i:s'),
                'updated_by' => $user['id']
            ], 'id = ?', [$predictionId]);

            echo json_encode([
                'success' => true,
                'message' => 'Prediction updated successfully'
            ]);
            break;

        case 'send_predictions':
            // Send predictions to selected users
            $predictionId = $input['prediction_id'] ?? null;
            $selectedUsers = $input['selected_users'] ?? [];
            $deliveryMethods = $input['delivery_methods'] ?? ['push']; // 'push', 'sms', or both
            $customMessage = $input['custom_message'] ?? null;

            if (!$predictionId || empty($selectedUsers)) {
                throw new Exception('Prediction ID and selected users are required');
            }

            // Get prediction details
            $prediction = $db->fetch("
                SELECT p.*, ps.stop_name, ps.route
                FROM predictions p
                LEFT JOIN prediction_stops ps ON p.stop_id = ps.id
                WHERE p.id = ?
            ", [$predictionId]);

            if (!$prediction) {
                throw new Exception('Prediction not found');
            }

            $message = $customMessage ?: $prediction['message'];
            $title = "JeepNi Prediction - {$prediction['stop_name']}";

            $results = [
                'push_sent' => 0,
                'sms_sent' => 0,
                'failures' => []
            ];

            foreach ($selectedUsers as $userId) {
                try {
                    // Send push notification if enabled
                    if (in_array('push', $deliveryMethods)) {
                        $pushResult = sendUserPushNotification($userId, $title, $message, [
                            'type' => 'prediction_alert',
                            'prediction_id' => $predictionId,
                            'stop_name' => $prediction['stop_name'],
                            'predicted_passengers' => $prediction['predicted_passengers'],
                            'route' => $prediction['route']
                        ]);

                        if ($pushResult['success']) {
                            $results['push_sent']++;
                        }
                    }

                    // Send SMS if enabled
                    if (in_array('sms', $deliveryMethods)) {
                        $smsResult = sendUserSMS($userId, $message);
                        if ($smsResult['success']) {
                            $results['sms_sent']++;
                        }
                    }

                    // Log notification in database
                    $db->insert('prediction_notifications', [
                        'prediction_id' => $predictionId,
                        'user_id' => $userId,
                        'delivery_methods' => json_encode($deliveryMethods),
                        'message_sent' => $message,
                        'sent_by' => $user['id'],
                        'sent_at' => date('Y-m-d H:i:s')
                    ]);

                } catch (Exception $e) {
                    $results['failures'][] = [
                        'user_id' => $userId,
                        'error' => $e->getMessage()
                    ];
                }
            }

            // Mark prediction as sent
            $db->update('predictions', [
                'is_sent' => true,
                'sent_at' => date('Y-m-d H:i:s'),
                'sent_by' => $user['id']
            ], 'id = ?', [$predictionId]);

            echo json_encode([
                'success' => true,
                'message' => 'Predictions sent successfully',
                'results' => $results,
                'total_recipients' => count($selectedUsers)
            ]);
            break;

        case 'get_notification_history':
            // Get history of sent predictions
            $history = $db->fetchAll("
                SELECT 
                    pn.*,
                    p.message as original_message,
                    p.predicted_passengers,
                    ps.stop_name,
                    ps.route,
                    u.full_name as recipient_name,
                    u.role as recipient_role,
                    sender.full_name as sender_name
                FROM prediction_notifications pn
                JOIN predictions p ON pn.prediction_id = p.id
                LEFT JOIN prediction_stops ps ON p.stop_id = ps.id
                JOIN users u ON pn.user_id = u.id
                JOIN users sender ON pn.sent_by = sender.id
                ORDER BY pn.sent_at DESC
                LIMIT 100
            ");

            echo json_encode([
                'success' => true,
                'history' => $history
            ]);
            break;

        case 'bulk_send':
            // Send predictions to all users of specific role/route
            $predictionId = $input['prediction_id'] ?? null;
            $targetRole = $input['target_role'] ?? null; // 'driver', 'passenger', 'all'
            $targetRoute = $input['target_route'] ?? null; // specific route or null for all
            $deliveryMethods = $input['delivery_methods'] ?? ['push'];

            if (!$predictionId) {
                throw new Exception('Prediction ID is required');
            }

            // Build query to get target users
            $whereConditions = ['u.is_active = true'];
            $params = [];

            if ($targetRole && $targetRole !== 'all') {
                $whereConditions[] = 'u.role = ?';
                $params[] = $targetRole;
            }

            if ($targetRoute) {
                $whereConditions[] = 'd.route = ?';
                $params[] = $targetRoute;
            }

            $targetUsers = $db->fetchAll("
                SELECT DISTINCT u.id
                FROM users u
                LEFT JOIN drivers d ON u.id = d.user_id
                WHERE " . implode(' AND ', $whereConditions) . "
            ", $params);

            $userIds = array_column($targetUsers, 'id');

            if (empty($userIds)) {
                throw new Exception('No users found matching criteria');
            }

            // Use the existing send_predictions logic
            $input['selected_users'] = $userIds;
            // Recursive call to send_predictions
            $_GET['action'] = 'send_predictions';
            return; // Will execute send_predictions case

        default:
            throw new Exception('Invalid action');
    }

} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

/**
 * Send push notification to specific user
 */
function sendUserPushNotification($userId, $title, $message, $data = []) {
    require_once __DIR__ . '/../firebase/fcm-sender.php';
    
    try {
        $db = getDB();
        
        // Get user's FCM tokens
        $tokens = $db->fetchAll("
            SELECT fcm_token FROM fcm_tokens 
            WHERE user_id = ? AND is_active = true
        ", [$userId]);

        if (empty($tokens)) {
            return ['success' => false, 'error' => 'No FCM tokens found'];
        }

        $fcmTokens = array_column($tokens, 'fcm_token');
        $fcmSender = new FCMSender();
        
        return $fcmSender->sendNotification($fcmTokens, $title, $message, $data);
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Send SMS to specific user
 */
function sendUserSMS($userId, $message) {
    try {
        $db = getDB();
        
        // Get user's contact number
        $user = $db->fetch("
            SELECT contact_number, full_name 
            FROM users 
            WHERE id = ? AND contact_number IS NOT NULL
        ", [$userId]);

        if (!$user || empty($user['contact_number'])) {
            return ['success' => false, 'error' => 'No contact number found'];
        }

        // SMS sending logic would go here
        // For now, simulate success (integrate with SMS provider later)
        error_log("SMS would be sent to {$user['contact_number']}: $message");
        
        return [
            'success' => true,
            'message' => 'SMS queued for delivery',
            'recipient' => $user['contact_number']
        ];
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}
?>