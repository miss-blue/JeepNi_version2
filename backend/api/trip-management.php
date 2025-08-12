<?php
/**
 * JeepNi Trip Management API
 * Handles trip logging, CSV/PDF exports, and capacity management
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../auth/secure-auth.php';

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit(0);
}

try {
    $auth = new SecureAuth();
    $db = getDB();

    // Authenticate user
    $token = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $token = str_replace('Bearer ', '', $token);
    $user = $auth->validateSession($token);

    if (!$user) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Authentication required']);
        exit;
    }

    $action = $_GET['action'] ?? '';
    $input = json_decode(file_get_contents('php://input'), true) ?? [];

    switch ($action) {
        case 'start_trip':
            // Driver starts a new trip
            if ($user['role'] !== 'driver') {
                throw new Exception('Only drivers can start trips');
            }

            $driver = $db->fetch("SELECT id, route FROM drivers WHERE user_id = ?", [$user['id']]);
            if (!$driver) {
                throw new Exception('Driver profile not found');
            }

            // Get route info
            $route = $db->fetch("SELECT id, fare FROM routes WHERE code = ?", [$driver['route']]);
            if (!$route) {
                throw new Exception('Route not found');
            }

            $tripData = [
                'driver_id' => $driver['id'],
                'route_id' => $route['id'],
                'start_time' => date('Y-m-d H:i:s'),
                'status' => 'active',
                'passenger_count' => intval($input['passenger_count'] ?? 1),
                'fare' => $route['fare'],
                'start_location' => isset($input['start_lat'], $input['start_lng']) ? 
                    "POINT({$input['start_lng']}, {$input['start_lat']})" : null
            ];

            $tripId = $db->insert('trips', $tripData);

            // Update driver status
            $db->update('drivers', [
                'status' => 'in_transit',
                'is_available' => false
            ], 'id = ?', [$driver['id']]);

            // Sync to Firebase
            require_once __DIR__ . '/../firebase/realtime-integration.php';
            $firebaseSync = syncTripToFirebase($tripId, array_merge($tripData, [
                'route' => $driver['route']
            ]));

            $result = [
                'success' => true,
                'trip_id' => $tripId,
                'message' => 'Trip started successfully',
                'firebase_synced' => $firebaseSync['success'] ?? false
            ];
            break;

        case 'end_trip':
            // Driver ends current trip
            if ($user['role'] !== 'driver') {
                throw new Exception('Only drivers can end trips');
            }

            $driver = $db->fetch("SELECT id FROM drivers WHERE user_id = ?", [$user['id']]);
            if (!$driver) {
                throw new Exception('Driver profile not found');
            }

            $trip_id = $input['trip_id'] ?? '';
            if (empty($trip_id)) {
                throw new Exception('Trip ID required');
            }

            // Verify trip belongs to driver
            $trip = $db->fetch("
                SELECT id, start_time, passenger_count, fare 
                FROM trips 
                WHERE id = ? AND driver_id = ? AND status = 'active'
            ", [$trip_id, $driver['id']]);

            if (!$trip) {
                throw new Exception('Active trip not found');
            }

            $endTime = date('Y-m-d H:i:s');
            $startTime = new DateTime($trip['start_time']);
            $endTimeObj = new DateTime($endTime);
            $duration = $endTimeObj->diff($startTime);
            $durationMinutes = ($duration->h * 60) + $duration->i;

            $updateData = [
                'end_time' => $endTime,
                'status' => 'completed',
                'duration_minutes' => $durationMinutes,
                'distance_km' => floatval($input['distance_km'] ?? 0),
                'end_location' => isset($input['end_lat'], $input['end_lng']) ? 
                    "POINT({$input['end_lng']}, {$input['end_lat']})" : null
            ];

            $db->update('trips', $updateData, 'id = ?', [$trip_id]);

            // Update driver status back to available
            $db->update('drivers', [
                'status' => 'available',
                'is_available' => true
            ], 'id = ?', [$driver['id']]);

            // Sync completion to Firebase
            require_once __DIR__ . '/../firebase/realtime-integration.php';
            syncTripToFirebase($trip_id, [
                'driver_id' => $driver['id'],
                'status' => 'completed',
                'end_time' => $endTime,
                'duration_minutes' => $durationMinutes
            ]);

            $result = [
                'success' => true,
                'message' => 'Trip completed successfully',
                'duration_minutes' => $durationMinutes,
                'total_fare' => $trip['passenger_count'] * $trip['fare']
            ];
            break;

        case 'update_capacity':
            // Driver updates passenger count
            if ($user['role'] !== 'driver') {
                throw new Exception('Only drivers can update capacity');
            }

            $driver = $db->fetch("SELECT id, capacity FROM drivers WHERE user_id = ?", [$user['id']]);
            if (!$driver) {
                throw new Exception('Driver profile not found');
            }

            $passenger_count = intval($input['passenger_count'] ?? 0);
            $capacity = intval($driver['capacity']);

            if ($passenger_count < 0 || $passenger_count > $capacity) {
                throw new Exception("Passenger count must be between 0 and $capacity");
            }

            // Determine status based on capacity
            $status = 'available';
            if ($passenger_count >= $capacity) {
                $status = 'full';
            } elseif ($passenger_count > 0) {
                $status = 'in_transit';
            }

            $db->update('drivers', [
                'status' => $status,
                'is_available' => $status !== 'full'
            ], 'id = ?', [$driver['id']]);

            // Update current location with passenger count
            if (isset($input['latitude'], $input['longitude'])) {
                $locationData = [
                    'driver_id' => $driver['id'],
                    'latitude' => floatval($input['latitude']),
                    'longitude' => floatval($input['longitude']),
                    'passenger_count' => $passenger_count,
                    'status' => $status,
                    'timestamp' => date('Y-m-d H:i:s')
                ];
                $db->insert('driver_locations', $locationData);
            }

            $result = [
                'success' => true,
                'status' => $status,
                'passenger_count' => $passenger_count,
                'is_full' => $status === 'full'
            ];
            break;

        case 'get_trips':
            // Get trip history (role-based access)
            $start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
            $end_date = $_GET['end_date'] ?? date('Y-m-d');
            $driver_id = $_GET['driver_id'] ?? '';

            $sql = "
                SELECT 
                    t.id, t.start_time, t.end_time, t.status, t.passenger_count,
                    t.fare, t.distance_km, t.duration_minutes,
                    d.driver_code, d.jeepney_number, d.route,
                    u.full_name as driver_name,
                    r.name as route_name, r.color_code
                FROM trips t
                JOIN drivers d ON t.driver_id = d.id
                JOIN users u ON d.user_id = u.id
                JOIN routes r ON t.route_id = r.id
                WHERE DATE(t.start_time) BETWEEN ? AND ?
            ";
            $params = [$start_date, $end_date];

            if ($user['role'] === 'driver') {
                // Drivers can only see their own trips
                $driver = $db->fetch("SELECT id FROM drivers WHERE user_id = ?", [$user['id']]);
                $sql .= " AND t.driver_id = ?";
                $params[] = $driver['id'];
            } elseif (!empty($driver_id) && $user['role'] === 'admin') {
                // Admins can filter by specific driver
                $sql .= " AND t.driver_id = ?";
                $params[] = $driver_id;
            }

            $sql .= " ORDER BY t.start_time DESC LIMIT 500";

            $trips = $db->fetchAll($sql, $params);

            $result = [
                'success' => true,
                'trips' => $trips,
                'period' => ['start' => $start_date, 'end' => $end_date],
                'count' => count($trips)
            ];
            break;

        case 'export_csv':
            // Export trips to CSV (admin only)
            if ($user['role'] !== 'admin') {
                throw new Exception('Admin access required');
            }

            $start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
            $end_date = $_GET['end_date'] ?? date('Y-m-d');

            $trips = $db->fetchAll("
                SELECT 
                    t.id, t.start_time, t.end_time, t.status, t.passenger_count,
                    t.fare, t.distance_km, t.duration_minutes,
                    d.driver_code, d.jeepney_number, d.route,
                    u.full_name as driver_name,
                    r.name as route_name
                FROM trips t
                JOIN drivers d ON t.driver_id = d.id
                JOIN users u ON d.user_id = u.id
                JOIN routes r ON t.route_id = r.id
                WHERE DATE(t.start_time) BETWEEN ? AND ?
                ORDER BY t.start_time DESC
            ", [$start_date, $end_date]);

            // Generate CSV
            $filename = "jeepni_trips_{$start_date}_to_{$end_date}.csv";
            $csv_data = "Trip ID,Driver Code,Driver Name,Route,Jeepney Number,Start Time,End Time,Duration (min),Passengers,Fare,Distance (km),Status\n";

            foreach ($trips as $trip) {
                $csv_data .= sprintf(
                    "%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s\n",
                    $trip['id'],
                    $trip['driver_code'],
                    $trip['driver_name'],
                    $trip['route_name'],
                    $trip['jeepney_number'],
                    $trip['start_time'],
                    $trip['end_time'] ?? 'Ongoing',
                    $trip['duration_minutes'] ?? '',
                    $trip['passenger_count'],
                    $trip['fare'],
                    $trip['distance_km'] ?? '',
                    $trip['status']
                );
            }

            header('Content-Type: text/csv');
            header("Content-Disposition: attachment; filename=\"$filename\"");
            echo $csv_data;
            exit;

        case 'trip_analytics':
            // Get trip analytics (admin only)
            if ($user['role'] !== 'admin') {
                throw new Exception('Admin access required');
            }

            $start_date = $_GET['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
            $end_date = $_GET['end_date'] ?? date('Y-m-d');

            // Total trips and revenue
            $totals = $db->fetch("
                SELECT 
                    COUNT(*) as total_trips,
                    SUM(passenger_count * fare) as total_revenue,
                    SUM(passenger_count) as total_passengers,
                    AVG(duration_minutes) as avg_duration,
                    AVG(distance_km) as avg_distance
                FROM trips 
                WHERE DATE(start_time) BETWEEN ? AND ? AND status = 'completed'
            ", [$start_date, $end_date]);

            // Trips by route
            $byRoute = $db->fetchAll("
                SELECT 
                    r.name as route_name, r.color_code,
                    COUNT(*) as trip_count,
                    SUM(t.passenger_count * t.fare) as revenue,
                    SUM(t.passenger_count) as passengers
                FROM trips t
                JOIN routes r ON t.route_id = r.id
                WHERE DATE(t.start_time) BETWEEN ? AND ? AND t.status = 'completed'
                GROUP BY r.id, r.name, r.color_code
                ORDER BY trip_count DESC
            ", [$start_date, $end_date]);

            // Daily trends
            $dailyTrends = $db->fetchAll("
                SELECT 
                    DATE(start_time) as trip_date,
                    COUNT(*) as trip_count,
                    SUM(passenger_count) as passengers,
                    SUM(passenger_count * fare) as revenue
                FROM trips 
                WHERE DATE(start_time) BETWEEN ? AND ? AND status = 'completed'
                GROUP BY DATE(start_time)
                ORDER BY trip_date
            ", [$start_date, $end_date]);

            $result = [
                'success' => true,
                'period' => ['start' => $start_date, 'end' => $end_date],
                'totals' => $totals,
                'by_route' => $byRoute,
                'daily_trends' => $dailyTrends
            ];
            break;

        default:
            throw new Exception('Invalid action');
    }

    echo json_encode($result);

} catch (Exception $e) {
    http_response_code($e->getMessage() === 'Authentication required' ? 401 : 400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>