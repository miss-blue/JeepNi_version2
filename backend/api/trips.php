<?php
/**
 * JeepNi Trip Management API
 * Handles trip creation, updates, logging, and tracking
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
    error_log("Trip API error: " . $e->getMessage());
    FirebaseConfig::sendError('Internal server error: ' . $e->getMessage(), 500);
}

function handlePostRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'start_trip':
            startTrip($firebase, $data);
            break;
        case 'end_trip':
            endTrip($firebase, $data);
            break;
        case 'update_trip':
            updateTrip($firebase, $data);
            break;
        case 'cancel_trip':
            cancelTrip($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handleGetRequest($firebase) {
    $action = $_GET['action'] ?? '';
    
    switch ($action) {
        case 'get_trips':
            getTrips($firebase);
            break;
        case 'get_active_trips':
            getActiveTrips($firebase);
            break;
        case 'get_trip_details':
            getTripDetails($firebase);
            break;
        case 'get_driver_trips':
            getDriverTrips($firebase);
            break;
        case 'get_trip_stats':
            getTripStats($firebase);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handlePutRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'update_trip_status':
            updateTripStatus($firebase, $data);
            break;
        case 'add_trip_checkpoint':
            addTripCheckpoint($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

function handleDeleteRequest($firebase, $data) {
    $action = $data['action'] ?? '';
    
    switch ($action) {
        case 'delete_trip':
            deleteTrip($firebase, $data);
            break;
        default:
            FirebaseConfig::sendError('Invalid action');
    }
}

/**
 * Start a new trip
 */
function startTrip($firebase, $data) {
    try {
        // Validate driver token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'driver')) {
            FirebaseConfig::sendError('Only drivers can start trips', 403);
        }
        
        $database = $firebase->getDatabase();
        $driverId = $tokenResult['userId'];
        
        // Check if driver already has an active trip
        $activeTripsRef = $database->getReference('trips')
            ->orderByChild('driverId')
            ->equalTo($driverId);
        $activeTripsSnapshot = $activeTripsRef->getSnapshot();
        
        if ($activeTripsSnapshot->exists()) {
            foreach ($activeTripsSnapshot->getValue() as $trip) {
                if ($trip['status'] === 'active') {
                    FirebaseConfig::sendError('Driver already has an active trip');
                }
            }
        }
        
        // Get driver information
        $driverSnapshot = $database->getReference('drivers/' . $driverId)->getSnapshot();
        if (!$driverSnapshot->exists()) {
            FirebaseConfig::sendError('Driver not found');
        }
        
        $driverData = $driverSnapshot->getValue();
        
        // Validate required fields
        $route = $data['route'] ?? '';
        $jeepneyNumber = $data['jeepneyNumber'] ?? $driverData['jeepneyNumber'] ?? '';
        $startLocation = $data['startLocation'] ?? null;
        
        if (empty($route) || empty($jeepneyNumber)) {
            FirebaseConfig::sendError('Route and jeepney number are required');
        }
        
        // Generate trip ID
        $tripId = FirebaseConfig::generateId();
        $currentTime = time() * 1000;
        
        // Create trip data
        $tripData = [
            'tripId' => $tripId,
            'driverId' => $driverId,
            'driverName' => $driverData['fullName'],
            'jeepneyNumber' => $jeepneyNumber,
            'route' => $route,
            'routeName' => FirebaseConfig::getRoutes()[$route]['displayName'] ?? $route,
            'status' => 'active',
            'startTime' => $currentTime,
            'endTime' => null,
            'duration' => null,
            'startLocation' => $startLocation,
            'endLocation' => null,
            'checkpoints' => [],
            'passengersCount' => 0,
            'maxCapacity' => $data['maxCapacity'] ?? 20,
            'fare' => $data['fare'] ?? 12.0,
            'createdAt' => $currentTime,
            'updatedAt' => $currentTime
        ];
        
        // Save trip to database
        $database->getReference('trips/' . $tripId)->set($tripData);
        
        // Update driver status
        $database->getReference('drivers/' . $driverId)->update([
            'currentTripId' => $tripId,
            'isOnDuty' => true,
            'currentRoute' => $route,
            'lastTripStart' => $currentTime,
            'updatedAt' => $currentTime
        ]);
        
        // Update user online status
        $database->getReference('users/' . $driverId)->update([
            'isOnline' => true,
            'lastActive' => $currentTime
        ]);
        
        // Log activity
        $firebase->logActivity($driverId, 'start_trip', [
            'tripId' => $tripId,
            'route' => $route,
            'jeepneyNumber' => $jeepneyNumber
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'tripId' => $tripId,
            'tripData' => $tripData,
            'message' => 'Trip started successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Start trip error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to start trip');
    }
}

/**
 * End a trip
 */
function endTrip($firebase, $data) {
    try {
        // Validate driver token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        if (!$firebase->hasRole($tokenResult['userId'], 'driver')) {
            FirebaseConfig::sendError('Only drivers can end trips', 403);
        }
        
        $database = $firebase->getDatabase();
        $driverId = $tokenResult['userId'];
        $tripId = $data['tripId'] ?? '';
        $endLocation = $data['endLocation'] ?? null;
        
        if (empty($tripId)) {
            FirebaseConfig::sendError('Trip ID is required');
        }
        
        // Get trip data
        $tripRef = $database->getReference('trips/' . $tripId);
        $tripSnapshot = $tripRef->getSnapshot();
        
        if (!$tripSnapshot->exists()) {
            FirebaseConfig::sendError('Trip not found');
        }
        
        $tripData = $tripSnapshot->getValue();
        
        // Verify trip belongs to driver
        if ($tripData['driverId'] !== $driverId) {
            FirebaseConfig::sendError('Unauthorized to end this trip', 403);
        }
        
        // Check if trip is active
        if ($tripData['status'] !== 'active') {
            FirebaseConfig::sendError('Trip is not active');
        }
        
        $currentTime = time() * 1000;
        $duration = $currentTime - $tripData['startTime'];
        
        // Update trip data
        $updates = [
            'status' => 'completed',
            'endTime' => $currentTime,
            'duration' => $duration,
            'endLocation' => $endLocation,
            'updatedAt' => $currentTime
        ];
        
        $tripRef->update($updates);
        
        // Update driver status
        $database->getReference('drivers/' . $driverId)->update([
            'currentTripId' => null,
            'isOnDuty' => false,
            'currentRoute' => null,
            'lastTripEnd' => $currentTime,
            'totalTrips' => $database->getReference('drivers/' . $driverId . '/totalTrips')->getSnapshot()->getValue() + 1,
            'updatedAt' => $currentTime
        ]);
        
        // Calculate trip summary
        $tripSummary = [
            'tripId' => $tripId,
            'duration' => $duration,
            'durationFormatted' => formatDuration($duration),
            'route' => $tripData['route'],
            'routeName' => $tripData['routeName'],
            'startTime' => $tripData['startTime'],
            'endTime' => $currentTime,
            'passengersCount' => $tripData['passengersCount'],
            'totalEarnings' => $tripData['passengersCount'] * $tripData['fare']
        ];
        
        // Log activity
        $firebase->logActivity($driverId, 'end_trip', [
            'tripId' => $tripId,
            'duration' => $duration,
            'route' => $tripData['route']
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Trip ended successfully',
            'tripSummary' => $tripSummary
        ]);
        
    } catch (Exception $e) {
        error_log("End trip error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to end trip');
    }
}

/**
 * Update trip information
 */
function updateTrip($firebase, $data) {
    try {
        // Validate driver token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $driverId = $tokenResult['userId'];
        $tripId = $data['tripId'] ?? '';
        
        if (empty($tripId)) {
            FirebaseConfig::sendError('Trip ID is required');
        }
        
        // Get trip data
        $tripRef = $database->getReference('trips/' . $tripId);
        $tripSnapshot = $tripRef->getSnapshot();
        
        if (!$tripSnapshot->exists()) {
            FirebaseConfig::sendError('Trip not found');
        }
        
        $tripData = $tripSnapshot->getValue();
        
        // Verify trip belongs to driver or user is admin
        if ($tripData['driverId'] !== $driverId && !$firebase->hasRole($tokenResult['userId'], 'admin')) {
            FirebaseConfig::sendError('Unauthorized to update this trip', 403);
        }
        
        $updates = [];
        $currentTime = time() * 1000;
        
        // Handle different update types
        if (isset($data['passengersCount'])) {
            $updates['passengersCount'] = max(0, intval($data['passengersCount']));
        }
        
        if (isset($data['jeepneyStatus'])) {
            $updates['jeepneyStatus'] = $data['jeepneyStatus'];
        }
        
        if (isset($data['currentLocation'])) {
            $updates['currentLocation'] = $data['currentLocation'];
        }
        
        if (isset($data['notes'])) {
            $updates['notes'] = $data['notes'];
        }
        
        $updates['updatedAt'] = $currentTime;
        
        if (!empty($updates)) {
            $tripRef->update($updates);
            
            // Log activity
            $firebase->logActivity($tokenResult['userId'], 'update_trip', [
                'tripId' => $tripId,
                'updates' => array_keys($updates)
            ]);
        }
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Trip updated successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Update trip error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to update trip');
    }
}

/**
 * Cancel a trip
 */
function cancelTrip($firebase, $data) {
    try {
        // Validate token
        $tokenResult = $firebase->validateToken($data['idToken'] ?? '');
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $userId = $tokenResult['userId'];
        $tripId = $data['tripId'] ?? '';
        $reason = $data['reason'] ?? 'No reason provided';
        
        if (empty($tripId)) {
            FirebaseConfig::sendError('Trip ID is required');
        }
        
        // Get trip data
        $tripRef = $database->getReference('trips/' . $tripId);
        $tripSnapshot = $tripRef->getSnapshot();
        
        if (!$tripSnapshot->exists()) {
            FirebaseConfig::sendError('Trip not found');
        }
        
        $tripData = $tripSnapshot->getValue();
        
        // Verify authorization
        if ($tripData['driverId'] !== $userId && !$firebase->hasRole($userId, 'admin')) {
            FirebaseConfig::sendError('Unauthorized to cancel this trip', 403);
        }
        
        // Check if trip can be cancelled
        if ($tripData['status'] !== 'active') {
            FirebaseConfig::sendError('Only active trips can be cancelled');
        }
        
        $currentTime = time() * 1000;
        
        // Update trip status
        $tripRef->update([
            'status' => 'cancelled',
            'cancelledAt' => $currentTime,
            'cancelledBy' => $userId,
            'cancellationReason' => $reason,
            'updatedAt' => $currentTime
        ]);
        
        // Update driver status if trip was cancelled by driver
        if ($tripData['driverId'] === $userId) {
            $database->getReference('drivers/' . $userId)->update([
                'currentTripId' => null,
                'isOnDuty' => false,
                'currentRoute' => null,
                'updatedAt' => $currentTime
            ]);
        }
        
        // Log activity
        $firebase->logActivity($userId, 'cancel_trip', [
            'tripId' => $tripId,
            'reason' => $reason
        ]);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'message' => 'Trip cancelled successfully'
        ]);
        
    } catch (Exception $e) {
        error_log("Cancel trip error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to cancel trip');
    }
}

/**
 * Get trips with filtering
 */
function getTrips($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $limit = intval($_GET['limit'] ?? 50);
        $offset = intval($_GET['offset'] ?? 0);
        $status = $_GET['status'] ?? '';
        $route = $_GET['route'] ?? '';
        $driverId = $_GET['driverId'] ?? '';
        $dateFrom = $_GET['dateFrom'] ?? '';
        $dateTo = $_GET['dateTo'] ?? '';
        
        // Build query
        $tripsRef = $database->getReference('trips');
        
        if (!empty($status)) {
            $tripsRef = $tripsRef->orderByChild('status')->equalTo($status);
        } elseif (!empty($route)) {
            $tripsRef = $tripsRef->orderByChild('route')->equalTo($route);
        } elseif (!empty($driverId)) {
            $tripsRef = $tripsRef->orderByChild('driverId')->equalTo($driverId);
        } else {
            $tripsRef = $tripsRef->orderByChild('startTime')->limitToLast($limit);
        }
        
        $tripsSnapshot = $tripsRef->getSnapshot();
        
        $trips = [];
        if ($tripsSnapshot->exists()) {
            foreach ($tripsSnapshot->getValue() as $tripId => $tripData) {
                // Apply date filtering if specified
                if (!empty($dateFrom) || !empty($dateTo)) {
                    $tripDate = $tripData['startTime'];
                    
                    if (!empty($dateFrom)) {
                        $fromTime = strtotime($dateFrom) * 1000;
                        if ($tripDate < $fromTime) continue;
                    }
                    
                    if (!empty($dateTo)) {
                        $toTime = (strtotime($dateTo) + 86400) * 1000; // End of day
                        if ($tripDate > $toTime) continue;
                    }
                }
                
                $tripData['tripId'] = $tripId;
                $tripData['startTimeFormatted'] = FirebaseConfig::formatTimestamp($tripData['startTime']);
                
                if ($tripData['endTime']) {
                    $tripData['endTimeFormatted'] = FirebaseConfig::formatTimestamp($tripData['endTime']);
                    $tripData['durationFormatted'] = formatDuration($tripData['duration']);
                }
                
                $trips[] = $tripData;
            }
        }
        
        // Sort by start time (newest first)
        usort($trips, function($a, $b) {
            return $b['startTime'] - $a['startTime'];
        });
        
        // Apply offset and limit
        $trips = array_slice($trips, $offset, $limit);
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'trips' => $trips,
            'count' => count($trips)
        ]);
        
    } catch (Exception $e) {
        error_log("Get trips error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get trips');
    }
}

/**
 * Get active trips
 */
function getActiveTrips($firebase) {
    try {
        $token = $_GET['token'] ?? '';
        $tokenResult = $firebase->validateToken($token);
        
        if (!$tokenResult['success']) {
            FirebaseConfig::sendError('Invalid authentication token', 401);
        }
        
        $database = $firebase->getDatabase();
        $activeTripsRef = $database->getReference('trips')
            ->orderByChild('status')
            ->equalTo('active');
        
        $activeTripsSnapshot = $activeTripsRef->getSnapshot();
        
        $activeTrips = [];
        if ($activeTripsSnapshot->exists()) {
            foreach ($activeTripsSnapshot->getValue() as $tripId => $tripData) {
                $tripData['tripId'] = $tripId;
                $tripData['startTimeFormatted'] = FirebaseConfig::formatTimestamp($tripData['startTime']);
                $tripData['durationSinceStart'] = formatDuration(time() * 1000 - $tripData['startTime']);
                
                $activeTrips[] = $tripData;
            }
        }
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'activeTrips' => $activeTrips,
            'count' => count($activeTrips)
        ]);
        
    } catch (Exception $e) {
        error_log("Get active trips error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get active trips');
    }
}

/**
 * Get trip statistics
 */
function getTripStats($firebase) {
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
        $tripsSnapshot = $database->getReference('trips')->getSnapshot();
        
        $stats = [
            'totalTrips' => 0,
            'activeTrips' => 0,
            'completedTrips' => 0,
            'cancelledTrips' => 0,
            'totalDuration' => 0,
            'averageDuration' => 0,
            'routeStats' => [],
            'dailyStats' => []
        ];
        
        if ($tripsSnapshot->exists()) {
            $trips = $tripsSnapshot->getValue();
            $stats['totalTrips'] = count($trips);
            $completedDurations = [];
            
            foreach ($trips as $trip) {
                $stats[$trip['status'] . 'Trips']++;
                
                // Route statistics
                $route = $trip['route'];
                if (!isset($stats['routeStats'][$route])) {
                    $stats['routeStats'][$route] = [
                        'count' => 0,
                        'totalDuration' => 0,
                        'averageDuration' => 0
                    ];
                }
                $stats['routeStats'][$route]['count']++;
                
                if ($trip['status'] === 'completed' && $trip['duration']) {
                    $stats['totalDuration'] += $trip['duration'];
                    $completedDurations[] = $trip['duration'];
                    $stats['routeStats'][$route]['totalDuration'] += $trip['duration'];
                }
                
                // Daily statistics
                $date = date('Y-m-d', $trip['startTime'] / 1000);
                if (!isset($stats['dailyStats'][$date])) {
                    $stats['dailyStats'][$date] = 0;
                }
                $stats['dailyStats'][$date]++;
            }
            
            // Calculate averages
            if (!empty($completedDurations)) {
                $stats['averageDuration'] = array_sum($completedDurations) / count($completedDurations);
            }
            
            foreach ($stats['routeStats'] as $route => &$routeData) {
                if ($routeData['count'] > 0 && $routeData['totalDuration'] > 0) {
                    $routeData['averageDuration'] = $routeData['totalDuration'] / $routeData['count'];
                }
            }
        }
        
        FirebaseConfig::sendResponse([
            'success' => true,
            'stats' => $stats
        ]);
        
    } catch (Exception $e) {
        error_log("Get trip stats error: " . $e->getMessage());
        FirebaseConfig::sendError('Failed to get trip statistics');
    }
}

/**
 * Format duration from milliseconds to human readable format
 */
function formatDuration($milliseconds) {
    $seconds = floor($milliseconds / 1000);
    $minutes = floor($seconds / 60);
    $hours = floor($minutes / 60);
    
    $seconds = $seconds % 60;
    $minutes = $minutes % 60;
    
    return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
}

?>
