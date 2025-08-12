<?php
/**
 * JeepNi Simple Login System
 * Handles user authentication with Firebase and local storage integration
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Firebase integration with fallback to local storage
require_once __DIR__ . '/firebase-helper.php';

// Only allow POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

// Get JSON input
$input = file_get_contents('php://input');
$data = json_decode($input, true);

if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid JSON data']);
    exit;
}

// Validate required fields
$requiredFields = ['loginIdentifier', 'password'];
foreach ($requiredFields as $field) {
    if (empty($data[$field])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "Field '$field' is required"]);
        exit;
    }
}

try {
    // Initialize Firebase helper
    $firebaseHelper = getFirebaseHelper();
    
    // Create users directory if it doesn't exist
    $usersDir = __DIR__ . '/../data';
    if (!is_dir($usersDir)) {
        mkdir($usersDir, 0755, true);
    }
    
    $usersFile = $usersDir . '/users.json';
    $users = [];
    
    // Load existing users from local storage
    if (file_exists($usersFile)) {
        $usersJson = file_get_contents($usersFile);
        $users = json_decode($usersJson, true) ?: [];
    }
    
    $loginIdentifier = trim($data['loginIdentifier']);
    $password = $data['password'];
    $foundUser = null;
    
    // Search for user by email or contact number in local storage
    foreach ($users as $user) {
        $emailMatch = !empty($user['email']) && $user['email'] === $loginIdentifier;
        $phoneMatch = !empty($user['contactNumber']) && $user['contactNumber'] === $loginIdentifier;
        
        if ($emailMatch || $phoneMatch) {
            $foundUser = $user;
            break;
        }
    }
    
    // If not found locally and Firebase is enabled, search Firebase
    if (!$foundUser && $firebaseHelper->isEnabled()) {
        try {
            $firebaseUsers = $firebaseHelper->getDatabase()->getReference('users')->getValue() ?: [];
            
            foreach ($firebaseUsers as $userId => $user) {
                $emailMatch = !empty($user['email']) && $user['email'] === $loginIdentifier;
                $phoneMatch = !empty($user['contactNumber']) && $user['contactNumber'] === $loginIdentifier;
                
                if ($emailMatch || $phoneMatch) {
                    $foundUser = $user;
                    break;
                }
            }
        } catch (Exception $e) {
            error_log("Firebase login search error: " . $e->getMessage());
        }
    }
    
    // Check if user exists
    if (!$foundUser) {
        http_response_code(401);
        echo json_encode([
            'success' => false, 
            'error' => 'Invalid login credentials'
        ]);
        exit;
    }
    
    // Verify password
    if (!password_verify($password, $foundUser['passwordHash'])) {
        http_response_code(401);
        echo json_encode([
            'success' => false, 
            'error' => 'Invalid login credentials'
        ]);
        exit;
    }
    
    // Check if user is active
    if (!$foundUser['isActive']) {
        http_response_code(403);
        echo json_encode([
            'success' => false, 
            'error' => 'Account is deactivated. Please contact administrator.'
        ]);
        exit;
    }
    
    // Update last login time
    $foundUser['lastLogin'] = time() * 1000; // Convert to milliseconds
    
    // Update user in local storage
    for ($i = 0; $i < count($users); $i++) {
        if ($users[$i]['userId'] === $foundUser['userId']) {
            $users[$i] = $foundUser;
            break;
        }
    }
    
    file_put_contents($usersFile, json_encode($users, JSON_PRETTY_PRINT));
    
    // Update in Firebase if available
    if ($firebaseHelper->isEnabled()) {
        $firebaseHelper->saveUser($foundUser['userId'], $foundUser);
    }
    
    // Prepare user data for response (exclude sensitive information)
    $userResponse = [
        'userId' => $foundUser['userId'],
        'fullName' => $foundUser['fullName'],
        'email' => $foundUser['email'],
        'contactNumber' => $foundUser['contactNumber'],
        'role' => $foundUser['role'],
        'isVerified' => $foundUser['isVerified'],
        'isActive' => $foundUser['isActive'],
        'registrationDate' => $foundUser['registrationDate'],
        'lastLogin' => $foundUser['lastLogin'],
        'profile' => $foundUser['profile']
    ];
    
    // Add driver data if user is a driver
    if ($foundUser['role'] === 'driver' && isset($foundUser['driverData'])) {
        $userResponse['driverData'] = $foundUser['driverData'];
    }
    
    // Determine redirect URL based on role
    $redirectUrls = [
        'admin' => '/secure-admin-dashboard.html',
        'driver' => '/secure-driver-dashboard.html',
        'passenger' => '/secure-passenger-dashboard.html'
    ];
    
    $redirectUrl = $redirectUrls[$foundUser['role']] ?? '/secure-passenger-dashboard.html';
    
    // Log successful login
    error_log("Successful login: {$foundUser['role']} - {$foundUser['fullName']} ({$loginIdentifier})");
    
    // Return success response
    echo json_encode([
        'success' => true,
        'message' => 'Login successful',
        'user' => $userResponse,
        'redirectUrl' => $redirectUrl,
        'sessionToken' => base64_encode($foundUser['userId'] . ':' . time()) // Simple session token
    ]);
    
} catch (Exception $e) {
    error_log("Login error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false, 
        'error' => 'Login failed: ' . $e->getMessage()
    ]);
}
?>