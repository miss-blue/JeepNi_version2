<?php
/**
 * JeepNi Admin Users API
 * Returns formatted driver and passenger data for admin dashboard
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
    
    $drivers = [];
    $passengers = [];
    
    foreach ($users as $user) {
        $baseUser = [
            'user_id' => $user['userId'],
            'full_name' => $user['fullName'],
            'email' => $user['email'],
            'contact_number' => $user['contactNumber'],
            'created_at' => $user['registrationDate'],
            'last_login' => $user['lastLogin'],
            'is_active' => $user['isActive']
        ];
        
        switch ($user['role']) {
            case 'driver':
                $driverData = $baseUser;
                
                if (isset($user['driverData'])) {
                    $driverData['driver_code'] = $user['driverData']['driverCode'] ?? '';
                    $driverData['route'] = $user['driverData']['route'] ?? '';
                    $driverData['jeepney_number'] = $user['driverData']['jeepneyNumber'] ?? '';
                    $driverData['status'] = $user['driverData']['status'] ?? 'offline';
                    $driverData['is_online'] = $user['driverData']['isAvailable'] ?? false;
                    $driverData['capacity'] = $user['driverData']['capacity'] ?? ['current' => 0, 'maximum' => 20];
                }
                
                $drivers[] = $driverData;
                break;
                
            case 'passenger':
                $passengers[] = $baseUser;
                break;
        }
    }
    
    // Sort drivers by status (online first), then by name
    usort($drivers, function($a, $b) {
        if ($a['is_online'] != $b['is_online']) {
            return $b['is_online'] - $a['is_online']; // Online first
        }
        return strcasecmp($a['full_name'], $b['full_name']);
    });
    
    // Sort passengers by name
    usort($passengers, function($a, $b) {
        return strcasecmp($a['full_name'], $b['full_name']);
    });
    
    $result = [
        'drivers' => $drivers,
        'passengers' => $passengers,
        'summary' => [
            'total_drivers' => count($drivers),
            'total_passengers' => count($passengers),
            'online_drivers' => count(array_filter($drivers, function($d) { return $d['is_online']; }))
        ]
    ];
    
    echo json_encode($result);
    
} catch (Exception $e) {
    error_log("Admin users error: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Internal server error']);
}
?>