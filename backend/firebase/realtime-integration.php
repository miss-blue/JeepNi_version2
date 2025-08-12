<?php
/**
 * JeepNi Firebase Realtime Database Integration
 * Hybrid approach: PostgreSQL for security, Firebase for real-time features
 */

require_once __DIR__ . '/../config/database.php';

class FirebaseRealtimeSync {
    private $db;
    private $firebaseUrl;
    private $serviceAccountKey;
    
    public function __construct() {
        $this->db = getDB();
        
        // Firebase configuration
        $this->firebaseUrl = 'https://' . ($_ENV['VITE_FIREBASE_PROJECT_ID'] ?? 'jeepni-6b6fb') . '-default-rtdb.firebaseio.com';
        
        // Load service account key if available
        $keyPath = __DIR__ . '/../../attached_assets/jeepni-6b6fb-firebase-adminsdk-fbsvc-dfceaa5ad5_1754637525466.json';
        if (file_exists($keyPath)) {
            $this->serviceAccountKey = json_decode(file_get_contents($keyPath), true);
        }
    }

    /**
     * Sync driver location to Firebase Realtime Database
     */
    public function syncDriverLocation($driverId, $locationData) {
        try {
            // Get driver info from PostgreSQL
            $driver = $this->db->fetch("
                SELECT d.*, u.full_name, r.name as route_name, r.color_code
                FROM drivers d
                JOIN users u ON d.user_id = u.id
                JOIN routes r ON d.route = r.code
                WHERE d.id = ?
            ", [$driverId]);

            if (!$driver) {
                throw new Exception('Driver not found');
            }

            // Prepare Firebase data structure
            $firebaseData = [
                'driver_id' => $driverId,
                'driver_code' => $driver['driver_code'],
                'driver_name' => $driver['full_name'],
                'jeepney_number' => $driver['jeepney_number'],
                'route' => $driver['route'],
                'route_name' => $driver['route_name'],
                'route_color' => $driver['color_code'],
                'location' => [
                    'lat' => floatval($locationData['latitude']),
                    'lng' => floatval($locationData['longitude']),
                    'heading' => floatval($locationData['heading'] ?? 0),
                    'speed' => floatval($locationData['speed_kmh'] ?? 0),
                    'accuracy' => floatval($locationData['accuracy_meters'] ?? 0)
                ],
                'status' => $locationData['status'] ?? 'available',
                'passengers' => [
                    'current' => intval($locationData['passenger_count'] ?? 0),
                    'capacity' => intval($driver['capacity']),
                    'percentage' => round((intval($locationData['passenger_count'] ?? 0) / intval($driver['capacity'])) * 100)
                ],
                'last_update' => [
                    'timestamp' => time() * 1000, // Firebase uses milliseconds
                    'server_time' => ['.sv' => 'timestamp']
                ],
                'is_online' => true
            ];

            // Send to Firebase
            $this->updateFirebaseData("drivers/locations/{$driverId}", $firebaseData);
            
            // Also update route-specific data for passengers
            $this->updateFirebaseData("routes/{$driver['route']}/active_drivers/{$driverId}", [
                'driver_code' => $driver['driver_code'],
                'jeepney_number' => $driver['jeepney_number'],
                'location' => $firebaseData['location'],
                'status' => $firebaseData['status'],
                'passengers' => $firebaseData['passengers'],
                'last_update' => $firebaseData['last_update']
            ]);

            return ['success' => true, 'synced_to_firebase' => true];

        } catch (Exception $e) {
            error_log("Firebase sync error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Sync trip data to Firebase for real-time updates
     */
    public function syncTripData($tripId, $tripData) {
        try {
            $firebaseTripData = [
                'trip_id' => $tripId,
                'driver_id' => $tripData['driver_id'],
                'status' => $tripData['status'],
                'start_time' => $tripData['start_time'],
                'passenger_count' => $tripData['passenger_count'],
                'route' => $tripData['route'] ?? '',
                'last_update' => [
                    'timestamp' => time() * 1000,
                    'server_time' => ['.sv' => 'timestamp']
                ]
            ];

            if (isset($tripData['end_time'])) {
                $firebaseTripData['end_time'] = $tripData['end_time'];
                $firebaseTripData['duration_minutes'] = $tripData['duration_minutes'] ?? 0;
            }

            $this->updateFirebaseData("trips/active/{$tripId}", $firebaseTripData);
            
            return ['success' => true, 'trip_synced' => true];

        } catch (Exception $e) {
            error_log("Trip sync error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Send notification to Firebase for real-time delivery
     */
    public function sendRealtimeNotification($notificationData) {
        try {
            $firebaseNotification = [
                'id' => $notificationData['id'] ?? uniqid(),
                'type' => $notificationData['type'],
                'title' => $notificationData['title'],
                'message' => $notificationData['message'],
                'target_role' => $notificationData['target_role'] ?? null,
                'target_user_id' => $notificationData['target_user_id'] ?? null,
                'data' => $notificationData['data'] ?? [],
                'created_at' => time() * 1000,
                'is_read' => false,
                'expires_at' => isset($notificationData['expires_at']) ? 
                    strtotime($notificationData['expires_at']) * 1000 : null
            ];

            // Send to appropriate Firebase path based on target
            if ($notificationData['target_user_id']) {
                $path = "notifications/users/{$notificationData['target_user_id']}/" . $firebaseNotification['id'];
            } else {
                $path = "notifications/roles/{$notificationData['target_role']}/" . $firebaseNotification['id'];
            }

            $this->updateFirebaseData($path, $firebaseNotification);

            return ['success' => true, 'notification_sent' => true];

        } catch (Exception $e) {
            error_log("Notification sync error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Update Firebase Realtime Database
     */
    private function updateFirebaseData($path, $data) {
        $url = $this->firebaseUrl . '/' . $path . '.json';
        
        // For now, use simple HTTP request
        // In production, use Firebase Admin SDK with proper authentication
        $jsonData = json_encode($data);
        
        $context = stream_context_create([
            'http' => [
                'method' => 'PUT',
                'header' => 'Content-Type: application/json',
                'content' => $jsonData
            ]
        ]);

        $result = file_get_contents($url, false, $context);
        
        if ($result === false) {
            throw new Exception('Failed to update Firebase data');
        }

        return json_decode($result, true);
    }

    /**
     * Get real-time data from Firebase
     */
    public function getFirebaseData($path) {
        $url = $this->firebaseUrl . '/' . $path . '.json';
        
        $result = file_get_contents($url);
        
        if ($result === false) {
            throw new Exception('Failed to fetch Firebase data');
        }

        return json_decode($result, true);
    }

    /**
     * Clean up offline drivers from Firebase
     */
    public function cleanupOfflineDrivers($timeoutMinutes = 10) {
        try {
            // Get all driver locations from Firebase
            $drivers = $this->getFirebaseData('drivers/locations');
            
            if (!$drivers) {
                return ['cleaned' => 0];
            }

            $cleanedCount = 0;
            $timeoutThreshold = (time() - ($timeoutMinutes * 60)) * 1000; // Convert to milliseconds

            foreach ($drivers as $driverId => $driverData) {
                if (isset($driverData['last_update']['timestamp']) && 
                    $driverData['last_update']['timestamp'] < $timeoutThreshold) {
                    
                    // Mark as offline or remove
                    $this->updateFirebaseData("drivers/locations/{$driverId}/is_online", false);
                    $this->updateFirebaseData("drivers/locations/{$driverId}/status", 'offline');
                    
                    $cleanedCount++;
                }
            }

            return ['success' => true, 'cleaned' => $cleanedCount];

        } catch (Exception $e) {
            error_log("Cleanup error: " . $e->getMessage());
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}

// Usage functions for API endpoints
function syncLocationToFirebase($driverId, $locationData) {
    $firebase = new FirebaseRealtimeSync();
    return $firebase->syncDriverLocation($driverId, $locationData);
}

function syncTripToFirebase($tripId, $tripData) {
    $firebase = new FirebaseRealtimeSync();
    return $firebase->syncTripData($tripId, $tripData);
}

function sendNotificationToFirebase($notificationData) {
    $firebase = new FirebaseRealtimeSync();
    return $firebase->sendRealtimeNotification($notificationData);
}
?>