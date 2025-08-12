<?php
/**
 * JeepNi Trip Logging System
 * Handles trip creation, updates, and logging to Firebase
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

require_once '../config/firebase-admin.php';

try {
    $firebaseConfig = FirebaseConfig::getInstance();
    $database = $firebaseConfig->getDatabase();
    
    $method = $_SERVER['REQUEST_METHOD'];
    
    // Handle input properly based on method
    if ($method === 'GET') {
        $input = $_GET;
        $result = getTripLogs($database, $input);
    } else {
        $rawInput = file_get_contents('php://input');
        $input = $rawInput ? json_decode($rawInput, true) : [];
        
        if ($rawInput && json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON data');
        }
        
        switch ($method) {
            case 'POST':
                // Start new trip
                if (isset($input['action']) && $input['action'] === 'start_trip') {
                    $result = startTrip($database, $input);
                } elseif (isset($input['action']) && $input['action'] === 'end_trip') {
                    $result = endTrip($database, $input);
                } else {
                    throw new Exception('Invalid action specified');
                }
                break;
                
            case 'PUT':
                // Update trip status
                $result = updateTrip($database, $input);
                break;
                
            default:
                throw new Exception('Method not allowed');
        }
    }
    
    echo json_encode($result);
    
} catch (Exception $e) {
    error_log('Trip logging error: ' . $e->getMessage());
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}

function startTrip($database, $data) {
    // Validate required fields
    $required = ['driverId', 'route', 'startLocation'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            throw new Exception("Missing required field: $field");
        }
    }
    
    $tripId = 'TRIP_' . time() . '_' . rand(1000, 9999);
    $timestamp = time() * 1000;
    
    // Get driver info
    $driverRef = $database->getReference("users/{$data['driverId']}");
    $driverData = $driverRef->getValue();
    
    if (!$driverData || $driverData['role'] !== 'driver') {
        throw new Exception('Invalid driver ID');
    }
    
    $tripData = [
        'tripId' => $tripId,
        'driverId' => $data['driverId'],
        'driverName' => $driverData['fullName'],
        'route' => $data['route'],
        'startTime' => $timestamp,
        'endTime' => null,
        'status' => 'active',
        'startLocation' => [
            'lat' => $data['startLocation']['lat'],
            'lng' => $data['startLocation']['lng'],
            'address' => $data['startLocation']['address'] ?? 'Unknown'
        ],
        'endLocation' => null,
        'passengers' => [],
        'maxCapacity' => 16,
        'currentCapacity' => 0,
        'fare' => $data['fare'] ?? 12.00,
        'distance' => 0,
        'createdAt' => $timestamp
    ];
    
    // Save trip to Firebase
    $database->getReference("trips/$tripId")->set($tripData);
    
    // Save to trip logs
    $database->getReference("trip_logs/$tripId")->set($tripData);
    
    // Update driver status
    $database->getReference("drivers/{$data['driverId']}")->update([
        'status' => 'on_trip',
        'currentTripId' => $tripId,
        'lastTripStart' => $timestamp
    ]);
    
    // Save to user trips
    $database->getReference("user_trips/{$data['driverId']}/$tripId")->set([
        'tripId' => $tripId,
        'role' => 'driver',
        'startTime' => $timestamp
    ]);
    
    return [
        'success' => true,
        'message' => 'Trip started successfully',
        'tripId' => $tripId,
        'trip' => $tripData
    ];
}

function endTrip($database, $data) {
    if (empty($data['tripId']) || empty($data['endLocation'])) {
        throw new Exception('Missing tripId or endLocation');
    }
    
    $tripId = $data['tripId'];
    $timestamp = time() * 1000;
    
    // Get current trip data
    $tripRef = $database->getReference("trips/$tripId");
    $tripData = $tripRef->getValue();
    
    if (!$tripData) {
        throw new Exception('Trip not found');
    }
    
    if ($tripData['status'] !== 'active') {
        throw new Exception('Trip is not active');
    }
    
    // Update trip
    $updates = [
        'endTime' => $timestamp,
        'status' => 'completed',
        'endLocation' => [
            'lat' => $data['endLocation']['lat'],
            'lng' => $data['endLocation']['lng'],
            'address' => $data['endLocation']['address'] ?? 'Unknown'
        ],
        'totalDuration' => $timestamp - $tripData['startTime'],
        'finalCapacity' => $data['finalCapacity'] ?? $tripData['currentCapacity']
    ];
    
    // Calculate distance if provided
    if (isset($data['distance'])) {
        $updates['distance'] = $data['distance'];
    }
    
    $tripRef->update($updates);
    
    // Update trip logs
    $database->getReference("trip_logs/$tripId")->update($updates);
    
    // Update driver status
    $database->getReference("drivers/{$tripData['driverId']}")->update([
        'status' => 'available',
        'currentTripId' => null,
        'lastTripEnd' => $timestamp
    ]);
    
    return [
        'success' => true,
        'message' => 'Trip ended successfully',
        'tripId' => $tripId
    ];
}

function updateTrip($database, $data) {
    if (empty($data['tripId'])) {
        throw new Exception('Missing tripId');
    }
    
    $tripId = $data['tripId'];
    $updates = [];
    
    // Allow updating specific fields
    $allowedFields = ['currentCapacity', 'passengers', 'status', 'currentLocation'];
    
    foreach ($allowedFields as $field) {
        if (isset($data[$field])) {
            $updates[$field] = $data[$field];
        }
    }
    
    if (empty($updates)) {
        throw new Exception('No valid fields to update');
    }
    
    $updates['lastUpdated'] = time() * 1000;
    
    // Update trip
    $database->getReference("trips/$tripId")->update($updates);
    
    return [
        'success' => true,
        'message' => 'Trip updated successfully',
        'updates' => $updates
    ];
}

function getTripLogs($database, $params) {
    $query = $database->getReference('trip_logs');
    
    // Filter by driver if specified
    if (isset($params['driverId'])) {
        $query = $query->orderByChild('driverId')->equalTo($params['driverId']);
    }
    
    // Filter by date range if specified
    if (isset($params['startDate']) && isset($params['endDate'])) {
        $startTimestamp = strtotime($params['startDate']) * 1000;
        $endTimestamp = strtotime($params['endDate']) * 1000;
        
        $query = $query->orderByChild('startTime')
                      ->startAt($startTimestamp)
                      ->endAt($endTimestamp);
    }
    
    $trips = $query->getValue() ?: [];
    
    return [
        'success' => true,
        'trips' => array_values($trips),
        'count' => count($trips)
    ];
}
?>