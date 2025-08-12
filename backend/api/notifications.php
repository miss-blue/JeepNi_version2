<?php
/**
 * JeepNi Notifications API
 * Handles push notifications, SMS, and prediction broadcasting
 */

require_once __DIR__ . '/../config/firebase-admin.php';

header('Content-Type: application/json');

try {
    $firebase = FirebaseConfig::getInstance();
    $database = $firebase->getDatabase();
    $messaging = $firebase->getMessaging();
    
    $method = $_SERVER['REQUEST_METHOD'];
    
    // Get request data properly for GET requests
    if ($method === 'GET') {
        $data = $_GET;
    } else {
        $input = file_get_contents('php://input');
        $data = $input ? json_decode($input, true) : [];
        if (json_last_error() !== JSON_ERROR_NONE && $method !== 'GET') {
            throw new Exception('Invalid JSON data');
        }
    }
    
    switch ($method) {
        case 'POST':
            handlePostRequest($firebase, $data);
            break;
        case 'GET':
            handleGetRequest($firebase);
            break;
        case 'PUT':
            handlePutRequest($firebase, $data);
            break;
        case 'DELETE':
            handleDeleteRequest($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Method not allowed', 405);
    }
    
} catch (Exception $e) {
    error_log("Notifications API error: " . $e->getMessage());
    FirebaseConfig::sendError('Internal server error: ' . $e->getMessage(), 500);
}

function handlePostRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'send_notification':
            sendNotification($firebase, $data);
            break;
        case 'broadcast':
            broadcastNotification($firebase, $data);
            break;
        case 'send_sms':
            sendSMS($firebase, $data);
            break;
        case 'generate_prediction':
            generatePrediction($firebase, $data);
            break;
        case 'send_prediction':
            sendPredictionNotifications($firebase, $data);
            break;
        case 'register_fcm_token':
            registerFCMToken($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handleGetRequest($firebase) {
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_notifications':
            try {
                $database = $firebase->getDatabase();
                $notifications = $database->getReference('notifications')->getValue() ?: [];
                FirebaseConfig::sendSuccess(['notifications' => $notifications, 'count' => count($notifications)]);
            } catch (Exception $e) {
                FirebaseConfig::sendError('Failed to fetch notifications: ' . $e->getMessage());
            }
            break;
        case 'get_user_notifications':
            try {
                $userId = $_GET['userId'] ?? '';
                if (empty($userId)) {
                    FirebaseConfig::sendError('User ID required');
                    return;
                }
                $database = $firebase->getDatabase();
                $userNotifications = $database->getReference("userNotifications/{$userId}")->getValue() ?: [];
                FirebaseConfig::sendSuccess(['notifications' => $userNotifications, 'count' => count($userNotifications)]);
            } catch (Exception $e) {
                FirebaseConfig::sendError('Failed to fetch user notifications: ' . $e->getMessage());
            }
            break;
        case 'get_notification_stats':
            getNotificationStats($firebase);
            break;
        case 'get_latest_prediction':
            getLatestPrediction($firebase);
            break;
        default:
            FirebaseConfig::sendSuccess(['notifications' => []]);
            break;
    }
}

function handlePutRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'mark_as_read':
            markNotificationAsRead($firebase, $data);
            break;
        case 'update_notification_preferences':
            updateNotificationPreferences($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handleDeleteRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'delete_notification':
            deleteNotification($firebase, $data);
            break;
        case 'clear_user_notifications':
            clearUserNotifications($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

/**
 * Send notification to specific user
 */
function sendNotification($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $database = $firebase->getDatabase();
        $messaging = $firebase->getMessaging();
        
        $targetUserId = $data['targetUserId'] ?? '';
        $title = $data['title'] ?? '';
        $message = $data['message'] ?? '';
        $isUrgent = $data['isUrgent'] ?? false;
        $data_payload = $data['data'] ?? [];
        
        if (empty($targetUserId) || empty($title) || empty($message)) {
            FirebaseConfig::sendError('Target user ID, title, and message are required');
        }
        
        // Get target user's FCM token
        $userSnapshot = $database->getReference('users/' . $targetUserId)->getSnapshot();
        if (!$userSnapshot->exists()) {
            FirebaseConfig::sendError('Target user not found');
        }
        
        $userData = $userSnapshot->getValue();
        $fcmToken = $userData['fcmToken'] ?? null;
        
        $currentTime = time() * 1000;
        $notificationId = FirebaseConfig::generateId();
        
        // Create notification record
        $notificationData = [
            'notificationId' => $notificationId,
            'targetUserId' => $targetUserId,
            'title' => $title,
            'message' => $message,
            'isUrgent' => $isUrgent,
            'data' => $data_payload,
            'sentBy' => $tokenResult['userId'],
            'sentAt' => $currentTime,
            'status' => 'pending',
            'read' => false,
            'type' => 'individual'
        ];
        
        // Save to database
        $database->getReference('notifications/' . $notificationId)->set($notificationData);
        
        // Add to user's notifications
        $database->getReference('userNotifications/' . $targetUserId . '/' . $notificationId)->set([
            'notificationId' => $notificationId,
            'timestamp' => $currentTime,
            'read' => false,
            'urgent' => $isUrgent
        ]);
        
        $result = ['success' => true, 'method' => 'database'];
        
        // Send FCM push notification if token available
        if (!empty($fcmToken)) {
            try {
                $fcmMessage = [
                    'token' => $fcmToken,
                    'notification' => [
                        'title' => $title,
                        'body' => $message
                    ],
                    'data' => array_merge($data_payload, [
                        'notificationId' => $notificationId,
                        'isUrgent' => $isUrgent ? 'true' : 'false',
                        'timestamp' => (string)$currentTime
                    ]),
                    'android' => [
                        'priority' => $isUrgent ? 'high' : 'normal',
                        'notification' => [
                            'sound' => $isUrgent ? 'urgent_sound' : 'default',
                            'priority' => $isUrgent ? 'high' : 'default'
                        ]
                    ]
                ];
                
                $messaging->send($fcmMessage);
                
                // Update notification status
                $database->getReference('notifications/' . $notificationId)->update([
                    'status' => 'sent_fcm',
                    'fcmSentAt' => $currentTime
                ]);
                
                $result['method'] = 'fcm';
                
            } catch (Exception $fcmError) {
                error_log("FCM sending failed: " . $fcmError->getMessage());
                
                // Try SMS fallback if FCM fails and user has phone
                if (!empty($userData['contactNumber'])) {
                    $smsResult = sendSMSMessage($userData['contactNumber'], $title . ': ' . $message);
                    if ($smsResult['success']) {
                        $database->getReference('notifications/' . $notificationId)->update([
                            'status' => 'sent_sms',
                            'smsSentAt' => $currentTime
                        ]);
                        $result['method'] = 'sms_fallback';
                    }
                }
            }
        } else if (!empty($userData['contactNumber'])) {
            // Send SMS if no FCM token
            $smsResult = sendSMSMessage($userData['contactNumber'], $title . ': ' . $message);
            if ($smsResult['success']) {
                $database->getReference('notifications/' . $notificationId)->update([
                    'status' => 'sent_sms',
                    'smsSentAt' => $currentTime
                ]);
                $result['method'] = 'sms';
            }
        }
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'send_notification', [
            'targetUserId' => $targetUserId,
            'notificationId' => $notificationId,
            'method' => $result['method']
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'notificationId' => $notificationId,
            'method' => $result['method'],
            'message' => 'Notification sent successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Send notification error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to send notification');
    }
}

/**
 * Broadcast notification to multiple users
 */
function broadcastNotification($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $database = $firebase->getDatabase();
        $messaging = $firebase->getMessaging();
        
        $broadcastData = $data['data'];
        $title = $broadcastData['title'] ?? '';
        $message = $broadcastData['message'] ?? '';
        $sendToDrivers = $broadcastData['sendToDrivers'] ?? false;
        $sendToPassengers = $broadcastData['sendToPassengers'] ?? false;
        $isUrgent = $broadcastData['isUrgent'] ?? false;
        
        if (empty($title) || empty($message)) {
            FirebaseConfig::sendError('Title and message are required');
        }
        
        if (!$sendToDrivers && !$sendToPassengers) {
            FirebaseConfig::sendError('Must specify at least one target group');
        }
        
        $currentTime = time() * 1000;
        $broadcastId = FirebaseConfig::generateId();
        
        // Get target users
        $targetUsers = [];
        $usersSnapshot = $database->getReference('users')->getSnapshot();
        
        if ($usersSnapshot->exists()) {
            foreach ($usersSnapshot->getValue() as $userId => $userData) {
                if (($sendToDrivers && $userData['role'] === 'driver') ||
                    ($sendToPassengers && $userData['role'] === 'passenger')) {
                    $targetUsers[$userId] = $userData;
                }
            }
        }
        
        if (empty($targetUsers)) {
            FirebaseConfig::sendError('No target users found');
        }
        
        // Create broadcast record
        $broadcastRecord = [
            'broadcastId' => $broadcastId,
            'title' => $title,
            'message' => $message,
            'isUrgent' => $isUrgent,
            'sendToDrivers' => $sendToDrivers,
            'sendToPassengers' => $sendToPassengers,
            'sentBy' => $tokenResult['userId'],
            'sentAt' => $currentTime,
            'targetCount' => count($targetUsers),
            'successCount' => 0,
            'failureCount' => 0,
            'status' => 'sending'
        ];
        
        $database->getReference('broadcasts/' . $broadcastId)->set($broadcastRecord);
        
        // Collect FCM tokens
        $fcmTokens = [];
        $smsNumbers = [];
        
        foreach ($targetUsers as $userId => $userData) {
            if (!empty($userData['fcmToken'])) {
                $fcmTokens[] = $userData['fcmToken'];
            } else if (!empty($userData['contactNumber'])) {
                $smsNumbers[] = $userData['contactNumber'];
            }
            
            // Create individual notification record
            $notificationId = FirebaseConfig::generateId();
            $database->getReference('notifications/' . $notificationId)->set([
                'notificationId' => $notificationId,
                'broadcastId' => $broadcastId,
                'targetUserId' => $userId,
                'title' => $title,
                'message' => $message,
                'isUrgent' => $isUrgent,
                'sentBy' => $tokenResult['userId'],
                'sentAt' => $currentTime,
                'status' => 'pending',
                'read' => false,
                'type' => 'broadcast'
            ]);
            
            // Add to user's notifications
            $database->getReference('userNotifications/' . $userId . '/' . $notificationId)->set([
                'notificationId' => $notificationId,
                'broadcastId' => $broadcastId,
                'timestamp' => $currentTime,
                'read' => false,
                'urgent' => $isUrgent
            ]);
        }
        
        $successCount = 0;
        $failureCount = 0;
        
        // Send FCM multicast
        if (!empty($fcmTokens)) {
            try {
                $multicastMessage = [
                    'tokens' => $fcmTokens,
                    'notification' => [
                        'title' => $title,
                        'body' => $message
                    ],
                    'data' => [
                        'broadcastId' => $broadcastId,
                        'isUrgent' => $isUrgent ? 'true' : 'false',
                        'timestamp' => (string)$currentTime
                    ],
                    'android' => [
                        'priority' => $isUrgent ? 'high' : 'normal',
                        'notification' => [
                            'sound' => $isUrgent ? 'urgent_sound' : 'default'
                        ]
                    ]
                ];
                
                $response = $messaging->sendMulticast($multicastMessage);
                $successCount += $response->successes()->count();
                $failureCount += $response->failures()->count();
                
            } catch (Exception $fcmError) {
                error_log("FCM multicast error: " . $fcmError->getMessage());
                $failureCount += count($fcmTokens);
            }
        }
        
        // Send SMS to users without FCM tokens
        foreach ($smsNumbers as $phoneNumber) {
            $smsResult = sendSMSMessage($phoneNumber, $title . ': ' . $message);
            if ($smsResult['success']) {
                $successCount++;
            } else {
                $failureCount++;
            }
        }
        
        // Update broadcast record
        $database->getReference('broadcasts/' . $broadcastId)->update([
            'successCount' => $successCount,
            'failureCount' => $failureCount,
            'status' => 'completed',
            'completedAt' => time() * 1000
        ]);
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'broadcast_notification', [
            'broadcastId' => $broadcastId,
            'targetCount' => count($targetUsers),
            'successCount' => $successCount,
            'failureCount' => $failureCount
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'broadcastId' => $broadcastId,
            'targetCount' => count($targetUsers),
            'successCount' => $successCount,
            'failureCount' => $failureCount,
            'message' => 'Broadcast completed'
        ]);
        
    } catch (Exception $e) {
        error_log("Broadcast notification error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to send broadcast');
    }
}

/**
 * Generate peak hours prediction
 */
function generatePrediction($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        // Call Python prediction script
        $pythonScript = __DIR__ . '/../../prediction/peak_hours_analysis.py';
        $dataFile = __DIR__ . '/../../prediction/data/trips_data.json';
        
        // Export recent trip data for analysis
        $database = $firebase->getDatabase();
        $tripsSnapshot = $database->getReference('trips')->getSnapshot();
        
        $tripsData = [];
        if ($tripsSnapshot->exists()) {
            foreach ($tripsSnapshot->getValue() as $tripId => $tripData) {
                // Only include completed trips from last 30 days
                if ($tripData['status'] === 'completed' && 
                    $tripData['startTime'] > (time() - 30 * 24 * 3600) * 1000) {
                    $tripsData[] = [
                        'tripId' => $tripId,
                        'route' => $tripData['route'],
                        'startTime' => $tripData['startTime'],
                        'endTime' => $tripData['endTime'],
                        'duration' => $tripData['duration'],
                        'passengersCount' => $tripData['passengersCount'] ?? 0
                    ];
                }
            }
        }
        
        // Save data for Python script
        if (!file_exists(dirname($dataFile))) {
            mkdir(dirname($dataFile), 0755, true);
        }
        file_put_contents($dataFile, json_encode($tripsData));
        
        // Execute Python script
        $command = "python3 $pythonScript 2>&1";
        $output = shell_exec($command);
        
        if ($output === null) {
            FirebaseConfig::sendError('Failed to execute prediction script');
        }
        
        // Parse prediction results
        $predictionResult = json_decode($output, true);
        if (!$predictionResult || !isset($predictionResult['success'])) {
            error_log("Prediction script output: " . $output);
            FirebaseConfig::sendError('Invalid prediction script output');
        }
        
        if (!$predictionResult['success']) {
            FirebaseConfig::sendError($predictionResult['error'] ?? 'Prediction generation failed');
        }
        
        $currentTime = time() * 1000;
        $predictionId = FirebaseConfig::generateId();
        
        // Save prediction to database
        $predictionData = [
            'predictionId' => $predictionId,
            'generatedAt' => $currentTime,
            'generatedBy' => $tokenResult['userId'],
            'data' => $predictionResult['data'],
            'summary' => $predictionResult['summary'],
            'peakHours' => $predictionResult['peakHours'],
            'recommendations' => $predictionResult['recommendations'],
            'accuracy' => $predictionResult['accuracy'] ?? null,
            'dataPoints' => count($tripsData),
            'status' => 'active'
        ];
        
        $database->getReference('predictions/' . $predictionId)->set($predictionData);
        
        // Mark previous predictions as old
        $predictionsSnapshot = $database->getReference('predictions')->getSnapshot();
        if ($predictionsSnapshot->exists()) {
            foreach ($predictionsSnapshot->getValue() as $oldPredictionId => $oldPrediction) {
                if ($oldPredictionId !== $predictionId && $oldPrediction['status'] === 'active') {
                    $database->getReference('predictions/' . $oldPredictionId)->update([
                        'status' => 'superseded',
                        'supersededAt' => $currentTime
                    ]);
                }
            }
        }
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'generate_prediction', [
            'predictionId' => $predictionId,
            'dataPoints' => count($tripsData)
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'predictionId' => $predictionId,
            'data' => $predictionData,
            'message' => 'Peak hours prediction generated successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Generate prediction error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to generate prediction');
    }
}

/**
 * Send prediction notifications
 */
function sendPredictionNotifications($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $database = $firebase->getDatabase();
        $sendToDrivers = $data['sendToDrivers'] ?? false;
        $sendToPassengers = $data['sendToPassengers'] ?? false;
        
        if (!$sendToDrivers && !$sendToPassengers) {
            FirebaseConfig::sendError('Must specify target audience');
        }
        
        // Get latest prediction
        $predictionsSnapshot = $database->getReference('predictions')
            ->orderByChild('status')
            ->equalTo('active')
            ->limitToLast(1)
            ->getSnapshot();
        
        if (!$predictionsSnapshot->exists()) {
            FirebaseConfig::sendError('No active prediction found');
        }
        
        $predictionData = array_values($predictionsSnapshot->getValue())[0];
        
        // Create notification messages
        $driverTitle = "Peak Hours Alert - JeepNi";
        $driverMessage = "Peak hours prediction: " . implode(', ', $predictionData['peakHours']) . 
                        ". " . $predictionData['recommendations']['drivers'] ?? '';
        
        $passengerTitle = "Travel Advisory - JeepNi";
        $passengerMessage = "Expected busy hours: " . implode(', ', $predictionData['peakHours']) . 
                           ". " . $predictionData['recommendations']['passengers'] ?? '';
        
        $currentTime = time() * 1000;
        $results = ['drivers' => 0, 'passengers' => 0, 'failures' => 0];
        
        // Send to drivers
        if ($sendToDrivers) {
            $driversSnapshot = $database->getReference('drivers')->getSnapshot();
            if ($driversSnapshot->exists()) {
                foreach ($driversSnapshot->getValue() as $driverId => $driverData) {
                    $result = sendPredictionToUser($firebase, $driverId, $driverTitle, $driverMessage, $predictionData);
                    if ($result['success']) {
                        $results['drivers']++;
                    } else {
                        $results['failures']++;
                    }
                }
            }
        }
        
        // Send to passengers
        if ($sendToPassengers) {
            $passengersSnapshot = $database->getReference('passengers')->getSnapshot();
            if ($passengersSnapshot->exists()) {
                foreach ($passengersSnapshot->getValue() as $passengerId => $passengerData) {
                    $result = sendPredictionToUser($firebase, $passengerId, $passengerTitle, $passengerMessage, $predictionData);
                    if ($result['success']) {
                        $results['passengers']++;
                    } else {
                        $results['failures']++;
                    }
                }
            }
        }
        
        // Update prediction with notification stats
        $database->getReference('predictions/' . $predictionData['predictionId'])->update([
            'notificationsSent' => true,
            'notificationsSentAt' => $currentTime,
            'notificationStats' => $results
        ]);
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'send_prediction_notifications', $results);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'results' => $results,
            'message' => 'Prediction notifications sent successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Send prediction notifications error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to send prediction notifications');
    }
}

/**
 * Send prediction to individual user
 */
function sendPredictionToUser($firebase, $userId, $title, $message, $predictionData) {
    try {
        $database = $firebase->getDatabase();
        $messaging = $firebase->getMessaging();
        
        // Get user data
        $userSnapshot = $database->getReference('users/' . $userId)->getSnapshot();
        if (!$userSnapshot->exists()) {
            return ['success' => false, 'error' => 'User not found'];
        }
        
        $userData = $userSnapshot->getValue();
        $fcmToken = $userData['fcmToken'] ?? null;
        $phoneNumber = $userData['contactNumber'] ?? null;
        
        $currentTime = time() * 1000;
        $notificationId = FirebaseConfig::generateId();
        
        // Create notification record
        $notificationRecord = [
            'notificationId' => $notificationId,
            'targetUserId' => $userId,
            'title' => $title,
            'message' => $message,
            'type' => 'prediction',
            'predictionId' => $predictionData['predictionId'],
            'sentAt' => $currentTime,
            'status' => 'pending',
            'read' => false
        ];
        
        $database->getReference('notifications/' . $notificationId)->set($notificationRecord);
        $database->getReference('userNotifications/' . $userId . '/' . $notificationId)->set([
            'notificationId' => $notificationId,
            'timestamp' => $currentTime,
            'read' => false,
            'type' => 'prediction'
        ]);
        
        // Try FCM first
        if (!empty($fcmToken)) {
            try {
                $fcmMessage = [
                    'token' => $fcmToken,
                    'notification' => [
                        'title' => $title,
                        'body' => $message
                    ],
                    'data' => [
                        'notificationId' => $notificationId,
                        'type' => 'prediction',
                        'predictionId' => $predictionData['predictionId']
                    ]
                ];
                
                $messaging->send($fcmMessage);
                
                $database->getReference('notifications/' . $notificationId)->update([
                    'status' => 'sent_fcm',
                    'fcmSentAt' => $currentTime
                ]);
                
                return ['success' => true, 'method' => 'fcm'];
                
            } catch (Exception $fcmError) {
                // FCM failed, try SMS
                if (!empty($phoneNumber)) {
                    $smsResult = sendSMSMessage($phoneNumber, $title . ': ' . $message);
                    if ($smsResult['success']) {
                        $database->getReference('notifications/' . $notificationId)->update([
                            'status' => 'sent_sms',
                            'smsSentAt' => $currentTime
                        ]);
                        return ['success' => true, 'method' => 'sms'];
                    }
                }
            }
        } else if (!empty($phoneNumber)) {
            // No FCM token, try SMS
            $smsResult = sendSMSMessage($phoneNumber, $title . ': ' . $message);
            if ($smsResult['success']) {
                $database->getReference('notifications/' . $notificationId)->update([
                    'status' => 'sent_sms',
                    'smsSentAt' => $currentTime
                ]);
                return ['success' => true, 'method' => 'sms'];
            }
        }
        
        return ['success' => false, 'error' => 'No delivery method available'];
        
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Send SMS message
 */
function sendSMSMessage($phoneNumber, $message) {
    try {
        // Philippine SMS gateway integration
        // This is a placeholder - integrate with actual SMS provider like Semaphore, Globe, etc.
        
        // For development, log the SMS that would be sent
        error_log("SMS would be sent to $phoneNumber: $message");
        
        // Simulate SMS sending
        return [
            'success' => true,
            'messageId' => 'sms_' . uniqid(),
            'provider' => 'simulated'
        ];
        
        // Example integration with Semaphore SMS API:
        /*
        $apiKey = getenv('SEMAPHORE_API_KEY') ?: 'your-api-key';
        $senderId = 'JeepNi';
        
        $data = [
            'apikey' => $apiKey,
            'number' => $phoneNumber,
            'message' => $message,
            'sendername' => $senderId
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, 'https://semaphore.co/api/v4/messages');
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            $result = json_decode($response, true);
            return [
                'success' => true,
                'messageId' => $result['message_id'] ?? null,
                'provider' => 'semaphore'
            ];
        } else {
            throw new Exception('SMS API error: ' . $response);
        }
        */
        
    } catch (Exception $e) {
        error_log("SMS sending error: " . $e->getMessage());
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * Register FCM token for user
 */
function registerFCMToken($firebase, $data) {
    try {
        // Validate token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $userId = $tokenResult['userId'];
        $fcmToken = $data['fcmToken'] ?? '';
        
        if (empty($fcmToken)) {
            FirebaseConfig::sendError('FCM token is required');
        }
        
        // Update user's FCM token
        $database->getReference('users/' . $userId)->update([
            'fcmToken' => $fcmToken,
            'fcmTokenUpdatedAt' => time() * 1000
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'FCM token registered successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Register FCM token error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to register FCM token');
    }
}

/**
 * Get user notifications
 */
function getUserNotifications($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $userId = $_GET['userId'] ?? $tokenResult['userId'];
        
        // Users can only get their own notifications unless they're admin
        if ($userId !== $tokenResult['userId'] && !$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $userNotificationsSnapshot = $database->getReference('userNotifications/' . $userId)
            ->orderByChild('timestamp')
            ->limitToLast(50)
            ->getSnapshot();
        
        $notifications = [];
        if ($userNotificationsSnapshot->exists()) {
            foreach ($userNotificationsSnapshot->getValue() as $notificationId => $notificationRef) {
                // Get full notification data
                $notificationSnapshot = $database->getReference('notifications/' . $notificationId)->getSnapshot();
                if ($notificationSnapshot->exists()) {
                    $notificationData = $notificationSnapshot->getValue();
                    $notificationData['timestampFormatted'] = FirebaseConfig::formatTimestamp($notificationData['sentAt']);
                    $notifications[] = $notificationData;
                }
            }
        }
        
        // Sort by timestamp (newest first)
        usort($notifications, function($a, $b) {
            return $b['sentAt'] - $a['sentAt'];
        });
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'notifications' => $notifications,
            'count' => count($notifications)
        ]);
        
    } catch (Exception $e) {
        error_log("Get user notifications error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get notifications');
    }
}

/**
 * Get latest prediction
 */
function getLatestPrediction($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $predictionsSnapshot = $database->getReference('predictions')
            ->orderByChild('status')
            ->equalTo('active')
            ->limitToLast(1)
            ->getSnapshot();
        
        if (!$predictionsSnapshot->exists()) {
            FirebaseConfig::sendResponse([
                'success' => true,
                'prediction' => null,
                'message' => 'No active prediction found'
            ]);
            return;
        }
        
        $predictionData = array_values($predictionsSnapshot->getValue())[0];
        $predictionData['generatedAtFormatted'] = FirebaseConfig::formatTimestamp($predictionData['generatedAt']);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'prediction' => $predictionData
        ]);
        
    } catch (Exception $e) {
        error_log("Get latest prediction error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get prediction');
    }
}

/**
 * Mark notification as read
 */
function markNotificationAsRead($firebase, $data) {
    try {
        // Validate token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $userId = $tokenResult['userId'];
        $notificationId = $data['notificationId'] ?? '';
        
        if (empty($notificationId)) {
            FirebaseConfig::sendError('Notification ID is required');
        }
        
        // Update notification status
        $database->getReference('notifications/' . $notificationId)->update([
            'read' => true,
            'readAt' => time() * 1000
        ]);
        
        // Update user notification reference
        $database->getReference('userNotifications/' . $userId . '/' . $notificationId)->update([
            'read' => true,
            'readAt' => time() * 1000
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Notification marked as read'
        ]);
        
    } catch (Exception $e) {
        error_log("Mark notification read error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to mark notification as read');
    }
}

// Duplicate function declarations removed - functions already exist above

?>
