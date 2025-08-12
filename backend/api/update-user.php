<?php
/**
 * JeepNi Update User API
 * Handles updating user information for admin dashboard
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

try {
    // Get JSON input
    $input = json_decode(file_get_contents('php://input'), true);
    
    if (!$input) {
        throw new Exception('Invalid JSON input');
    }
    
    $userId = $input['userId'] ?? null;
    $field = $input['field'] ?? null;
    $value = trim($input['value'] ?? '');
    
    if (!$userId || !$field) {
        throw new Exception('User ID and field are required');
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
    
    // Find user to update
    $userFound = false;
    foreach ($users as &$user) {
        if ($user['userId'] === $userId) {
            $userFound = true;
            
            // Update based on field
            switch ($field) {
                case 'email':
                    $user['email'] = $value;
                    break;
                case 'contact_number':
                    $user['contactNumber'] = $value;
                    break;
                case 'driver_code':
                    if (isset($user['driverData'])) {
                        $user['driverData']['driverCode'] = $value;
                    }
                    break;
                case 'route':
                    if (isset($user['driverData'])) {
                        $user['driverData']['route'] = $value;
                    }
                    break;
                case 'jeepney_number':
                    if (isset($user['driverData'])) {
                        $user['driverData']['jeepneyNumber'] = $value;
                    }
                    break;
                default:
                    throw new Exception('Invalid field: ' . $field);
            }
            
            // Update last modified timestamp
            $user['lastLogin'] = time() * 1000; // Convert to milliseconds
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
    
    // Try to sync with Firebase (if available)
    try {
        // Firebase sync would go here - for now just log the attempt
        error_log("User update synced - User: $userId, Field: $field, Value: $value");
    } catch (Exception $e) {
        // Firebase sync failed, but local update succeeded
        error_log("Firebase sync failed for user update: " . $e->getMessage());
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'User updated successfully',
        'data' => [
            'userId' => $userId,
            'field' => $field,
            'value' => $value
        ]
    ]);
    
} catch (Exception $e) {
    error_log("Update user error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'error' => $e->getMessage()
    ]);
}
?>