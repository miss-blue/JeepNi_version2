<?php
/**
 * JeepNi Notification System API
 * Handles push notifications, SMS alerts, and capacity notifications
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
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

    $action = $_GET['action'] ?? '';
    $input = json_decode(file_get_contents('php://input'), true) ?? [];

    switch ($action) {
        case 'send_notification':
            // Send notification (admin/driver only)
            if (!in_array($user['role'], ['admin', 'driver'])) {
                throw new Exception('Unauthorized to send notifications');
            }

            $type = $input['type'] ?? 'general';
            $title = $input['title'] ?? '';
            $message = $input['message'] ?? '';
            $targetRole = $input['target_role'] ?? 'passenger';
            $targetUserId = $input['target_user_id'] ?? null;
            $data = $input['data'] ?? [];

            if (empty($title) || empty($message)) {
                throw new Exception('Title and message are required');
            }

            // Create notification record
            $notificationData = [
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'target_role' => $targetUserId ? null : $targetRole,
                'target_user_id' => $targetUserId,
                'data' => json_encode($data),
                'sent_at' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s')
            ];

            $notificationId = $db->insert('notifications', $notificationData);

            // Sync to Firebase for real-time delivery
            require_once __DIR__ . '/../firebase/realtime-integration.php';
            $firebaseNotification = array_merge($notificationData, ['id' => $notificationId]);
            $firebaseResult = sendNotificationToFirebase($firebaseNotification);

            // Send FCM push notification
            $fcmResult = sendFCMNotification($title, $message, $targetRole, $targetUserId, $data);

            // Send SMS for critical notifications
            if ($type === 'emergency' || $type === 'capacity_full') {
                $smsResult = sendSMSNotification($message, $targetRole, $targetUserId);
            }

            $result = [
                'success' => true,
                'notification_id' => $notificationId,
                'firebase_sent' => $firebaseResult['success'] ?? false,
                'fcm_sent' => $fcmResult['success'] ?? false,
                'sms_sent' => isset($smsResult) ? $smsResult['success'] : false
            ];
            break;

        case 'get_notifications':
            // Get user notifications
            $limit = intval($_GET['limit'] ?? 50);
            $offset = intval($_GET['offset'] ?? 0);

            $sql = "
                SELECT id, type, title, message, data, is_read, sent_at, created_at
                FROM notifications 
                WHERE (target_user_id = ? OR (target_role = ? AND target_user_id IS NULL))
                AND (expires_at IS NULL OR expires_at > NOW())
                ORDER BY created_at DESC 
                LIMIT ? OFFSET ?
            ";

            $notifications = $db->fetchAll($sql, [
                $user['id'], 
                $user['role'], 
                $limit, 
                $offset
            ]);

            $result = [
                'success' => true,
                'notifications' => $notifications,
                'count' => count($notifications)
            ];
            break;

        case 'mark_read':
            // Mark notification as read
            $notificationId = $input['notification_id'] ?? '';

            if (empty($notificationId)) {
                throw new Exception('Notification ID required');
            }

            // Verify notification belongs to user
            $notification = $db->fetch("
                SELECT id FROM notifications 
                WHERE id = ? AND (target_user_id = ? OR target_role = ?)
            ", [$notificationId, $user['id'], $user['role']]);

            if (!$notification) {
                throw new Exception('Notification not found');
            }

            $db->update('notifications', 
                ['is_read' => true], 
                'id = ?', 
                [$notificationId]
            );

            $result = ['success' => true, 'message' => 'Notification marked as read'];
            break;

        case 'capacity_alert':
            // Driver sends capacity alert (driver only)
            if ($user['role'] !== 'driver') {
                throw new Exception('Only drivers can send capacity alerts');
            }

            $capacity_status = $input['status'] ?? 'full'; // 'full', 'available', 'almost_full'
            $current_location = $input['location'] ?? '';
            $passenger_count = intval($input['passenger_count'] ?? 0);

            $driver = $db->fetch("
                SELECT d.*, r.name as route_name 
                FROM drivers d 
                JOIN routes r ON d.route = r.code 
                WHERE d.user_id = ?
            ", [$user['id']]);

            if (!$driver) {
                throw new Exception('Driver profile not found');
            }

            // Determine notification type and message
            $title = '';
            $message = '';
            $type = 'capacity_update';

            switch ($capacity_status) {
                case 'full':
                    $title = "Jeepney Full - {$driver['route']}";
                    $message = "Jeepney {$driver['jeepney_number']} on {$driver['route_name']} route is now FULL ($passenger_count/{$driver['capacity']} passengers)";
                    $type = 'capacity_full';
                    break;
                case 'almost_full':
                    $title = "Jeepney Almost Full - {$driver['route']}";
                    $message = "Jeepney {$driver['jeepney_number']} on {$driver['route_name']} route is almost full ($passenger_count/{$driver['capacity']} passengers)";
                    break;
                case 'available':
                    $title = "Jeepney Available - {$driver['route']}";
                    $message = "Jeepney {$driver['jeepney_number']} on {$driver['route_name']} route now has available seats ($passenger_count/{$driver['capacity']} passengers)";
                    break;
            }

            // Send to passengers on this route
            $notificationData = [
                'type' => $type,
                'title' => $title,
                'message' => $message,
                'target_role' => 'passenger',
                'data' => json_encode([
                    'driver_id' => $driver['id'],
                    'route' => $driver['route'],
                    'jeepney_number' => $driver['jeepney_number'],
                    'capacity_status' => $capacity_status,
                    'passenger_count' => $passenger_count,
                    'max_capacity' => $driver['capacity'],
                    'location' => $current_location
                ]),
                'sent_at' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s')
            ];

            $notificationId = $db->insert('notifications', $notificationData);

            // Send FCM to passengers
            $fcmResult = sendFCMNotification($title, $message, 'passenger', null, $notificationData['data']);

            $result = [
                'success' => true,
                'message' => 'Capacity alert sent to passengers',
                'notification_id' => $notificationId
            ];
            break;

        case 'prediction_alert':
            // Send ML prediction alerts (admin only)
            if ($user['role'] !== 'admin') {
                throw new Exception('Admin access required');
            }

            $stop_name = $input['stop_name'] ?? '';
            $predicted_passengers = intval($input['predicted_passengers'] ?? 0);
            $message = $input['message'] ?? '';
            $is_peak = $input['is_peak'] ?? false;

            if (empty($stop_name) || empty($message)) {
                throw new Exception('Stop name and message are required');
            }

            $title = $is_peak ? "Peak Hour Alert - $stop_name" : "Passenger Prediction - $stop_name";

            $notificationData = [
                'type' => 'prediction_alert',
                'title' => $title,
                'message' => $message,
                'target_role' => 'driver',
                'data' => json_encode([
                    'stop_name' => $stop_name,
                    'predicted_passengers' => $predicted_passengers,
                    'is_peak' => $is_peak,
                    'alert_time' => date('H:i')
                ]),
                'sent_at' => date('Y-m-d H:i:s'),
                'created_at' => date('Y-m-d H:i:s')
            ];

            $notificationId = $db->insert('notifications', $notificationData);

            // Send to drivers
            $fcmResult = sendFCMNotification($title, $message, 'driver', null, $notificationData['data']);

            $result = [
                'success' => true,
                'message' => 'Prediction alert sent to drivers',
                'notification_id' => $notificationId
            ];
            break;

        default:
            throw new Exception('Invalid action');
    }

    echo json_encode($result);

} catch (Exception $e) {
    http_response_code($e->getMessage() === 'Authentication required' ? 401 : 400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

/**
 * Send FCM push notification using Firebase Admin SDK
 */
function sendFCMNotification($title, $message, $targetRole, $targetUserId = null, $data = []) {
    try {
        require_once __DIR__ . '/../firebase/fcm-sender.php';
        $db = getDB();
        
        // Get target FCM tokens
        $tokens = [];
        
        if ($targetUserId) {
            // Send to specific user
            $userTokens = $db->fetchAll("
                SELECT fcm_token FROM fcm_tokens 
                WHERE user_id = ? AND is_active = true
            ", [$targetUserId]);
            $tokens = array_column($userTokens, 'fcm_token');
        } else {
            // Send to all users with specific role
            $roleTokens = $db->fetchAll("
                SELECT ft.fcm_token FROM fcm_tokens ft
                JOIN users u ON ft.user_id = u.id
                WHERE u.role = ? AND ft.is_active = true AND u.is_active = true
            ", [$targetRole]);
            $tokens = array_column($roleTokens, 'fcm_token');
        }

        if (empty($tokens)) {
            return ['success' => false, 'error' => 'No FCM tokens found'];
        }

        // Send using Firebase Admin SDK
        $fcmSender = new FCMSender();
        $result = $fcmSender->sendNotification($tokens, $title, $message, $data);
        
        // Log results
        error_log("FCM notification sent - Success: {$result['success_count']}, Failed: {$result['failure_count']}");
        
        return $result;

    } catch (Exception $e) {
        error_log("FCM error: " . $e->getMessage());
        return ['success' => false, 'error' => 'FCM send failed: ' . $e->getMessage()];
    }
}

/**
 * Send SMS notification (fallback for critical alerts)
 */
function sendSMSNotification($message, $targetRole, $targetUserId = null) {
    // SMS implementation would go here (Twilio, Semaphore, etc.)
    // For now, return mock response
    return [
        'success' => true,
        'message' => 'SMS notification queued',
        'target_role' => $targetRole
    ];
}
?>