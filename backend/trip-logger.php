<?php
/**
 * Trip Logger for JeepNi
 * Saves trip data to Firebase and local storage
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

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

try {
    // Initialize Firebase helper
    $firebaseHelper = getFirebaseHelper();
    
    // Create trips directory if it doesn't exist
    $tripsDir = __DIR__ . '/../data';
    if (!is_dir($tripsDir)) {
        mkdir($tripsDir, 0755, true);
    }
    
    $tripsFile = $tripsDir . '/trips.json';
    $trips = [];
    
    // Load existing trips from local storage
    if (file_exists($tripsFile)) {
        $tripsJson = file_get_contents($tripsFile);
        $trips = json_decode($tripsJson, true) ?: [];
    }
    
    // Generate unique trip ID
    $tripId = 'TRIP_' . time() . '_' . rand(1000, 9999);
    
    // Create trip object
    $newTrip = [
        'tripId' => $tripId,
        'userId' => $data['userId'] ?? 'unknown',
        'userRole' => $data['userRole'] ?? 'passenger',
        'startTime' => $data['startTime'] ?? time() * 1000,
        'endTime' => $data['endTime'] ?? null,
        'route' => $data['route'] ?? 'unknown',
        'startLocation' => $data['startLocation'] ?? null,
        'endLocation' => $data['endLocation'] ?? null,
        'coordinates' => $data['coordinates'] ?? [],
        'duration' => $data['duration'] ?? 0,
        'distance' => $data['distance'] ?? 0,
        'passengers' => $data['passengers'] ?? 1,
        'status' => $data['status'] ?? 'completed',
        'timestamp' => time() * 1000
    ];
    
    // Save to Firebase if available
    $firebaseSuccess = false;
    if ($firebaseHelper->isEnabled()) {
        try {
            $database = $firebaseHelper->getDatabase();
            $database->getReference('trips/' . $tripId)->set($newTrip);
            $firebaseSuccess = true;
            error_log("Trip saved to Firebase: " . $tripId);
        } catch (Exception $e) {
            error_log("Firebase trip save error: " . $e->getMessage());
        }
    }
    
    // Always save to local file as backup
    $trips[] = $newTrip;
    $localSuccess = file_put_contents($tripsFile, json_encode($trips, JSON_PRETTY_PRINT)) !== false;
    
    if ($localSuccess) {
        error_log("Trip saved locally: " . $tripId);
    }
    
    // Return success if either save method worked
    if ($firebaseSuccess || $localSuccess) {
        echo json_encode([
            'success' => true,
            'message' => 'Trip logged successfully',
            'tripId' => $tripId,
            'savedTo' => [
                'firebase' => $firebaseSuccess,
                'local' => $localSuccess
            ]
        ]);
    } else {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'error' => 'Failed to save trip data'
        ]);
    }
    
} catch (Exception $e) {
    error_log('Trip logging error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'error' => 'Trip logging failed: ' . $e->getMessage()
    ]);
}
?>