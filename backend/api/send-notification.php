<?php
/**
 * JeepNi Notification Sender
 * Handles sending FCM notifications and logging to Firebase
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

require_once '../config/firebase-admin.php';

try {
    $firebaseConfig = FirebaseConfig::getInstance();
    $database = $firebaseConfig->getDatabase();
    $messaging = $firebaseConfig->getMessaging();
    
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('Invalid JSON data');
    }
    
    // Validate required fields
    if (empty($input['title']) || empty($input['body'])) {
        throw new Exception('Title and body are required');
    }
    
    $title = $input['title'];
    $body = $input['body'];
    $data = $input['data'] ?? [];
    $targetUserId = $input['userId'] ?? null;
    $targetRole = $input['targetRole'] ?? null;
    $targetRoute = $input['targetRoute'] ?? null;
    
    // Get target users and their FCM tokens
    $targetUsers = getTargetUsers($database, $targetUserId, $targetRole, $targetRoute);
    
    if (empty($targetUsers)) {
        throw new Exception('No target users found');
    }
    
    // Prepare FCM message
    $fcmTokens = array_filter(array_column($targetUsers, 'fcmToken'));
    
    if (empty($fcmTokens)) {
        throw new Exception('No FCM tokens found for target users');
    }
    
    // Create notification
    $notification = [
        'title' => $title,
        'body' => $body,
        'icon' => '/assets/jeepni-icon.png',
        'badge' => '/assets/jeepni-badge.png'
    ];
    
    // Send to multiple tokens
    $results = [];
    foreach ($fcmTokens as $token) {
        $message = [
            'token' => $token,
            'notification' => $notification,
            'data' => array_map('strval', $data), // FCM data must be strings
            'android' => [
                'priority' => 'high',
                'notification' => [
                    'sound' => 'default',
                    'channel_id' => 'jeepni_notifications'
                ]
            ],
            'apns' => [
                'payload' => [
                    'aps' => [
                        'sound' => 'default',
                        'badge' => 1
                    ]
                ]
            ]
        ];
        
        try {
            $response = $messaging->send($message);
            $results[] = [
                'token' => $token,
                'success' => true,
                'messageId' => $response
            ];
        } catch (Exception $e) {
            $results[] = [
                'token' => $token,
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    // Log notification to database
    $notificationId = 'NOTIF_' . time() . '_' . rand(1000, 9999);
    $timestamp = time() * 1000;
    
    $notificationData = [
        'notificationId' => $notificationId,
        'type' => $data['type'] ?? 'general',
        'title' => $title,
        'message' => $body,
        'timestamp' => $timestamp,
        'recipients' => array_column($targetUsers, 'userId'),
        'isRead' => false,
        'targetUserId' => $targetUserId,
        'targetRole' => $targetRole,
        'targetRoute' => $targetRoute,
        'data' => $data,
        'sentBy' => 'system'
    ];
    
    $database->getReference("notifications/$notificationId")->set($notificationData);
    
    // Count successful sends
    $successCount = count(array_filter($results, fn($r) => $r['success']));
    
    echo json_encode([
        'success' => true,
        'message' => "Notification sent to $successCount recipients",
        'notificationId' => $notificationId,
        'results' => $results,
        'targetCount' => count($targetUsers),
        'successCount' => $successCount
    ]);
    
} catch (Exception $e) {
    error_log('Notification sending error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

function getTargetUsers($database, $userId, $role, $route) {
    $users = [];
    
    if ($userId) {
        // Send to specific user
        $userRef = $database->getReference("users/$userId");
        $userData = $userRef->getValue();
        
        if ($userData && isset($userData['fcmToken'])) {
            $users[] = [
                'userId' => $userId,
                'fcmToken' => $userData['fcmToken']
            ];
        }
    } elseif ($role) {
        // Send to all users of specific role
        $usersRef = $database->getReference('users');
        $allUsers = $usersRef->orderByChild('role')->equalTo($role)->getValue();
        
        if ($allUsers) {
            foreach ($allUsers as $uid => $userData) {
                if (isset($userData['fcmToken'])) {
                    // Filter by route if specified (for drivers)
                    if ($route && $role === 'driver') {
                        if (isset($userData['driverData']['route']) && $userData['driverData']['route'] === $route) {
                            $users[] = [
                                'userId' => $uid,
                                'fcmToken' => $userData['fcmToken']
                            ];
                        }
                    } else {
                        $users[] = [
                            'userId' => $uid,
                            'fcmToken' => $userData['fcmToken']
                        ];
                    }
                }
            }
        }
    } else {
        // Send to all users with FCM tokens
        $usersRef = $database->getReference('users');
        $allUsers = $usersRef->getValue();
        
        if ($allUsers) {
            foreach ($allUsers as $uid => $userData) {
                if (isset($userData['fcmToken'])) {
                    $users[] = [
                        'userId' => $uid,
                        'fcmToken' => $userData['fcmToken']
                    ];
                }
            }
        }
    }
    
    return $users;
}
?>