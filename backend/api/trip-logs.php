<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

// Read trip logs from JSON file (real user data)
$tripLogsFile = __DIR__ . '/../../data/trip_logs.json';
$tripLogs = [];

if (file_exists($tripLogsFile)) {
    $jsonData = file_get_contents($tripLogsFile);
    $tripData = json_decode($jsonData, true);
    $tripLogs = $tripData['trips'] ?? [];
} else {
    // Create empty trip logs file if it doesn't exist
    $emptyData = ['trips' => []];
    if (!is_dir(dirname($tripLogsFile))) {
        mkdir(dirname($tripLogsFile), 0755, true);
    }
    file_put_contents($tripLogsFile, json_encode($emptyData, JSON_PRETTY_PRINT));
}

// Filter by date if provided
if (isset($_GET['date']) && !empty($_GET['date'])) {
    $filterDate = $_GET['date'];
    $tripLogs = array_filter($tripLogs, function($trip) use ($filterDate) {
        return $trip['date'] === $filterDate;
    });
}

// Filter by route if provided
if (isset($_GET['route']) && !empty($_GET['route']) && $_GET['route'] !== 'All Routes') {
    $filterRoute = $_GET['route'];
    $tripLogs = array_filter($tripLogs, function($trip) use ($filterRoute) {
        return $trip['route'] === $filterRoute;
    });
}

// Re-index array after filtering
$tripLogs = array_values($tripLogs);

echo json_encode([
    'success' => true,
    'trips' => $tripLogs,
    'total' => count($tripLogs),
    'message' => count($tripLogs) === 0 ? 'No trips recorded yet. Trip logs will appear here when drivers start and complete trips.' : null
]);
?>