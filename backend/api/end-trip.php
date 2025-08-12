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
$requiredFields = ['trip_id', 'end_location', 'passengers', 'fare_collected'];
foreach ($requiredFields as $field) {
    if (!isset($input[$field])) {
        echo json_encode(['success' => false, 'message' => "Missing required field: $field"]);
        exit;
    }
}

// Read existing trip logs
$tripLogsFile = __DIR__ . '/../../data/trip_logs.json';
$allTrips = ['trips' => []];

if (file_exists($tripLogsFile)) {
    $jsonData = file_get_contents($tripLogsFile);
    $allTrips = json_decode($jsonData, true) ?: ['trips' => []];
}

// Find and update the trip
$tripFound = false;
foreach ($allTrips['trips'] as &$trip) {
    if ($trip['id'] === $input['trip_id'] && $trip['status'] === 'In Progress') {
        $trip['end_time'] = date('H:i:s');
        $trip['end_location'] = $input['end_location'];
        $trip['passengers'] = intval($input['passengers']);
        $trip['fare_collected'] = floatval($input['fare_collected']);
        $trip['status'] = 'Completed';
        $trip['completed_at'] = date('Y-m-d H:i:s');
        $tripFound = true;
        break;
    }
}

if (!$tripFound) {
    echo json_encode(['success' => false, 'message' => 'Trip not found or already completed']);
    exit;
}

// Save back to file
$localSave = file_put_contents($tripLogsFile, json_encode($allTrips, JSON_PRETTY_PRINT));

// Update in Firebase
$firebaseHelper = getFirebaseHelper();
$firebaseSave = $firebaseHelper->updateTrip($input['trip_id'], [
    'end_time' => date('H:i:s'),
    'end_location' => $input['end_location'],
    'passengers' => intval($input['passengers']),
    'fare_collected' => floatval($input['fare_collected']),
    'status' => 'Completed',
    'completed_at' => date('Y-m-d H:i:s')
]);

if ($localSave) {
    $response = [
        'success' => true,
        'message' => 'Trip completed successfully',
        'trip_id' => $input['trip_id'],
        'firebase_synced' => $firebaseSave
    ];
    
    if ($firebaseSave) {
        error_log("Trip {$input['trip_id']} completed and saved to both local storage and Firebase");
    } else {
        error_log("Trip {$input['trip_id']} completed locally, Firebase sync failed");
    }
    
    echo json_encode($response);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to save trip data']);
}
?>