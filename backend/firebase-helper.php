<?php
/**
 * Firebase Helper for JeepNi Registration System
 * Provides Firebase integration when proper credentials are available
 */

class FirebaseHelper {
    private $isEnabled = false;
    private $database = null;
    
    public function __construct() {
        $this->checkFirebaseAvailability();
    }
    
    private function checkFirebaseAvailability() {
        // Check if Firebase service account exists
        $possiblePaths = [
            __DIR__ . '/../firebase-service-account.json',
            __DIR__ . '/firebase-service-account.json',
            __DIR__ . '/../attached_assets/firebase-service-account.json'
        ];
        
        foreach ($possiblePaths as $path) {
            if (file_exists($path)) {
                try {
                    require_once __DIR__ . '/../vendor/autoload.php';
                    
                    $firebase = (new \Kreait\Firebase\Factory)
                        ->withServiceAccount($path)
                        ->withDatabaseUri('https://jeepni-6b6fb-default-rtdb.firebaseio.com');
                    
                    $this->database = $firebase->createDatabase();
                    $this->isEnabled = true;
                    
                    error_log("Firebase integration enabled successfully");
                    return;
                    
                } catch (Exception $e) {
                    error_log("Firebase initialization failed: " . $e->getMessage());
                }
            }
        }
        
        error_log("Firebase integration disabled - no valid credentials found");
    }
    
    public function isEnabled() {
        return $this->isEnabled;
    }
    
    public function getDatabase() {
        return $this->database;
    }
    
    public function saveUser($userId, $userData) {
        if (!$this->isEnabled) {
            return false;
        }
        
        try {
            $this->database->getReference('users/' . $userId)->set($userData);
            return true;
        } catch (Exception $e) {
            error_log("Firebase save error: " . $e->getMessage());
            return false;
        }
    }
    
    public function checkUserExists($email = null, $contactNumber = null) {
        if (!$this->isEnabled) {
            return false;
        }
        
        try {
            $users = $this->database->getReference('users')->getValue() ?: [];
            
            foreach ($users as $user) {
                if ($email && isset($user['email']) && $user['email'] === $email) {
                    return true;
                }
                if ($contactNumber && isset($user['contactNumber']) && $user['contactNumber'] === $contactNumber) {
                    return true;
                }
            }
            
            return false;
        } catch (Exception $e) {
            error_log("Firebase check error: " . $e->getMessage());
            return false;
        }
    }
    
    public function syncLocalToFirebase($usersFile) {
        if (!$this->isEnabled) {
            return false;
        }
        
        try {
            if (!file_exists($usersFile)) {
                return false;
            }
            
            $localUsers = json_decode(file_get_contents($usersFile), true) ?: [];
            
            foreach ($localUsers as $user) {
                if (isset($user['userId'])) {
                    $this->saveUser($user['userId'], $user);
                }
            }
            
            error_log("Local users synced to Firebase successfully");
            return true;
            
        } catch (Exception $e) {
            error_log("Firebase sync error: " . $e->getMessage());
            return false;
        }
    }
    
    public function saveTrip($tripId, $tripData) {
        if (!$this->isEnabled) {
            return false;
        }
        
        try {
            $this->database->getReference('trips/' . $tripId)->set($tripData);
            return true;
        } catch (Exception $e) {
            error_log("Firebase trip save error: " . $e->getMessage());
            return false;
        }
    }
    
    public function updateTrip($tripId, $updateData) {
        if (!$this->isEnabled) {
            return false;
        }
        
        try {
            $this->database->getReference('trips/' . $tripId)->update($updateData);
            return true;
        } catch (Exception $e) {
            error_log("Firebase trip update error: " . $e->getMessage());
            return false;
        }
    }
    
    public function getAllTrips() {
        if (!$this->isEnabled) {
            return [];
        }
        
        try {
            $trips = $this->database->getReference('trips')->getValue() ?: [];
            return array_values($trips); // Convert to indexed array
        } catch (Exception $e) {
            error_log("Firebase trip fetch error: " . $e->getMessage());
            return [];
        }
    }
    
    public function getActiveTrip($driverCode) {
        if (!$this->isEnabled) {
            return null;
        }
        
        try {
            $trips = $this->database->getReference('trips')->getValue() ?: [];
            
            foreach ($trips as $trip) {
                if (isset($trip['driver_code']) && $trip['driver_code'] === $driverCode && 
                    isset($trip['status']) && $trip['status'] === 'In Progress') {
                    return $trip;
                }
            }
            
            return null;
        } catch (Exception $e) {
            error_log("Firebase active trip fetch error: " . $e->getMessage());
            return null;
        }
    }
}

// Create global Firebase helper instance
$GLOBALS['firebaseHelper'] = new FirebaseHelper();

// Function to get Firebase helper instance
function getFirebaseHelper() {
    return $GLOBALS['firebaseHelper'];
}
?>