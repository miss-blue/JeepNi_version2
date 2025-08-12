<?php
/**
 * JeepNi Real-time Location Tracking API
 * Handles driver location updates and passenger tracking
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
        case 'update_location':
            // Driver updates their location
            if ($user['role'] !== 'driver') {
                throw new Exception('Only drivers can update location');
            }

            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                throw new Exception('Method not allowed');
            }

            // Get driver info
            $driver = $db->fetch("SELECT id FROM drivers WHERE user_id = ?", [$user['id']]);
            if (!$driver) {
                throw new Exception('Driver profile not found');
            }

            // Validate location data
            $latitude = floatval($input['latitude'] ?? 0);
            $longitude = floatval($input['longitude'] ?? 0);
            $heading = floatval($input['heading'] ?? 0);
            $speed_kmh = floatval($input['speed'] ?? 0);
            $passenger_count = intval($input['passenger_count'] ?? 0);
            $status = $input['status'] ?? 'available';

            if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                throw new Exception('Invalid coordinates');
            }

            if (!in_array($status, ['available', 'in_transit', 'full', 'offline'])) {
                throw new Exception('Invalid status');
            }

            // Insert location record
            $locationData = [
                'driver_id' => $driver['id'],
                'latitude' => $latitude,
                'longitude' => $longitude,
                'heading' => $heading,
                'speed_kmh' => $speed_kmh,
                'passenger_count' => $passenger_count,
                'status' => $status,
                'timestamp' => date('Y-m-d H:i:s')
            ];

            $db->insert('driver_locations', $locationData);

            // Update driver status
            $db->update('drivers', [
                'status' => $status,
                'is_available' => $status === 'available',
                'current_location' => "POINT($longitude, $latitude)",
                'updated_at' => date('Y-m-d H:i:s')
            ], 'id = ?', [$driver['id']]);

            // Sync to Firebase Realtime Database
            require_once __DIR__ . '/../firebase/realtime-integration.php';
            $firebaseSync = syncLocationToFirebase($driver['id'], $locationData);

            $result = [
                'success' => true, 
                'message' => 'Location updated successfully',
                'firebase_synced' => $firebaseSync['success'] ?? false
            ];
            break;

        case 'get_nearby_drivers':
            // Get nearby drivers for passengers
            $latitude = floatval($_GET['lat'] ?? 0);
            $longitude = floatval($_GET['lng'] ?? 0);
            $radius_km = floatval($_GET['radius'] ?? 5);
            $route = $_GET['route'] ?? '';

            if ($latitude === 0 || $longitude === 0) {
                throw new Exception('Valid coordinates required');
            }

            // Get nearby drivers using PostGIS distance calculation
            $sql = "
                SELECT 
                    d.id, d.driver_code, d.route, d.jeepney_number, d.capacity,
                    d.status, d.is_available,
                    u.full_name as driver_name,
                    dl.latitude, dl.longitude, dl.passenger_count, dl.heading,
                    dl.speed_kmh, dl.timestamp,
                    ST_Distance(
                        ST_GeogFromText('POINT(' || dl.longitude || ' ' || dl.latitude || ')'),
                        ST_GeogFromText('POINT($longitude $latitude)')
                    ) / 1000 as distance_km
                FROM drivers d
                JOIN users u ON d.user_id = u.id
                JOIN LATERAL (
                    SELECT * FROM driver_locations 
                    WHERE driver_id = d.id 
                    ORDER BY timestamp DESC 
                    LIMIT 1
                ) dl ON true
                WHERE d.is_available = true 
                AND d.status IN ('available', 'in_transit')
                AND dl.timestamp > NOW() - INTERVAL '10 minutes'
                AND ST_Distance(
                    ST_GeogFromText('POINT(' || dl.longitude || ' ' || dl.latitude || ')'),
                    ST_GeogFromText('POINT($longitude $latitude)')
                ) / 1000 <= ?
            ";

            $params = [$radius_km];
            
            if (!empty($route)) {
                $sql .= " AND d.route = ?";
                $params[] = $route;
            }

            $sql .= " ORDER BY distance_km LIMIT 20";

            $drivers = $db->fetchAll($sql, $params);

            $result = [
                'success' => true,
                'drivers' => $drivers,
                'search_location' => ['lat' => $latitude, 'lng' => $longitude],
                'radius_km' => $radius_km
            ];
            break;

        case 'get_route_drivers':
            // Get all drivers on a specific route
            $route = $_GET['route'] ?? '';
            
            if (empty($route)) {
                throw new Exception('Route parameter required');
            }

            $drivers = $db->fetchAll("
                SELECT 
                    d.id, d.driver_code, d.route, d.jeepney_number, d.capacity,
                    d.status, d.is_available,
                    u.full_name as driver_name, u.contact_number,
                    dl.latitude, dl.longitude, dl.passenger_count, dl.status as location_status,
                    dl.timestamp as last_update
                FROM drivers d
                JOIN users u ON d.user_id = u.id
                LEFT JOIN LATERAL (
                    SELECT * FROM driver_locations 
                    WHERE driver_id = d.id 
                    ORDER BY timestamp DESC 
                    LIMIT 1
                ) dl ON true
                WHERE d.route = ? AND u.is_active = true
                ORDER BY d.jeepney_number
            ", [$route]);

            $result = [
                'success' => true,
                'route' => $route,
                'drivers' => $drivers,
                'count' => count($drivers)
            ];
            break;

        case 'get_location_history':
            // Get driver location history (admin/driver only)
            if (!in_array($user['role'], ['admin', 'driver'])) {
                throw new Exception('Unauthorized');
            }

            $driver_id = $_GET['driver_id'] ?? '';
            $hours = intval($_GET['hours'] ?? 24);

            if ($user['role'] === 'driver') {
                // Drivers can only see their own history
                $driver = $db->fetch("SELECT id FROM drivers WHERE user_id = ?", [$user['id']]);
                $driver_id = $driver['id'] ?? '';
            }

            if (empty($driver_id)) {
                throw new Exception('Driver ID required');
            }

            $locations = $db->fetchAll("
                SELECT latitude, longitude, heading, speed_kmh, passenger_count, 
                       status, timestamp
                FROM driver_locations 
                WHERE driver_id = ? 
                AND timestamp > NOW() - INTERVAL '$hours hours'
                ORDER BY timestamp DESC
                LIMIT 1000
            ", [$driver_id]);

            $result = [
                'success' => true,
                'driver_id' => $driver_id,
                'locations' => $locations,
                'hours' => $hours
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