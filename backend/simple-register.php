<?php
/**
 * JeepNi Simple Registration System
 * Handles user registration with Firebase and local JSON storage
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

// Validate required fields (email is optional, role is auto-determined)
$requiredFields = ['fullName', 'password', 'contactNumber'];
foreach ($requiredFields as $field) {
    if (empty($data[$field])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => "Field '$field' is required"]);
        exit;
    }
}

// Determine role based on driver code
$role = 'passenger'; // Default
$driverInfo = null;

if (!empty($data['driverCode'])) {
    // Validate driver code
    $validDriverCodes = [
        'DRIVER001' => ['name' => 'Juan Dela Cruz', 'route' => 'binloc'],
        'DRIVER002' => ['name' => 'Maria Santos', 'route' => 'boquig'], 
        'DRIVER003' => ['name' => 'Pedro Garcia', 'route' => 'gueset'],
        'BIN001' => ['name' => 'Rodrigo Santos', 'route' => 'binloc'],
        'BOQ001' => ['name' => 'Elena Cruz', 'route' => 'boquig'],
        'GUE001' => ['name' => 'Miguel Torres', 'route' => 'gueset'],
        'LON001' => ['name' => 'Rosa Mendoza', 'route' => 'longos'],
        'TON001' => ['name' => 'Jose Rivera', 'route' => 'tondaligan']
    ];
    
    if (isset($validDriverCodes[$data['driverCode']])) {
        $role = 'driver';
        $driverInfo = $validDriverCodes[$data['driverCode']];
    } else {
        // Invalid driver code - reset registration
        http_response_code(400);
        echo json_encode(['success' => false, 'error' => 'Invalid driver code. Please check with admin or leave empty to register as passenger.', 'reset' => true]);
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
    
    // Load existing users
    $users = [];
    if (file_exists($usersFile)) {
        $usersJson = file_get_contents($usersFile);
        $users = json_decode($usersJson, true) ?: [];
    }
    
    // Check if email already exists (only if email provided) - check both local and Firebase
    if (!empty($data['email'])) {
        // Check local users
        foreach ($users as $user) {
            if ($user['email'] === $data['email']) {
                http_response_code(409);
                echo json_encode(['success' => false, 'error' => 'Email already registered']);
                exit;
            }
        }
        
        // Check Firebase users if available
        if ($firebaseHelper->isEnabled() && $firebaseHelper->checkUserExists($data['email'])) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'Email already registered in Firebase']);
            exit;
        }
    }
    
    // Check if contact number already exists in local storage
    foreach ($users as $user) {
        if (isset($user['contactNumber']) && $user['contactNumber'] === $data['contactNumber']) {
            http_response_code(409);
            echo json_encode(['success' => false, 'error' => 'Contact number already registered']);
            exit;
        }
    }
    
    // Check Firebase for contact number if available
    if ($firebaseHelper->isEnabled() && $firebaseHelper->checkUserExists(null, $data['contactNumber'])) {
        http_response_code(409);
        echo json_encode(['success' => false, 'error' => 'Contact number already registered in Firebase']);
        exit;
    }
    
    // Generate unique user ID
    $timestamp = time();
    $rolePrefix = ($role === 'driver') ? 'DRV' : 'PSG';
    $randomNum = rand(1000, 9999);
    $userId = $rolePrefix . '_' . $timestamp . '_' . $randomNum;
    
    // Create user object
    $newUser = [
        'userId' => $userId,
        'fullName' => $data['fullName'],
        'email' => $data['email'] ?: null,
        'contactNumber' => $data['contactNumber'],
        'role' => $role,
        'passwordHash' => password_hash($data['password'], PASSWORD_DEFAULT),
        'isVerified' => true,
        'isActive' => true,
        'registrationDate' => $timestamp * 1000,
        'lastLogin' => null,
        'profile' => [
            'avatar' => null,
            'preferences' => [
                'notifications' => true,
                'language' => 'en',
                'theme' => 'light'
            ]
        ]
    ];
    
    // Add driver-specific data if applicable
    if ($role === 'driver' && $driverInfo) {
        $newUser['driverData'] = [
            'driverCode' => $data['driverCode'],
            'route' => $driverInfo['route'],
            'jeepneyNumber' => $data['driverCode'],
            'licenseNumber' => '',
            'status' => 'offline',
            'isAvailable' => false,
            'capacity' => [
                'current' => 0,
                'maximum' => 20
            ],
            'vehicle' => [
                'plateNumber' => $data['driverCode'],
                'model' => 'Jeepney',
                'route' => $driverInfo['route'],
                'capacity' => 20
            ]
        ];
    }
    
    // Save to Firebase if available
    if ($firebaseHelper->isEnabled()) {
        $firebaseHelper->saveUser($userId, $newUser);
    }
    
    // Always save to local file as backup
    $users[] = $newUser;
    $result = file_put_contents($usersFile, json_encode($users, JSON_PRETTY_PRINT));
    
    if ($result === false) {
        error_log('Warning: Failed to save user data to local file, but Firebase save successful');
    }
    
    // Return success response (don't include password hash)
    unset($newUser['passwordHash']);
    
    // Determine redirect URL based on role
    $redirectUrl = '/login.html';
    if ($role === 'driver') {
        $redirectUrl = '/secure-driver-dashboard.html';
    } else {
        $redirectUrl = '/secure-passenger-dashboard.html';  
    }
    
    echo json_encode([
        'success' => true,
        'message' => 'Registration successful',
        'user' => $newUser,
        'redirectUrl' => $redirectUrl
    ]);
    
} catch (Exception $e) {
    error_log('Registration error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Registration failed: ' . $e->getMessage()
    ]);
}
?>