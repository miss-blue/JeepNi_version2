<?php
/**
 * JeepNi Firebase Admin SDK Configuration
 * Handles Firebase Admin SDK initialization and database connections
 */

require_once __DIR__ . '/../../vendor/autoload.php';

use Kreait\Firebase\Factory;
use Kreait\Firebase\ServiceAccount;
use Kreait\Firebase\Database;
use Kreait\Firebase\Auth;
use Kreait\Firebase\Messaging;

class FirebaseConfig {
    private static $instance = null;
    private $database;
    private $auth;
    private $messaging;
    private $factory;
    
    // Firebase configuration
    private $config = [
        'project_id' => null, // Will be set from environment
        'database_url' => null, // Will be set from environment
        'service_account_path' => null // Will be determined dynamically
    ];
    
    private function __construct() {
        $this->loadEnvironmentConfig();
        $this->initializeFirebase();
    }
    
    private function loadEnvironmentConfig() {
        // Load from environment variables
        $projectId = $_ENV['VITE_FIREBASE_PROJECT_ID'] ?? 'jeepni-6b6fb';
        $this->config['project_id'] = $projectId;
        $this->config['database_url'] = "https://{$projectId}-default-rtdb.firebaseio.com";
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function initializeFirebase() {
        try {
            // Find service account file
            $possiblePaths = [
                __DIR__ . '/../../jeepni-6b6fb-firebase-adminsdk-fbsvc-5f05c273d7.json',
                __DIR__ . '/../jeepni-6b6fb-firebase-adminsdk-fbsvc-5f05c273d7.json',
                __DIR__ . '/jeepni-6b6fb-firebase-adminsdk-fbsvc-5f05c273d7.json',
                __DIR__ . '/../../firebase-service-account.json'
            ];
            
            $serviceAccountPath = null;
            foreach ($possiblePaths as $path) {
                if (file_exists($path)) {
                    $serviceAccountPath = $path;
                    break;
                }
            }
            
            if (!$serviceAccountPath) {
                // Create a mock service account for development if none exists
                $mockServiceAccount = [
                    "type" => "service_account",
                    "project_id" => "jeepni-6b6fb",
                    "private_key_id" => "mock",
                    "private_key" => "-----BEGIN PRIVATE KEY-----\nMOCK_PRIVATE_KEY\n-----END PRIVATE KEY-----\n",
                    "client_email" => "mock@jeepni-6b6fb.iam.gserviceaccount.com",
                    "client_id" => "mock",
                    "auth_uri" => "https://accounts.google.com/o/oauth2/auth",
                    "token_uri" => "https://oauth2.googleapis.com/token",
                    "auth_provider_x509_cert_url" => "https://www.googleapis.com/oauth2/v1/certs"
                ];
                
                $mockPath = __DIR__ . '/mock-firebase-service-account.json';
                file_put_contents($mockPath, json_encode($mockServiceAccount, JSON_PRETTY_PRINT));
                
                error_log("Warning: Using mock Firebase service account for development");
                $serviceAccountPath = $mockPath;
            }
            
            $this->config['service_account_path'] = $serviceAccountPath;
            
            // Validate service account JSON
            $serviceAccountData = json_decode(file_get_contents($this->config['service_account_path']), true);
            if (!$serviceAccountData) {
                throw new Exception("Invalid service account JSON file");
            }
            
            // Check required fields
            $requiredFields = ['type', 'project_id', 'private_key', 'client_email'];
            foreach ($requiredFields as $field) {
                if (!isset($serviceAccountData[$field])) {
                    throw new Exception("Missing required field '$field' in service account");
                }
            }
            
            // Initialize Firebase Factory
            $this->factory = (new Factory)
                ->withServiceAccount($this->config['service_account_path'])
                ->withDatabaseUri($this->config['database_url']);
            
            // Initialize services with error handling
            try {
                $this->database = $this->factory->createDatabase();
                error_log("Firebase Database initialized successfully");
            } catch (Exception $e) {
                error_log("Database initialization error: " . $e->getMessage());
                throw $e;
            }
            
            try {
                $this->auth = $this->factory->createAuth();
                error_log("Firebase Auth initialized successfully");
            } catch (Exception $e) {
                error_log("Auth initialization error: " . $e->getMessage());
                throw $e;
            }
            
            try {
                $this->messaging = $this->factory->createMessaging();
                error_log("Firebase Messaging initialized successfully");
            } catch (Exception $e) {
                error_log("Messaging initialization error: " . $e->getMessage());
                throw $e;
            }
            
            error_log("Firebase Admin SDK initialized successfully");
            
        } catch (Exception $e) {
            error_log("Firebase initialization error: " . $e->getMessage());
            throw new Exception("Failed to initialize Firebase: " . $e->getMessage());
        }
    }
    
    public function getDatabase(): Database {
        return $this->database;
    }
    
    public function getAuth(): Auth {
        return $this->auth;
    }
    
    public function getMessaging(): Messaging {
        return $this->messaging;
    }
    
    /**
     * Database path constants
     */
    public static function getDbPaths() {
        return [
            'users' => 'users',
            'drivers' => 'drivers',
            'passengers' => 'passengers',
            'trips' => 'trips',
            'locations' => 'locations',
            'notifications' => 'notifications',
            'routes' => 'routes',
            'jeepneys' => 'jeepneys',
            'driverCodes' => 'driverCodes',
            'predictions' => 'predictions'
        ];
    }
    
    /**
     * Route configuration
     */
    public static function getRoutes() {
        return [
            'binloc' => [
                'name' => 'Binloc',
                'color' => '#FFD700',
                'displayName' => 'Binloc'
            ],
            'boquig' => [
                'name' => 'Boquig',
                'color' => '#228B22',
                'displayName' => 'Boquig'
            ],
            'gueset' => [
                'name' => 'Gueset',
                'color' => '#4169E1',
                'displayName' => 'Gueset'
            ],
            'longos' => [
                'name' => 'Longos',
                'color' => '#DC143C',
                'displayName' => 'Longos'
            ],
            'tondaligan' => [
                'name' => 'Tondaligan',
                'color' => '#9370DB',
                'displayName' => 'Tondaligan'
            ]
        ];
    }
    
    /**
     * User roles
     */
    public static function getUserRoles() {
        return [
            'ADMIN' => 'admin',
            'DRIVER' => 'driver',
            'PASSENGER' => 'passenger'
        ];
    }
    
    /**
     * Trip statuses
     */
    public static function getTripStatuses() {
        return [
            'ACTIVE' => 'active',
            'COMPLETED' => 'completed',
            'CANCELLED' => 'cancelled'
        ];
    }
    
    /**
     * Jeepney statuses
     */
    public static function getJeepneyStatuses() {
        return [
            'AVAILABLE' => 'available',
            'FULL' => 'full',
            'OFFLINE' => 'offline'
        ];
    }
    
    /**
     * Validate user authentication token
     */
    public function validateToken($idToken) {
        try {
            $verifiedIdToken = $this->auth->verifyIdToken($idToken);
            $userId = $verifiedIdToken->claims()->get('sub');
            
            // Get user data from database
            $userSnapshot = $this->database->getReference('users/' . $userId)->getSnapshot();
            
            if (!$userSnapshot->exists()) {
                throw new Exception("User not found in database");
            }
            
            return [
                'success' => true,
                'userId' => $userId,
                'userData' => $userSnapshot->getValue()
            ];
            
        } catch (Exception $e) {
            error_log("Token validation error: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * Check if user has required role
     */
    public function hasRole($userId, $requiredRole) {
        try {
            $userSnapshot = $this->database->getReference('users/' . $userId)->getSnapshot();
            
            if (!$userSnapshot->exists()) {
                return false;
            }
            
            $userData = $userSnapshot->getValue();
            return isset($userData['role']) && $userData['role'] === $requiredRole;
            
        } catch (Exception $e) {
            error_log("Role check error: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * Generate unique ID
     */
    public static function generateId() {
        return uniqid() . '_' . mt_rand(1000, 9999);
    }
    
    /**
     * Format timestamp for Philippine timezone
     */
    public static function formatTimestamp($timestamp) {
        $date = new DateTime();
        $date->setTimestamp($timestamp / 1000); // Convert from milliseconds
        $date->setTimezone(new DateTimeZone('Asia/Manila'));
        return $date->format('Y-m-d H:i:s');
    }
    
    /**
     * Calculate distance between two coordinates (Haversine formula)
     */
    public static function calculateDistance($lat1, $lon1, $lat2, $lon2) {
        $earthRadius = 6371; // Earth's radius in kilometers
        
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);
        
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        $distance = $earthRadius * $c;
        
        return $distance;
    }
    
    /**
     * Validate Philippine phone number
     */
    public static function validatePhoneNumber($phone) {
        return preg_match('/^(09|\+639)\d{9}$/', $phone);
    }
    
    /**
     * Validate email address
     */
    public static function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
    
    /**
     * Handle CORS headers
     */
    public static function handleCORS() {
        header("Access-Control-Allow-Origin: *");
        header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
        header("Access-Control-Allow-Headers: Content-Type, Authorization");
        
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit();
        }
    }
    
    /**
     * Send JSON response
     */
    public static function sendResponse($data, $statusCode = 200) {
        http_response_code($statusCode);
        header('Content-Type: application/json');
        echo json_encode($data);
        exit();
    }
    
    /**
     * Send error response
     */
    public static function sendError($message, $statusCode = 400) {
        self::sendResponse([
            'success' => false,
            'error' => $message
        ], $statusCode);
    }
    
    /**
     * Get request data
     */
    public static function getRequestData() {
        $input = file_get_contents('php://input');
        $data = json_decode($input, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON data');
        }
        
        return $data;
    }
    
    /**
     * Log activity
     */
    public function logActivity($userId, $action, $details = []) {
        try {
            $logData = [
                'userId' => $userId,
                'action' => $action,
                'details' => $details,
                'timestamp' => time() * 1000, // Convert to milliseconds
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'userAgent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
            ];
            
            $this->database->getReference('logs')->push($logData);
            
        } catch (Exception $e) {
            error_log("Activity logging error: " . $e->getMessage());
        }
    }
    
    /**
     * Clean up old data
     */
    public function cleanupOldData($days = 30) {
        try {
            $cutoffTime = (time() - ($days * 24 * 60 * 60)) * 1000;
            
            // Clean old locations
            $locationsRef = $this->database->getReference('locations');
            $oldLocations = $locationsRef->orderByChild('timestamp')
                                        ->endAt($cutoffTime)
                                        ->getSnapshot();
            
            if ($oldLocations->exists()) {
                foreach ($oldLocations->getValue() as $key => $location) {
                    $locationsRef->getChild($key)->remove();
                }
            }
            
            // Clean old logs
            $logsRef = $this->database->getReference('logs');
            $oldLogs = $logsRef->orderByChild('timestamp')
                              ->endAt($cutoffTime)
                              ->getSnapshot();
            
            if ($oldLogs->exists()) {
                foreach ($oldLogs->getValue() as $key => $log) {
                    $logsRef->getChild($key)->remove();
                }
            }
            
            error_log("Cleanup completed for data older than $days days");
            
        } catch (Exception $e) {
            error_log("Cleanup error: " . $e->getMessage());
        }
    }
}

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Set timezone
date_default_timezone_set('Asia/Manila');

// Handle CORS
FirebaseConfig::handleCORS();

?>
