<?php
/**
 * JeepNi Authentication API
 * Handles user authentication, registration, and user management
 */

require_once __DIR__ . '/../config/firebase-admin.php';

header('Content-Type: application/json');

try {
    $firebase = FirebaseConfig::getInstance();
    $database = $firebase->getDatabase();
    $auth = $firebase->getAuth();
    
    $method = $_SERVER['REQUEST_METHOD'];
    $data = FirebaseConfig::getRequestData();
    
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
    error_log("Auth API error: " . $e->getMessage());
    FirebaseConfig::sendError('Internal server error: ' . $e->getMessage(), 500);
}

function handlePostRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'validate_driver_code':
            validateDriverCode($firebase, $data);
            break;
        case 'create_driver_code':
            createDriverCode($firebase, $data);
            break;
        case 'verify_user':
            verifyUser($firebase, $data);
            break;
        case 'update_user_status':
            updateUserStatus($firebase, $data);
            break;
        case 'get_user_data':
            getUserData($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handleGetRequest($firebase) {
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_all_users':
            getAllUsers($firebase);
            break;
        case 'get_drivers':
            getDrivers($firebase);
            break;
        case 'get_passengers':
            getPassengers($firebase);
            break;
        case 'get_user_stats':
            getUserStats($firebase);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handlePutRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'update_profile':
            updateProfile($firebase, $data);
            break;
        case 'change_password':
            changePassword($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handleDeleteRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'delete_user':
            deleteUser($firebase, $data);
            break;
        case 'deactivate_driver_code':
            deactivateDriverCode($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

/**
 * Validate driver code
 */
function validateDriverCode($firebase, $data) {
    try {
        $driverCode = $data['driverCode'] ?? '';
        
        if (empty($driverCode)) {
            FirebaseConfig::sendError('Driver code is required');
        }
        
        $database = $firebase->getDatabase();
        $codeRef = $database->getReference('driverCodes/' . $driverCode);
        $codeSnapshot = $codeRef->getSnapshot();
        
        if (!$codeSnapshot->exists()) {
            FirebaseConfig::sendResponse([
                'success' => false,
                'valid' => false,
                'message' => 'Driver code does not exist'
            ]);
            return;
        }
        
        $codeData = $codeSnapshot->getValue();
        
        $isValid = $codeData['isActive'] && !$codeData['used'];
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'valid' => $isValid,
            'message' => $isValid ? 'Valid driver code' : 'Driver code is inactive or already used'
        ]);
        
    } catch (Exception $e) {
        error_log("Driver code validation error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to validate driver code');
    }
}

/**
 * Create new driver code (Admin only)
 */
function createDriverCode($firebase, $data) {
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
        $code = strtoupper(FirebaseConfig::generateId());
        
        $codeData = [
            'code' => $code,
            'isActive' => true,
            'used' => false,
            'createdAt' => time() * 1000,
            'createdBy' => $tokenResult['userId'],
            'assignedTo' => $data['assignedTo'] ?? null
        ];
        
        $database->getReference('driverCodes/' . $code)->set($codeData);
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'create_driver_code', [
            'code' => $code,
            'assignedTo' => $data['assignedTo'] ?? null
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'driverCode' => $code,
            'message' => 'Driver code created successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Create driver code error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to create driver code');
    }
}

/**
 * Verify user account
 */
function verifyUser($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $userId = $data['userId'] ?? '';
        if (empty($userId)) {
            FirebaseConfig::sendError('User ID is required');
        }
        
        $database = $firebase->getDatabase();
        
        // Update user verification status
        $updates = [
            'users/' . $userId . '/isVerified' => true,
            'users/' . $userId . '/verifiedAt' => time() * 1000,
            'users/' . $userId . '/verifiedBy' => $tokenResult['userId']
        ];
        
        // Check if user is a driver and update driver record
        $userRef = $database->getReference('users/' . $userId);
        $userSnapshot = $userRef->getSnapshot();
        
        if ($userSnapshot->exists()) {
            $userData = $userSnapshot->getValue();
            if ($userData['role'] === 'driver') {
                $updates['drivers/' . $userId . '/isVerified'] = true;
                $updates['drivers/' . $userId . '/verifiedAt'] = time() * 1000;
            }
        }
        
        $database->getReference()->update($updates);
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'verify_user', ['userId' => $userId]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'User verified successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Verify user error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to verify user');
    }
}

/**
 * Update user status
 */
function updateUserStatus($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $userId = $data['userId'] ?? '';
        $status = $data['status'] ?? '';
        
        if (empty($userId) || empty($status)) {
            FirebaseConfig::sendError('User ID and status are required');
        }
        
        $validStatuses = ['active', 'inactive', 'suspended'];
        if (!in_array($status, $validStatuses)) {
            FirebaseConfig::sendError('Invalid status value');
        }
        
        $database = $firebase->getDatabase();
        
        $updates = [
            'users/' . $userId . '/status' => $status,
            'users/' . $userId . '/statusUpdatedAt' => time() * 1000,
            'users/' . $userId . '/statusUpdatedBy' => $tokenResult['userId']
        ];
        
        $database->getReference()->update($updates);
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'update_user_status', [
            'userId' => $userId,
            'status' => $status
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'User status updated successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Update user status error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to update user status');
    }
}

/**
 * Get user data
 */
function getUserData($firebase, $data) {
    try {
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $userId = $data['userId'] ?? $tokenResult['userId'];
        
        // Users can only access their own data unless they're admin
        if ($userId !== $tokenResult['userId'] && !$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $database = $firebase->getDatabase();
        $userRef = $database->getReference('users/' . $userId);
        $userSnapshot = $userRef->getSnapshot();
        
        if (!$userSnapshot->exists()) {
            FirebaseConfig::sendError('User not found', 404);
        }
        
        $userData = $userSnapshot->getValue();
        
        // Remove sensitive information
        unset($userData['driverCode']);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'userData' => $userData
        ]);
        
    } catch (Exception $e) {
        error_log("Get user data error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get user data');
    }
}

/**
 * Get all users (Admin only)
 */
function getAllUsers($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $database = $firebase->getDatabase();
        $usersRef = $database->getReference('users');
        $usersSnapshot = $usersRef->orderByChild('createdAt')->getSnapshot();
        
        $users = [];
        if ($usersSnapshot->exists()) {
            foreach ($usersSnapshot->getValue() as $userId => $userData) {
                // Remove sensitive information
                unset($userData['driverCode']);
                $userData['userId'] = $userId;
                $users[] = $userData;
            }
        }
        
        // Reverse to show newest first
        $users = array_reverse($users);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'users' => $users,
            'count' => count($users)
        ]);
        
    } catch (Exception $e) {
        error_log("Get all users error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get users data');
    }
}

/**
 * Get drivers (Admin only)
 */
function getDrivers($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $database = $firebase->getDatabase();
        $driversRef = $database->getReference('drivers');
        $driversSnapshot = $driversRef->orderByChild('createdAt')->getSnapshot();
        
        $drivers = [];
        if ($driversSnapshot->exists()) {
            foreach ($driversSnapshot->getValue() as $driverId => $driverData) {
                $driverData['userId'] = $driverId;
                $drivers[] = $driverData;
            }
        }
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'drivers' => array_reverse($drivers),
            'count' => count($drivers)
        ]);
        
    } catch (Exception $e) {
        error_log("Get drivers error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get drivers data');
    }
}

/**
 * Get passengers (Admin only)
 */
function getPassengers($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $database = $firebase->getDatabase();
        $passengersRef = $database->getReference('passengers');
        $passengersSnapshot = $passengersRef->orderByChild('createdAt')->getSnapshot();
        
        $passengers = [];
        if ($passengersSnapshot->exists()) {
            foreach ($passengersSnapshot->getValue() as $passengerId => $passengerData) {
                $passengerData['userId'] = $passengerId;
                $passengers[] = $passengerData;
            }
        }
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'passengers' => array_reverse($passengers),
            'count' => count($passengers)
        ]);
        
    } catch (Exception $e) {
        error_log("Get passengers error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get passengers data');
    }
}

/**
 * Get user statistics
 */
function getUserStats($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $database = $firebase->getDatabase();
        
        // Get user counts
        $usersSnapshot = $database->getReference('users')->getSnapshot();
        $driversSnapshot = $database->getReference('drivers')->getSnapshot();
        $passengersSnapshot = $database->getReference('passengers')->getSnapshot();
        
        $totalUsers = $usersSnapshot->exists() ? count($usersSnapshot->getValue()) : 0;
        $totalDrivers = $driversSnapshot->exists() ? count($driversSnapshot->getValue()) : 0;
        $totalPassengers = $passengersSnapshot->exists() ? count($passengersSnapshot->getValue()) : 0;
        
        // Get online users
        $onlineUsers = 0;
        $onlineDrivers = 0;
        $onlinePassengers = 0;
        
        if ($usersSnapshot->exists()) {
            foreach ($usersSnapshot->getValue() as $userData) {
                if ($userData['isOnline'] ?? false) {
                    $onlineUsers++;
                    if ($userData['role'] === 'driver') {
                        $onlineDrivers++;
                    } elseif ($userData['role'] === 'passenger') {
                        $onlinePassengers++;
                    }
                }
            }
        }
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'stats' => [
                'totalUsers' => $totalUsers,
                'totalDrivers' => $totalDrivers,
                'totalPassengers' => $totalPassengers,
                'onlineUsers' => $onlineUsers,
                'onlineDrivers' => $onlineDrivers,
                'onlinePassengers' => $onlinePassengers
            ]
        ]);
        
    } catch (Exception $e) {
        error_log("Get user stats error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get user statistics');
    }
}

/**
 * Update user profile
 */
function updateProfile($firebase, $data) {
    try {
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $userId = $tokenResult['userId'];
        $updates = [];
        
        // Validate and prepare updates
        if (isset($data['fullName']) && !empty($data['fullName'])) {
            $updates['fullName'] = $data['fullName'];
        }
        
        if (isset($data['contactNumber']) && !empty($data['contactNumber'])) {
            if (!FirebaseConfig::validatePhoneNumber($data['contactNumber'])) {
                FirebaseConfig::sendError('Invalid phone number format');
            }
            $updates['contactNumber'] = $data['contactNumber'];
        }
        
        if (empty($updates)) {
            FirebaseConfig::sendError('No valid data to update');
        }
        
        $updates['updatedAt'] = time() * 1000;
        
        $database = $firebase->getDatabase();
        $database->getReference('users/' . $userId)->update($updates);
        
        // Log activity
        $firebase->logActivity($userId, 'update_profile', $updates);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Profile updated successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Update profile error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to update profile');
    }
}

/**
 * Deactivate driver code
 */
function deactivateDriverCode($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $driverCode = $data['driverCode'] ?? '';
        if (empty($driverCode)) {
            FirebaseConfig::sendError('Driver code is required');
        }
        
        $database = $firebase->getDatabase();
        $codeRef = $database->getReference('driverCodes/' . $driverCode);
        
        $updates = [
            'isActive' => false,
            'deactivatedAt' => time() * 1000,
            'deactivatedBy' => $tokenResult['userId']
        ];
        
        $codeRef->update($updates);
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'deactivate_driver_code', [
            'code' => $driverCode
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Driver code deactivated successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Deactivate driver code error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to deactivate driver code');
    }
}

?>
