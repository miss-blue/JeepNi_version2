<?php
/**
 * JeepNi Admin Statistics API
 * Returns dashboard statistics for admin overview
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

try {
    // Load users from local storage
    $usersFile = __DIR__ . '/../../data/users.json';
    $users = [];
    
    if (file_exists($usersFile)) {
        $usersJson = file_get_contents($usersFile);
        $users = json_decode($usersJson, true) ?: [];
    }
    
    // Count statistics
    $totalDrivers = 0;
    $totalPassengers = 0;
    $activeJeepneys = 0;
    $tripsToday = 0;
    
    foreach ($users as $user) {
        switch ($user['role']) {
            case 'driver':
                $totalDrivers++;
                // Check if driver is currently active
                if (isset($user['driverData']) && isset($user['driverData']['status'])) {
                    if ($user['driverData']['status'] === 'online' || $user['driverData']['isAvailable']) {
                        $activeJeepneys++;
                    }
                }
                break;
            case 'passenger':
                $totalPassengers++;
                break;
        }
    }
    
    // For now, set trips today to a calculated value based on active drivers
    $tripsToday = $activeJeepneys * 3; // Estimate 3 trips per active jeepney
    
    $stats = [
        'total_drivers' => $totalDrivers,
        'total_passengers' => $totalPassengers,
        'active_jeepneys' => $activeJeepneys,
        'trips_today' => $tripsToday,
        'last_updated' => date('Y-m-d H:i:s')
    ];
    
    echo json_encode($stats);
    
} catch (Exception $e) {
    error_log("Admin stats error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}
?>