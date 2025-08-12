<?php
/**
 * JeepNi Location Tracking API
 * Handles real-time location updates and tracking
 */

require_once __DIR__ . '/../config/firebase-admin.php';

header('Content-Type: application/json');

try {
    $firebase = FirebaseConfig::getInstance();
    $database = $firebase->getDatabase();
    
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
    error_log("Location API error: " . $e->getMessage());
    FirebaseConfig::sendError('Internal server error: ' . $e->getMessage(), 500);
}

function handlePostRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'update_location':
            updateLocation($firebase, $data);
            break;
        case 'batch_update_locations':
            batchUpdateLocations($firebase, $data);
            break;
        case 'start_location_tracking':
            startLocationTracking($firebase, $data);
            break;
        case 'stop_location_tracking':
            stopLocationTracking($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handleGetRequest($firebase) {
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_locations':
            getLocations($firebase);
            break;
        case 'get_nearby_locations':
            getNearbyLocations($firebase);
            break;
        case 'get_driver_locations':
            getDriverLocations($firebase);
            break;
        case 'get_passenger_locations':
            getPassengerLocations($firebase);
            break;
        case 'get_route_locations':
            getRouteLocations($firebase);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handlePutRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'update_jeepney_status':
            updateJeepneyStatus($firebase, $data);
            break;
        case 'update_location_preferences':
            updateLocationPreferences($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handleDeleteRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'clear_location':
            clearLocation($firebase, $data);
            break;
        case 'cleanup_old_locations':
            cleanupOldLocations($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

/**
 * Update user location
 */
function updateLocation($firebase, $data) {
    try {
        // Validate token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $userId = $tokenResult['userId'];
        
        // Get user data to determine type
        $userSnapshot = $database->getReference('users/' . $userId)->getSnapshot();
        if (!$userSnapshot->exists()) {
            FirebaseConfig::sendError('User not found');
        }
        
        $userData = $userSnapshot->getValue();
        $userType = $userData['role'];
        
        // Validate location data
        $latitude = floatval($data['latitude'] ?? 0);
        $longitude = floatval($data['longitude'] ?? 0);
        $accuracy = floatval($data['accuracy'] ?? 0);
        
        if ($latitude === 0.0 || $longitude === 0.0) {
            FirebaseConfig::sendError('Invalid coordinates');
        }
        
        // Validate coordinates are within reasonable bounds for Philippines
        if ($latitude < 4.0 || $latitude > 21.0 || $longitude < 116.0 || $longitude > 127.0) {
            FirebaseConfig::sendError('Coordinates outside Philippines bounds');
        }
        
        $currentTime = time() * 1000;
        
        // Create location data
        $locationData = [
            'userId' => $userId,
            'userName' => $userData['fullName'],
            'userType' => $userType,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => $accuracy,
            'timestamp' => $currentTime,
            'lastUpdated' => $currentTime
        ];
        
        // Add driver-specific data
        if ($userType === 'driver') {
            $driverSnapshot = $database->getReference('drivers/' . $userId)->getSnapshot();
            if ($driverSnapshot->exists()) {
                $driverData = $driverSnapshot->getValue();
                
                $locationData['route'] = $data['route'] ?? $driverData['currentRoute'] ?? null;
                $locationData['jeepneyNumber'] = $data['jeepneyNumber'] ?? $driverData['jeepneyNumber'] ?? null;
                $locationData['status'] = $data['status'] ?? 'available';
                $locationData['isOnDuty'] = $driverData['isOnDuty'] ?? false;
                $locationData['currentTripId'] = $driverData['currentTripId'] ?? null;
                $locationData['passengersCount'] = intval($data['passengersCount'] ?? 0);
                $locationData['maxCapacity'] = intval($data['maxCapacity'] ?? 20);
            }
        }
        
        // Add passenger-specific data
        if ($userType === 'passenger') {
            $locationData['isWaiting'] = $data['isWaiting'] ?? false;
            $locationData['preferredRoute'] = $data['preferredRoute'] ?? null;
        }
        
        // Save location
        $database->getReference('locations/' . $userId)->set($locationData);
        
        // Update user's last active time
        $database->getReference('users/' . $userId)->update([
            'lastActive' => $currentTime,
            'isOnline' => true
        ]);
        
        // If this is a driver on a trip, update trip location
        if ($userType === 'driver' && !empty($locationData['currentTripId'])) {
            $database->getReference('trips/' . $locationData['currentTripId'])->update([
                'currentLocation' => [
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'timestamp' => $currentTime
                ],
                'updatedAt' => $currentTime
            ]);
        }
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Location updated successfully',
            'locationData' => $locationData
        ]);
        
    } catch (Exception $e) {
        error_log("Update location error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to update location');
    }
}

/**
 * Batch update multiple locations
 */
function batchUpdateLocations($firebase, $data) {
    try {
        // Validate admin token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        $locations = $data['locations'] ?? [];
        if (empty($locations)) {
            FirebaseConfig::sendError('No locations provided');
        }
        
        $database = $firebase->getDatabase();
        $updates = [];
        $currentTime = time() * 1000;
        
        foreach ($locations as $location) {
            $userId = $location['userId'];
            $updates['locations/' . $userId] = array_merge($location, [
                'timestamp' => $currentTime,
                'lastUpdated' => $currentTime
            ]);
        }
        
        $database->getReference()->update($updates);
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'batch_update_locations', [
            'count' => count($locations)
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Batch location update completed',
            'updated' => count($locations)
        ]);
        
    } catch (Exception $e) {
        error_log("Batch update locations error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to update locations');
    }
}

/**
 * Get all locations
 */
function getLocations($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $locationsSnapshot = $database->getReference('locations')->getSnapshot();
        
        $locations = [];
        $currentTime = time() * 1000;
        $staleThreshold = 5 * 60 * 1000; // 5 minutes
        
        if ($locationsSnapshot->exists()) {
            foreach ($locationsSnapshot->getValue() as $userId => $locationData) {
                // Filter out stale locations
                if (($currentTime - $locationData['timestamp']) > $staleThreshold) {
                    continue;
                }
                
                // Add formatted timestamp
                $locationData['timestampFormatted'] = FirebaseConfig::formatTimestamp($locationData['timestamp']);
                $locationData['isStale'] = false;
                
                $locations[$userId] = $locationData;
            }
        }
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'locations' => $locations,
            'count' => count($locations),
            'timestamp' => $currentTime
        ]);
        
    } catch (Exception $e) {
        error_log("Get locations error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get locations');
    }
}

/**
 * Get nearby locations
 */
function getNearbyLocations($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $userLat = floatval($_GET['latitude'] ?? 0);
        $userLon = floatval($_GET['longitude'] ?? 0);
        $radius = floatval($_GET['radius'] ?? 5); // Default 5km radius
        $userType = $_GET['userType'] ?? ''; // Filter by user type
        
        if ($userLat === 0.0 || $userLon === 0.0) {
            FirebaseConfig::sendError('User coordinates required');
        }
        
        $database = $firebase->getDatabase();
        $locationsSnapshot = $database->getReference('locations')->getSnapshot();
        
        $nearbyLocations = [];
        $currentTime = time() * 1000;
        $staleThreshold = 5 * 60 * 1000; // 5 minutes
        
        if ($locationsSnapshot->exists()) {
            foreach ($locationsSnapshot->getValue() as $userId => $locationData) {
                // Skip stale locations
                if (($currentTime - $locationData['timestamp']) > $staleThreshold) {
                    continue;
                }
                
                // Filter by user type if specified
                if (!empty($userType) && $locationData['userType'] !== $userType) {
                    continue;
                }
                
                // Calculate distance
                $distance = FirebaseConfig::calculateDistance(
                    $userLat, $userLon,
                    $locationData['latitude'], $locationData['longitude']
                );
                
                // Check if within radius
                if ($distance <= $radius) {
                    $locationData['distance'] = round($distance, 2);
                    $locationData['timestampFormatted'] = FirebaseConfig::formatTimestamp($locationData['timestamp']);
                    $nearbyLocations[$userId] = $locationData;
                }
            }
        }
        
        // Sort by distance
        uasort($nearbyLocations, function($a, $b) {
            return $a['distance'] <=> $b['distance'];
        });
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'nearbyLocations' => $nearbyLocations,
            'count' => count($nearbyLocations),
            'searchRadius' => $radius,
            'userLocation' => [
                'latitude' => $userLat,
                'longitude' => $userLon
            ]
        ]);
        
    } catch (Exception $e) {
        error_log("Get nearby locations error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get nearby locations');
    }
}

/**
 * Get driver locations only
 */
function getDriverLocations($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $locationsSnapshot = $database->getReference('locations')->getSnapshot();
        
        $driverLocations = [];
        $currentTime = time() * 1000;
        $staleThreshold = 5 * 60 * 1000; // 5 minutes
        
        if ($locationsSnapshot->exists()) {
            foreach ($locationsSnapshot->getValue() as $userId => $locationData) {
                // Only include drivers
                if ($locationData['userType'] !== 'driver') {
                    continue;
                }
                
                // Skip stale locations
                if (($currentTime - $locationData['timestamp']) > $staleThreshold) {
                    continue;
                }
                
                $locationData['timestampFormatted'] = FirebaseConfig::formatTimestamp($locationData['timestamp']);
                $driverLocations[$userId] = $locationData;
            }
        }
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'driverLocations' => $driverLocations,
            'count' => count($driverLocations)
        ]);
        
    } catch (Exception $e) {
        error_log("Get driver locations error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get driver locations');
    }
}

/**
 * Get locations by route
 */
function getRouteLocations($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $route = $_GET['route'] ?? '';
        if (empty($route)) {
            FirebaseConfig::sendError('Route parameter is required');
        }
        
        $database = $firebase->getDatabase();
        $locationsSnapshot = $database->getReference('locations')->getSnapshot();
        
        $routeLocations = [];
        $currentTime = time() * 1000;
        $staleThreshold = 5 * 60 * 1000; // 5 minutes
        
        if ($locationsSnapshot->exists()) {
            foreach ($locationsSnapshot->getValue() as $userId => $locationData) {
                // Skip stale locations
                if (($currentTime - $locationData['timestamp']) > $staleThreshold) {
                    continue;
                }
                
                // Filter by route
                if (!empty($locationData['route']) && $locationData['route'] === $route) {
                    $locationData['timestampFormatted'] = FirebaseConfig::formatTimestamp($locationData['timestamp']);
                    $routeLocations[$userId] = $locationData;
                }
            }
        }
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'routeLocations' => $routeLocations,
            'route' => $route,
            'count' => count($routeLocations)
        ]);
        
    } catch (Exception $e) {
        error_log("Get route locations error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get route locations');
    }
}

/**
 * Update jeepney status
 */
function updateJeepneyStatus($firebase, $data) {
    try {
        // Validate driver token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'driver')) {
            FirebaseConfig::sendError('Only drivers can update jeepney status', 403);
        }
        
        $database = $firebase->getDatabase();
        $userId = $tokenResult['userId'];
        $status = $data['status'] ?? '';
        $passengersCount = intval($data['passengersCount'] ?? 0);
        
        $validStatuses = ['available', 'full', 'offline'];
        if (!in_array($status, $validStatuses)) {
            FirebaseConfig::sendError('Invalid status value');
        }
        
        $currentTime = time() * 1000;
        
        // Update location record
        $locationRef = $database->getReference('locations/' . $userId);
        $locationSnapshot = $locationRef->getSnapshot();
        
        if ($locationSnapshot->exists()) {
            $locationRef->update([
                'status' => $status,
                'passengersCount' => $passengersCount,
                'lastUpdated' => $currentTime
            ]);
        }
        
        // Update driver record
        $database->getReference('drivers/' . $userId)->update([
            'currentStatus' => $status,
            'lastStatusUpdate' => $currentTime,
            'updatedAt' => $currentTime
        ]);
        
        // Log activity
        $firebase->logActivity($userId, 'update_jeepney_status', [
            'status' => $status,
            'passengersCount' => $passengersCount
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Jeepney status updated successfully',
            'status' => $status,
            'passengersCount' => $passengersCount
        ]);
        
    } catch (Exception $e) {
        error_log("Update jeepney status error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to update jeepney status');
    }
}

/**
 * Clear user location
 */
function clearLocation($firebase, $data) {
    try {
        // Validate token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $userId = $data['userId'] ?? $tokenResult['userId'];
        
        // Users can only clear their own location unless they're admin
        if ($userId !== $tokenResult['userId'] && !$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Insufficient permissions', 403);
        }
        
        // Remove location record
        $database->getReference('locations/' . $userId)->remove();
        
        // Update user online status
        $database->getReference('users/' . $userId)->update([
            'isOnline' => false,
            'lastActive' => time() * 1000
        ]);
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'clear_location', [
            'clearedUserId' => $userId
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Location cleared successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Clear location error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to clear location');
    }
}

/**
 * Cleanup old locations
 */
function cleanupOldLocations($firebase, $data) {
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
        $maxAge = intval($data['maxAge'] ?? 24) * 60 * 60 * 1000; // Default 24 hours in milliseconds
        $cutoffTime = time() * 1000 - $maxAge;
        
        $locationsSnapshot = $database->getReference('locations')->getSnapshot();
        
        $removedCount = 0;
        if ($locationsSnapshot->exists()) {
            foreach ($locationsSnapshot->getValue() as $userId => $locationData) {
                if ($locationData['timestamp'] < $cutoffTime) {
                    $database->getReference('locations/' . $userId)->remove();
                    $removedCount++;
                }
            }
        }
        
        // Log activity
        $firebase->logActivity($tokenResult['userId'], 'cleanup_old_locations', [
            'removedCount' => $removedCount,
            'maxAge' => $maxAge
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Old locations cleaned up successfully',
            'removedCount' => $removedCount
        ]);
        
    } catch (Exception $e) {
        error_log("Cleanup old locations error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to cleanup old locations');
    }
}

/**
 * Start location tracking session
 */
function startLocationTracking($firebase, $data) {
    try {
        // Validate token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $userId = $tokenResult['userId'];
        $currentTime = time() * 1000;
        
        // Create tracking session
        $trackingSession = [
            'userId' => $userId,
            'startTime' => $currentTime,
            'isActive' => true,
            'trackingMode' => $data['trackingMode'] ?? 'standard',
            'updateInterval' => intval($data['updateInterval'] ?? 5000), // 5 seconds default
            'permissions' => [
                'highAccuracy' => $data['highAccuracy'] ?? true,
                'backgroundTracking' => $data['backgroundTracking'] ?? false
            ]
        ];
        
        $database->getReference('trackingSessions/' . $userId)->set($trackingSession);
        
        // Update user status
        $database->getReference('users/' . $userId)->update([
            'isTracking' => true,
            'trackingStarted' => $currentTime,
            'lastActive' => $currentTime
        ]);
        
        // Log activity
        $firebase->logActivity($userId, 'start_location_tracking', $trackingSession);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Location tracking started',
            'trackingSession' => $trackingSession
        ]);
        
    } catch (Exception $e) {
        error_log("Start location tracking error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to start location tracking');
    }
}

/**
 * Stop location tracking session
 */
function stopLocationTracking($firebase, $data) {
    try {
        // Validate token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $userId = $tokenResult['userId'];
        $currentTime = time() * 1000;
        
        // Get tracking session
        $sessionRef = $database->getReference('trackingSessions/' . $userId);
        $sessionSnapshot = $sessionRef->getSnapshot();
        
        if ($sessionSnapshot->exists()) {
            $sessionData = $sessionSnapshot->getValue();
            
            // Update session with end time
            $sessionRef->update([
                'endTime' => $currentTime,
                'isActive' => false,
                'duration' => $currentTime - $sessionData['startTime']
            ]);
        }
        
        // Update user status
        $database->getReference('users/' . $userId)->update([
            'isTracking' => false,
            'trackingStopped' => $currentTime,
            'lastActive' => $currentTime
        ]);
        
        // Clear current location
        $database->getReference('locations/' . $userId)->remove();
        
        // Log activity
        $firebase->logActivity($userId, 'stop_location_tracking');
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Location tracking stopped'
        ]);
        
    } catch (Exception $e) {
        error_log("Stop location tracking error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to stop location tracking');
    }
}

?>
