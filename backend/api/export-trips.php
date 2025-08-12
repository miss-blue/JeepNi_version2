<?php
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
}

// Filter by date and route if provided
if (isset($_GET['date']) && !empty($_GET['date'])) {
    $filterDate = $_GET['date'];
    $tripLogs = array_filter($tripLogs, function($trip) use ($filterDate) {
        return $trip['date'] === $filterDate;
    });
}

if (isset($_GET['route']) && !empty($_GET['route']) && $_GET['route'] !== 'All Routes') {
    $filterRoute = $_GET['route'];
    $tripLogs = array_filter($tripLogs, function($trip) use ($filterRoute) {
        return $trip['route'] === $filterRoute;
    });
}

// Set CSV headers
header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="jeepni_trip_logs_' . date('Y-m-d') . '.csv"');

// Create CSV output
$output = fopen('php://output', 'w');

// Add CSV headers
fputcsv($output, [
    'Trip ID',
    'Driver',
    'Driver Code',
    'Route',
    'Date',
    'Start Time',
    'End Time',
    'Start Location',
    'End Location',
    'Passengers',
    'Fare Collected (PHP)',
    'Status'
]);

// Add data rows
foreach ($tripLogs as $trip) {
    fputcsv($output, [
        $trip['id'],
        $trip['driver'],
        $trip['driver_code'],
        $trip['route'],
        $trip['date'],
        $trip['start_time'],
        $trip['end_time'],
        $trip['start_location'],
        $trip['end_location'],
        $trip['passengers'],
        number_format($trip['fare_collected'], 2),
        $trip['status']
    ]);
}

fclose($output);
?>