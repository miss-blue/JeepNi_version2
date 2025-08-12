<?php
/**
 * User Management API for JeepNi
 * Handles user CRUD operations and management
 */

require_once '../config/firebase-admin.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

$firebase = getFirebaseAdmin();
$method = $_SERVER['REQUEST_METHOD'];
$input = json_decode(file_get_contents('php://input'), true);

try {
    switch ($method) {
        case 'GET':
            if (isset($_GET['action'])) {
                switch ($_GET['action']) {
                    case 'list':
                        getUsers($firebase, $_GET);
                        break;
                    case 'byRole':
                        getUsersByRole($firebase, $_GET);
                        break;
                    case 'drivers':
                        getDrivers($firebase);
                        break;
                    case 'passengers':
                        getPassengers($firebase);
                        break;
                    case 'stats':
                        getUserStats($firebase);
                        break;
                    default:
                        sendJSONResponse(['error' => 'Invalid action'], 400);
                }
            } else {
                sendJSONResponse(['error' => 'Action required'], 400);
            }
            break;
        
        case 'POST':
            if (isset($_GET['action'])) {
                switch ($_GET['action']) {
                    case 'create':
                        createUser($firebase, $input);
                        break;
                    case 'createDriver':
                        createDriver($firebase, $input);
                        break;
                    case 'generateDriverCode':
                        generateDriverCode($firebase, $input);
                        break;
                    default:
                        sendJSONResponse(['error' => 'Invalid action'], 400);
                }
            } else {
                sendJSONResponse(['error' => 'Action required'], 400);
            }
            break;
        
        case 'PUT':
            if (isset($_GET['action'])) {
                switch ($_GET['action']) {
                    case 'update':
                        updateUser($firebase, $input);
                        break;
                    case 'toggleStatus':
                        toggleUserStatus($firebase, $input);
                        break;
                    case 'assignRoute':
                        assignDriverRoute($firebase, $input);
                        break;
                    default:
                        sendJSONResponse(['error' => 'Invalid action'], 400);
                }
            } else {
                sendJSONResponse(['error' => 'Action required'], 400);
            }
            break;
        
        case 'DELETE':
            if (isset($_GET['action'])) {
                switch ($_GET['action']) {
                    case 'deactivate':
                        deactivateUser($firebase, $input);
                        break;
                    default:
                        sendJSONResponse(['error' => 'Invalid action'], 400);
                }
            } else {
                sendJSONResponse(['error' => 'Action required'], 400);
            }
            break;
        
        default:
            sendJSONResponse(['error' => 'Method not allowed'], 405);
    }
} catch (Exception $e) {
    handleAPIError($e, 'user management');
}

function getUsers($firebase, $params)
{
    try {
        $snapshot = $firebase->getDatabase()->getReference('users')->getSnapshot();
        $users = $snapshot->exists() ? $snapshot->getValue() : [];
        
        // Filter by active status if specified
        if (isset($params['active'])) {
            $activeFilter = filter_var($params['active'], FILTER_VALIDATE_BOOLEAN);
            $users = array_filter($users, function($user) use ($activeFilter) {
                return ($user['isActive'] ?? false) === $activeFilter;
            });
        }
        
        // Convert to array with UIDs as keys
        $result = [];
        foreach ($users as $uid => $user) {
            $result[] = array_merge($user, ['uid' => $uid]);
        }
        
        sendJSONResponse([
            'success' => true,
            'users' => $result,
            'count' => count($result)
        ]);
    } catch (Exception $e) {
        handleAPIError($e, 'get users');
    }
}

function getUsersByRole($firebase, $params)
{
    $missing = validateRequired($params, ['role']);
    if (!empty($missing)) {
        sendJSONResponse(['error' => 'Missing required fields: ' . implode(', ', $missing)], 400);
    }
    
    try {
        $users = $firebase->getUsersByRole($params['role']);
        
        // Convert to array format
        $result = [];
        foreach ($users as $uid => $user) {
            $result[] = array_merge($user, ['uid' => $uid]);
        }
        
        sendJSONResponse([
            'success' => true,
            'users' => $result,
            'role' => $params['role'],
            'count' => count($result)
        ]);
    } catch (Exception $e) {
        handleAPIError($e, 'get users by role');
    }
}

function getDrivers($firebase)
{
    try {
        $drivers = $firebase->getUsersByRole('driver');
        
        // Enhance driver data with route and vehicle info
        $result = [];
        foreach ($drivers as $uid => $driver) {
            $driverData = array_merge($driver, ['uid' => $uid]);
            
            // Get current location if available
            $locationSnapshot = $firebase->getDatabase()
                ->getReference("locations/drivers/{$uid}")
                ->getSnapshot();
            
            if ($locationSnapshot->exists()) {
                $driverData['currentLocation'] = $locationSnapshot->getValue();
            }
            
            $result[] = $driverData;
        }
        
        sendJSONResponse([
            'success' => true,
            'drivers' => $result,
            'count' => count($result)
        ]);
    } catch (Exception $e) {
        handleAPIError($e, 'get drivers');
    }
}

function getPassengers($firebase)
{
    try {
        $passengers = $firebase->getUsersByRole('passenger');
        
        // Enhance passenger data with location info
        $result = [];
        foreach ($passengers as $uid => $passenger) {
            $passengerData = array_merge($passenger, ['uid' => $uid]);
            
            // Get current location if available
            $locationSnapshot = $firebase->getDatabase()
                ->getReference("locations/passengers/{$uid}")
                ->getSnapshot();
            
            if ($locationSnapshot->exists()) {
                $passengerData['currentLocation'] = $locationSnapshot->getValue();
            }
            
            $result[] = $passengerData;
        }
        
        sendJSONResponse([
            'success' => true,
            'passengers' => $result,
            'count' => count($result)
        ]);
    } catch (Exception $e) {
        handleAPIError($e, 'get passengers');
    }
}

function getUserStats($firebase)
{
    try {
        $snapshot = $firebase->getDatabase()->getReference('users')->getSnapshot();
        $users = $snapshot->exists() ? $snapshot->getValue() : [];
        
        $stats = [
            'total' => count($users),
            'active' => 0,
            'inactive' => 0,
            'drivers' => 0,
            'passengers' => 0,
            'admins' => 0,
            'byRoute' => [
                'binloc' => 0,
                'boquig' => 0,
                'gueset' => 0,
                'longos' => 0,
                'tondaligan' => 0
            ]
        ];
        
        foreach ($users as $user) {
            // Status count
            if ($user['isActive'] ?? false) {
                $stats['active']++;
            } else {
                $stats['inactive']++;
            }
            
            // Role count
            $role = $user['role'] ?? 'unknown';
            if ($role === 'driver') {
                $stats['drivers']++;
                
                // Route count for drivers
                $route = $user['assignedRoute'] ?? null;
                if ($route && isset($stats['byRoute'][$route])) {
                    $stats['byRoute'][$route]++;
                }
            } elseif ($role === 'passenger') {
                $stats['passengers']++;
            } elseif ($role === 'admin') {
                $stats['admins']++;
            }
        }
        
        sendJSONResponse([
            'success' => true,
            'stats' => $stats
        ]);
    } catch (Exception $e) {
        handleAPIError($e, 'get user stats');
    }
}

function createUser($firebase, $input)
{
    $missing = validateRequired($input, ['email', 'fullName', 'contactNumber', 'role']);
    if (!empty($missing)) {
        sendJSONResponse(['error' => 'Missing required fields: ' . implode(', ', $missing)], 400);
    }
    
    // This would typically involve creating a Firebase Auth user first
    // For now, we'll assume the UID is provided
    if (!isset($input['uid'])) {
        sendJSONResponse(['error' => 'UID required for user creation'], 400);
    }
    
    $userData = [
        'email' => $input['email'],
        'fullName' => $input['fullName'],
        'contactNumber' => $input['contactNumber'],
        'role' => $input['role'],
        'isActive' => true,
        'createdBy' => $input['createdBy'] ?? 'admin'
    ];
    
    if ($firebase->createUserProfile($input['uid'], $userData)) {
        sendJSONResponse([
            'success' => true,
            'message' => 'User created successfully',
            'uid' => $input['uid']
        ]);
    } else {
        sendJSONResponse(['error' => 'Failed to create user'], 500);
    }
}

function createDriver($firebase, $input)
{
    $missing = validateRequired($input, ['fullName', 'email', 'contactNumber', 'assignedRoute', 'vehicleId']);
    if (!empty($missing)) {
        sendJSONResponse(['error' => 'Missing required fields: ' . implode(', ', $missing)], 400);
    }
    
    try {
        // Generate driver code
        $driverCode = generateRandomDriverCode();
        
        // Create driver code entry
        $codeData = [
            'code' => $driverCode,
            'assignedRoute' => $input['assignedRoute'],
            'vehicleId' => $input['vehicleId'],
            'fullName' => $input['fullName'],
            'email' => $input['email'],
            'contactNumber' => $input['contactNumber'],
            'createdAt' => date('c'),
            'used' => false,
            'createdBy' => $input['createdBy'] ?? 'admin'
        ];
        
        $firebase->getDatabase()
            ->getReference("driverCodes/{$driverCode}")
            ->set($codeData);
        
        sendJSONResponse([
            'success' => true,
            'message' => 'Driver code generated successfully',
            'driverCode' => $driverCode,
            'driverData' => $codeData
        ]);
    } catch (Exception $e) {
        handleAPIError($e, 'create driver');
    }
}

function generateDriverCode($firebase, $input)
{
    try {
        $driverCode = generateRandomDriverCode();
        
        $codeData = [
            'code' => $driverCode,
            'createdAt' => date('c'),
            'used' => false,
            'createdBy' => $input['createdBy'] ?? 'admin'
        ];
        
        // Add optional data
        $optionalFields = ['assignedRoute', 'vehicleId', 'fullName', 'email', 'contactNumber'];
        foreach ($optionalFields as $field) {
            if (isset($input[$field])) {
                $codeData[$field] = $input[$field];
            }
        }
        
        $firebase->getDatabase()
            ->getReference("driverCodes/{$driverCode}")
            ->set($codeData);
        
        sendJSONResponse([
            'success' => true,
            'driverCode' => $driverCode,
            'data' => $codeData
        ]);
    } catch (Exception $e) {
        handleAPIError($e, 'generate driver code');
    }
}

function updateUser($firebase, $input)
{
    $missing = validateRequired($input, ['uid']);
    if (!empty($missing)) {
        sendJSONResponse(['error' => 'Missing required fields: ' . implode(', ', $missing)], 400);
    }
    
    try {
        $allowedFields = [
            'fullName', 'contactNumber', 'assignedRoute', 'vehicleId', 
            'isActive', 'role'
        ];
        
        $updateData = [];
        foreach ($allowedFields as $field) {
            if (isset($input[$field])) {
                $updateData[$field] = $input[$field];
            }
        }
        
        if (empty($updateData)) {
            sendJSONResponse(['error' => 'No valid fields to update'], 400);
        }
        
        $updateData['updatedAt'] = date('c');
        $updateData['updatedBy'] = $input['updatedBy'] ?? 'admin';
        
        $firebase->getDatabase()
            ->getReference("users/{$input['uid']}")
            ->update($updateData);
        
        sendJSONResponse([
            'success' => true,
            'message' => 'User updated successfully'
        ]);
    } catch (Exception $e) {
        handleAPIError($e, 'update user');
    }
}

function toggleUserStatus($firebase, $input)
{
    $missing = validateRequired($input, ['uid', 'isActive']);
    if (!empty($missing)) {
        sendJSONResponse(['error' => 'Missing required fields: ' . implode(', ', $missing)], 400);
    }
    
    try {
        $isActive = filter_var($input['isActive'], FILTER_VALIDATE_BOOLEAN);
        
        $firebase->getDatabase()
            ->getReference("users/{$input['uid']}")
            ->update([
                'isActive' => $isActive,
                'statusChangedAt' => date('c'),
                'statusChangedBy' => $input['changedBy'] ?? 'admin'
            ]);
        
        sendJSONResponse([
            'success' => true,
            'message' => 'User status updated successfully',
            'newStatus' => $isActive ? 'active' : 'inactive'
        ]);
    } catch (Exception $e) {
        handleAPIError($e, 'toggle user status');
    }
}

function assignDriverRoute($firebase, $input)
{
    $missing = validateRequired($input, ['uid', 'assignedRoute']);
    if (!empty($missing)) {
        sendJSONResponse(['error' => 'Missing required fields: ' . implode(', ', $missing)], 400);
    }
    
    // Validate route
    $validRoutes = ['binloc', 'boquig', 'gueset', 'longos', 'tondaligan'];
    if (!in_array($input['assignedRoute'], $validRoutes)) {
        sendJSONResponse(['error' => 'Invalid route specified'], 400);
    }
    
    try {
        $updateData = [
            'assignedRoute' => $input['assignedRoute'],
            'routeAssignedAt' => date('c'),
            'routeAssignedBy' => $input['assignedBy'] ?? 'admin'
        ];
        
        if (isset($input['vehicleId'])) {
            $updateData['vehicleId'] = $input['vehicleId'];
        }
        
        $firebase->getDatabase()
            ->getReference("users/{$input['uid']}")
            ->update($updateData);
        
        sendJSONResponse([
            'success' => true,
            'message' => 'Route assigned successfully',
            'route' => $input['assignedRoute']
        ]);
    } catch (Exception $e) {
        handleAPIError($e, 'assign driver route');
    }
}

function deactivateUser($firebase, $input)
{
    $missing = validateRequired($input, ['uid']);
    if (!empty($missing)) {
        sendJSONResponse(['error' => 'Missing required fields: ' . implode(', ', $missing)], 400);
    }
    
    try {
        $firebase->getDatabase()
            ->getReference("users/{$input['uid']}")
            ->update([
                'isActive' => false,
                'deactivatedAt' => date('c'),
                'deactivatedBy' => $input['deactivatedBy'] ?? 'admin',
                'deactivationReason' => $input['reason'] ?? 'No reason provided'
            ]);
        
        // Also remove any active location tracking
        $firebase->getDatabase()
            ->getReference("locations/drivers/{$input['uid']}")
            ->remove();
        
        $firebase->getDatabase()
            ->getReference("locations/passengers/{$input['uid']}")
            ->remove();
        
        sendJSONResponse([
            'success' => true,
            'message' => 'User deactivated successfully'
        ]);
    } catch (Exception $e) {
        handleAPIError($e, 'deactivate user');
    }
}

function generateRandomDriverCode()
{
    $timestamp = base_convert(time(), 10, 36);
    $random = base_convert(mt_rand(1000, 9999), 10, 36);
    return strtoupper("DRV-{$timestamp}-{$random}");
}
?>
