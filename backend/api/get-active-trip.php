<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Get driver code from query parameter
$driverCode = $_GET['driver_code'] ?? '';

if (empty($driverCode)) {
    echo json_encode(['success' => false, 'message' => 'Driver code required']);
    exit;
}

// Read existing trip logs
$tripLogsFile = __DIR__ . '/../../data/trip_logs.json';
$allTrips = ['trips' => []];

if (file_exists($tripLogsFile)) {
    $jsonData = file_get_contents($tripLogsFile);
    $allTrips = json_decode($jsonData, true) ?: ['trips' => []];
}

// Find active trip for this driver
$activeTrip = null;
foreach ($allTrips['trips'] as $trip) {
    if ($trip['driver_code'] === $driverCode && $trip['status'] === 'In Progress') {
        $activeTrip = $trip;
        break;
    }
}

echo json_encode([
    'success' => true,
    'active_trip' => $activeTrip,
    'has_active_trip' => $activeTrip !== null
]);
?>