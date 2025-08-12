<?php
/**
 * JeepNi SMS Notification API
 * Handles SMS sending for predictions, alerts, and notifications
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../sms/SMSProvider.php';

// JWT Handler for authentication
class JWTHandler {
    private $secretKey = 'jeepni_jwt_secret_key_2025';
    
    public function validateToken($token) {
        // Simple JWT validation for development
        try {
            $parts = explode('.', $token);
            if (count($parts) !== 3) return false;
            
            $payload = base64_decode($parts[1]);
            $data = json_decode($payload, true);
            
            if (!$data || !isset($data['exp']) || $data['exp'] < time()) {
                return false;
            }
            
            return $data;
        } catch (Exception $e) {
            return false;
        }
    }
}

try {
    $db = getDB();
    $smsProvider = new SMSProvider();
    $jwtHandler = new JWTHandler();
    
    // Get request data
    $input = json_decode(file_get_contents('php://input'), true);
    $action = $_GET['action'] ?? $input['action'] ?? '';
    
    // Authenticate user for most actions
    if ($action !== 'webhook' && $action !== 'status') {
        $headers = getallheaders();
        $token = $headers['Authorization'] ?? $headers['authorization'] ?? '';
        $token = str_replace('Bearer ', '', $token);
        
        if (empty($token)) {
            throw new Exception('Authentication required');
        }
        
        $decoded = $jwtHandler->validateToken($token);
        if (!$decoded) {
            throw new Exception('Invalid or expired token');
        }
        
        $userId = $decoded['user_id'];
        $userRole = $decoded['role'] ?? '';
    }
    
    switch ($action) {
        case 'send_sms':
            handleSendSMS($smsProvider, $input, $userId, $userRole);
            break;
            
        case 'send_prediction_alert':
            handlePredictionAlert($db, $smsProvider, $input, $userId, $userRole);
            break;
            
        case 'send_capacity_alert':
            handleCapacityAlert($db, $smsProvider, $input, $userId, $userRole);
            break;
            
        case 'send_bulk_notification':
            handleBulkNotification($db, $smsProvider, $input, $userId, $userRole);
            break;
            
        case 'get_sms_status':
            handleGetSMSStatus($smsProvider, $input);
            break;
            
        case 'get_sms_history':
            handleGetSMSHistory($db, $input, $userId, $userRole);
            break;
            
        case 'test_sms':
            handleTestSMS($smsProvider, $input, $userId, $userRole);
            break;
            
        case 'webhook':
            handleWebhook($db, $input);
            break;
            
        default:
            throw new Exception('Invalid action specified');
    }
    
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

/**
 * Send single SMS
 */
function handleSendSMS($smsProvider, $input, $userId, $userRole) {
    // Admin and drivers can send SMS
    if (!in_array($userRole, ['admin', 'driver'])) {
        throw new Exception('Insufficient permissions');
    }
    
    $phoneNumber = $input['phone_number'] ?? '';
    $message = $input['message'] ?? '';
    
    if (empty($phoneNumber) || empty($message)) {
        throw new Exception('Phone number and message are required');
    }
    
    // Validate phone number
    if (!$smsProvider->validatePhoneNumber($phoneNumber)) {
        throw new Exception('Invalid Philippine phone number format');
    }
    
    // Send SMS
    $result = $smsProvider->sendSMS($phoneNumber, $message);
    
    echo json_encode([
        'success' => true,
        'message' => 'SMS sent successfully',
        'data' => $result
    ]);
}

/**
 * Send prediction alert SMS
 */
function handlePredictionAlert($db, $smsProvider, $input, $userId, $userRole) {
    // Only admins can send prediction alerts
    if ($userRole !== 'admin') {
        throw new Exception('Admin access required');
    }
    
    $predictionId = $input['prediction_id'] ?? '';
    $customMessage = $input['custom_message'] ?? '';
    $targetUsers = $input['target_users'] ?? [];
    $targetRoles = $input['target_roles'] ?? [];
    
    if (empty($predictionId)) {
        throw new Exception('Prediction ID is required');
    }
    
    // Get prediction details
    $sql = "SELECT p.*, ps.stop_name FROM predictions p 
            JOIN prediction_stops ps ON p.stop_id = ps.id 
            WHERE p.id = ?";
    $prediction = $db->fetch($sql, [$predictionId]);
    
    if (!$prediction) {
        throw new Exception('Prediction not found');
    }
    
    // Use custom message or prediction message
    $message = $customMessage ?: $prediction['message'];
    $smsMessage = "JeepNi Alert: {$message} - {$prediction['stop_name']}";
    
    // Get target users
    $recipients = getTargetUsers($db, $targetUsers, $targetRoles);
    
    if (empty($recipients)) {
        throw new Exception('No valid recipients found');
    }
    
    // Send bulk SMS
    $results = [];
    foreach ($recipients as $recipient) {
        if (!empty($recipient['contact_number'])) {
            $result = $smsProvider->sendSMS($recipient['contact_number'], $smsMessage);
            $results[] = [
                'user_id' => $recipient['id'],
                'phone' => $recipient['contact_number'],
                'result' => $result
            ];
            
            // Log prediction notification
            logPredictionNotification($db, $predictionId, $recipient['id'], 'sms', $smsMessage, $userId);
        }
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Prediction alerts sent',
        'sent_count' => count($results),
        'results' => $results
    ]);
}

/**
 * Send capacity alert SMS
 */
function handleCapacityAlert($db, $smsProvider, $input, $userId, $userRole) {
    // Drivers can send capacity alerts
    if (!in_array($userRole, ['admin', 'driver'])) {
        throw new Exception('Insufficient permissions');
    }
    
    $status = $input['status'] ?? ''; // 'almost_full' or 'full'
    $route = $input['route'] ?? '';
    $location = $input['location'] ?? '';
    
    if (empty($status) || empty($route)) {
        throw new Exception('Status and route are required');
    }
    
    // Create message based on status
    $statusText = $status === 'full' ? 'FULL' : 'Almost Full';
    $message = "JeepNi Alert: {$route} jeepney is {$statusText}";
    if ($location) {
        $message .= " near {$location}";
    }
    
    // Get passengers interested in this route
    $sql = "SELECT DISTINCT u.id, u.contact_number, u.full_name 
            FROM users u 
            WHERE u.role = 'passenger' 
            AND u.is_active = true 
            AND u.contact_number IS NOT NULL
            AND (u.preferences->>'preferred_routes' LIKE ? OR u.preferences IS NULL)";
    
    $recipients = $db->fetchAll($sql, ["%{$route}%"]);
    
    // Send SMS to interested passengers
    $results = [];
    foreach ($recipients as $recipient) {
        $result = $smsProvider->sendSMS($recipient['contact_number'], $message);
        $results[] = [
            'user_id' => $recipient['id'],
            'phone' => $recipient['contact_number'],
            'result' => $result
        ];
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Capacity alerts sent',
        'sent_count' => count($results),
        'results' => $results
    ]);
}

/**
 * Send bulk notification SMS
 */
function handleBulkNotification($db, $smsProvider, $input, $userId, $userRole) {
    // Only admins can send bulk notifications
    if ($userRole !== 'admin') {
        throw new Exception('Admin access required');
    }
    
    $message = $input['message'] ?? '';
    $targetUsers = $input['target_users'] ?? [];
    $targetRoles = $input['target_roles'] ?? [];
    $scheduleTime = $input['schedule_time'] ?? null;
    
    if (empty($message)) {
        throw new Exception('Message is required');
    }
    
    // Get target users
    $recipients = getTargetUsers($db, $targetUsers, $targetRoles);
    
    if (empty($recipients)) {
        throw new Exception('No valid recipients found');
    }
    
    $smsMessage = "JeepNi: {$message}";
    
    // If scheduled for later
    if ($scheduleTime && strtotime($scheduleTime) > time()) {
        // Store for scheduled sending (implement scheduler separately)
        $sql = "INSERT INTO scheduled_notifications (message, recipients, scheduled_for, created_by) 
                VALUES (?, ?, ?, ?)";
        $db->query($sql, [$smsMessage, json_encode($recipients), $scheduleTime, $userId]);
        
        echo json_encode([
            'success' => true,
            'message' => 'Notification scheduled successfully',
            'scheduled_for' => $scheduleTime,
            'recipient_count' => count($recipients)
        ]);
        return;
    }
    
    // Send immediately
    $phoneNumbers = array_column($recipients, 'contact_number');
    $phoneNumbers = array_filter($phoneNumbers); // Remove empty numbers
    
    $results = $smsProvider->sendBulkSMS($phoneNumbers, $smsMessage, [
        'batch_size' => 50,
        'delay' => 2
    ]);
    
    echo json_encode([
        'success' => true,
        'message' => 'Bulk notifications sent',
        'sent_count' => count($results),
        'results' => array_slice($results, 0, 10) // Show first 10 results
    ]);
}

/**
 * Get SMS delivery status
 */
function handleGetSMSStatus($smsProvider, $input) {
    $messageId = $input['message_id'] ?? '';
    
    if (empty($messageId)) {
        throw new Exception('Message ID is required');
    }
    
    $status = $smsProvider->getSMSStatus($messageId);
    
    echo json_encode([
        'success' => true,
        'data' => $status
    ]);
}

/**
 * Get SMS history
 */
function handleGetSMSHistory($db, $input, $userId, $userRole) {
    $page = max(1, intval($input['page'] ?? 1));
    $limit = min(100, max(10, intval($input['limit'] ?? 20)));
    $offset = ($page - 1) * $limit;
    
    $whereClause = '';
    $params = [];
    
    // Non-admin users can only see their own SMS
    if ($userRole !== 'admin') {
        $whereClause = ' WHERE created_by = ?';
        $params[] = $userId;
    }
    
    // Date filter
    if (!empty($input['date_from'])) {
        $whereClause .= ($whereClause ? ' AND' : ' WHERE') . ' created_at >= ?';
        $params[] = $input['date_from'];
    }
    
    if (!empty($input['date_to'])) {
        $whereClause .= ($whereClause ? ' AND' : ' WHERE') . ' created_at <= ?';
        $params[] = $input['date_to'] . ' 23:59:59';
    }
    
    // Get SMS logs
    $sql = "SELECT * FROM sms_logs {$whereClause} ORDER BY created_at DESC LIMIT ? OFFSET ?";
    $params[] = $limit;
    $params[] = $offset;
    
    $smsLogs = $db->fetchAll($sql, $params);
    
    // Get total count
    $countSql = "SELECT COUNT(*) as total FROM sms_logs {$whereClause}";
    $countParams = array_slice($params, 0, -2); // Remove limit and offset
    $total = $db->fetch($countSql, $countParams)['total'];
    
    echo json_encode([
        'success' => true,
        'data' => $smsLogs,
        'pagination' => [
            'page' => $page,
            'limit' => $limit,
            'total' => intval($total),
            'pages' => ceil($total / $limit)
        ]
    ]);
}

/**
 * Test SMS functionality
 */
function handleTestSMS($smsProvider, $input, $userId, $userRole) {
    // Only admins can run SMS tests
    if ($userRole !== 'admin') {
        throw new Exception('Admin access required');
    }
    
    $phoneNumber = $input['phone_number'] ?? '';
    
    if (empty($phoneNumber)) {
        throw new Exception('Phone number is required for testing');
    }
    
    $testMessage = "JeepNi SMS Test - " . date('Y-m-d H:i:s') . " - System is working properly!";
    
    $result = $smsProvider->sendSMS($phoneNumber, $testMessage);
    
    echo json_encode([
        'success' => true,
        'message' => 'Test SMS sent',
        'data' => $result
    ]);
}

/**
 * Handle SMS delivery webhooks
 */
function handleWebhook($db, $input) {
    // Handle delivery status updates from SMS providers
    $provider = $_GET['provider'] ?? '';
    
    // Log webhook for debugging
    error_log("SMS Webhook received: " . json_encode($input));
    
    // Update SMS status based on provider format
    // Implementation depends on specific provider webhook format
    
    echo json_encode([
        'success' => true,
        'message' => 'Webhook processed'
    ]);
}

/**
 * Get target users for notifications
 */
function getTargetUsers($db, $targetUsers, $targetRoles) {
    $recipients = [];
    
    // Get specific users
    if (!empty($targetUsers)) {
        $placeholders = str_repeat('?,', count($targetUsers) - 1) . '?';
        $sql = "SELECT id, contact_number, full_name FROM users 
                WHERE id IN ({$placeholders}) AND is_active = true AND contact_number IS NOT NULL";
        $recipients = array_merge($recipients, $db->fetchAll($sql, $targetUsers));
    }
    
    // Get users by role
    if (!empty($targetRoles)) {
        $placeholders = str_repeat('?,', count($targetRoles) - 1) . '?';
        $sql = "SELECT id, contact_number, full_name FROM users 
                WHERE role IN ({$placeholders}) AND is_active = true AND contact_number IS NOT NULL";
        $recipients = array_merge($recipients, $db->fetchAll($sql, $targetRoles));
    }
    
    // Remove duplicates
    $uniqueRecipients = [];
    $seen = [];
    
    foreach ($recipients as $recipient) {
        if (!isset($seen[$recipient['id']])) {
            $uniqueRecipients[] = $recipient;
            $seen[$recipient['id']] = true;
        }
    }
    
    return $uniqueRecipients;
}

/**
 * Log prediction notification
 */
function logPredictionNotification($db, $predictionId, $userId, $method, $message, $sentBy) {
    $sql = "INSERT INTO prediction_notifications 
            (prediction_id, user_id, delivery_methods, message_sent, sent_by) 
            VALUES (?, ?, ?, ?, ?)";
    
    $deliveryMethods = json_encode([$method]);
    $db->query($sql, [$predictionId, $userId, $deliveryMethods, $message, $sentBy]);
}
?>