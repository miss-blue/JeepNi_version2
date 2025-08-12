<?php
require_once __DIR__ . '/../firebase-helper.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Only POST method allowed']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

// Validate required fields
$requiredFields = ['driver_code', 'driver_name', 'route', 'start_location'];
foreach ($requiredFields as $field) {
    if (!isset($input[$field]) || empty($input[$field])) {
        echo json_encode(['success' => false, 'message' => "Missing required field: $field"]);
        exit;
    }
}

// Generate unique trip ID
$tripId = 'TRP' . strtoupper(substr($input['route'], 0, 3)) . date('mdHis');

// Create trip data
$tripData = [
    'id' => $tripId,
    'driver' => $input['driver_name'],
    'driver_code' => $input['driver_code'],
    'route' => $input['route'],
    'start_time' => date('H:i:s'),
    'end_time' => null,
    'start_location' => $input['start_location'],
    'end_location' => null,
    'passengers' => 0,
    'fare_collected' => 0.00,
    'status' => 'In Progress',
    'date' => date('Y-m-d'),
    'created_at' => date('Y-m-d H:i:s')
];

// Read existing trip logs
$tripLogsFile = __DIR__ . '/../../data/trip_logs.json';
$allTrips = ['trips' => []];

if (file_exists($tripLogsFile)) {
    $jsonData = file_get_contents($tripLogsFile);
    $allTrips = json_decode($jsonData, true) ?: ['trips' => []];
}

// Add new trip
$allTrips['trips'][] = $tripData;

// Save back to file
if (!is_dir(dirname($tripLogsFile))) {
    mkdir(dirname($tripLogsFile), 0755, true);
}

// Save to local file
$localSave = file_put_contents($tripLogsFile, json_encode($allTrips, JSON_PRETTY_PRINT));

// Save to Firebase
$firebaseHelper = getFirebaseHelper();
$firebaseSave = $firebaseHelper->saveTrip($tripId, $tripData);

if ($localSave) {
    $response = [
        'success' => true,
        'message' => 'Trip started successfully',
        'trip_id' => $tripId,
        'trip_data' => $tripData,
        'firebase_synced' => $firebaseSave
    ];
    
    if ($firebaseSave) {
        error_log("Trip $tripId saved to both local storage and Firebase");
    } else {
        error_log("Trip $tripId saved locally, Firebase sync failed");
    }
    
    echo json_encode($response);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to save trip data']);
}
?>