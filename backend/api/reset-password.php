<?php
/**
 * JeepNi Password Reset API
 * Handles password reset functionality for admin dashboard
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Helper functions (define before use)
function generateTempPassword($length = 8) {
    $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $charactersLength = strlen($characters);
    $randomString = '';
    for ($i = 0; $i < $length; $i++) {
        $randomString .= $characters[rand(0, $charactersLength - 1)];
    }
    return $randomString;
}

function sendSMSNotification($phone, $message, $apiKey) {
    try {
        $url = 'https://api.semaphore.co/api/v4/messages';
        
        $data = [
            'apikey' => $apiKey,
            'number' => $phone,
            'message' => $message,
            'sendername' => 'JeepNi'
        ];
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode === 200) {
            $result = json_decode($response, true);
            return isset($result[0]['status']) && $result[0]['status'] === 'Queued';
        }
        
        return false;
    } catch (Exception $e) {
        error_log("SMS sending error: " . $e->getMessage());
        return false;
    }
}

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('Invalid JSON input');
    }
    
    $userId = $input['userId'] ?? null;
    
    if (!$userId) {
        throw new Exception('User ID is required');
    }
    
    // Load users from local storage
    $usersFile = __DIR__ . '/../../data/users.json';
    $users = [];
    
    if (file_exists($usersFile)) {
        $usersJson = file_get_contents($usersFile);
        $users = json_decode($usersJson, true) ?: [];
    } else {
        throw new Exception('Users file not found');
    }
    
    // Find user to reset password
    $userFound = false;
    $userEmail = '';
    $userPhone = '';
    $userName = '';
    
    foreach ($users as &$user) {
        if ($user['userId'] === $userId) {
            $userFound = true;
            $userEmail = $user['email'] ?? '';
            $userPhone = $user['contactNumber'] ?? '';
            $userName = $user['fullName'] ?? '';
            
            // Generate temporary password (8 characters: letters + numbers)
            $tempPassword = generateTempPassword();
            
            // Hash the temporary password
            $user['passwordHash'] = password_hash($tempPassword, PASSWORD_DEFAULT);
            
            // Mark user as needing password change
            $user['requirePasswordChange'] = true;
            $user['tempPasswordExpiry'] = time() + (24 * 60 * 60); // Expires in 24 hours
            $user['lastModified'] = time() * 1000; // Convert to milliseconds
            
            break;
        }
    }
    
    if (!$userFound) {
        throw new Exception('User not found');
    }
    
    // Save updated users back to file
    $result = file_put_contents($usersFile, json_encode($users, JSON_PRETTY_PRINT));
    
    if ($result === false) {
        throw new Exception('Failed to save user data');
    }
    
    // Try to notify user (if SMS or email is configured)
    $notificationSent = false;
    try {
        // If SMS is available (using Semaphore API)
        if (!empty($userPhone)) {
            $smsMessage = "JeepNi: Your password has been reset by admin. Temporary password: {$tempPassword}. Please change it on your next login.";
            
            // Check if Semaphore API key is available
            $semaphoreApiKey = $_ENV['SEMAPHORE_API_KEY'] ?? null;
            if ($semaphoreApiKey) {
                $smsResult = sendSMSNotification($userPhone, $smsMessage, $semaphoreApiKey);
                if ($smsResult) {
                    $notificationSent = true;
                }
            }
        }
    } catch (Exception $e) {
        // SMS notification failed, but password reset succeeded
        error_log("SMS notification failed for password reset: " . $e->getMessage());
    }
    
    // Log the password reset
    error_log("Password reset for user: $userId ($userName) - Temp password generated");
    
    echo json_encode([
        'success' => true,
        'message' => 'Password reset successfully',
        'tempPassword' => $tempPassword,
        'notificationSent' => $notificationSent,
        'data' => [
            'userId' => $userId,
            'userName' => $userName,
            'userEmail' => $userEmail,
            'userPhone' => $userPhone
        ]
    ]);
    
} catch (Exception $e) {
    error_log("Password reset error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'error' => $e->getMessage()
    ]);
}
?>