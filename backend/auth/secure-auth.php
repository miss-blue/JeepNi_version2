<?php
/**
 * JeepNi Secure Authentication System
 * Production-ready authentication with proper security measures
 */

require_once __DIR__ . '/../config/database.php';

class SecureAuth {
    private $db;
    private $sessionTimeout = 3600; // 1 hour
    
    public function __construct() {
        $this->db = getDB();
        session_start();
    }

    /**
     * Secure user registration with validation
     */
    public function register($email, $password, $fullName, $contactNumber, $role = 'passenger', $driverCode = null) {
        try {
            // Input validation
            if (!$this->validateEmail($email)) {
                return ['success' => false, 'error' => 'Invalid email format'];
            }
            
            if (!$this->validatePassword($password)) {
                return ['success' => false, 'error' => 'Password must be at least 8 characters with uppercase, lowercase, and number'];
            }
            
            if (!in_array($role, ['admin', 'driver', 'passenger'])) {
                return ['success' => false, 'error' => 'Invalid role'];
            }

            // Check if email already exists
            $existingUser = $this->db->fetch("SELECT id FROM users WHERE email = ?", [$email]);
            if ($existingUser) {
                return ['success' => false, 'error' => 'Email already registered'];
            }

            // Validate driver code if driver role
            if ($role === 'driver') {
                if (!$driverCode) {
                    return ['success' => false, 'error' => 'Driver code required for driver registration'];
                }
                
                $driverCodeInfo = $this->validateDriverCode($driverCode);
                if (!$driverCodeInfo['valid']) {
                    return ['success' => false, 'error' => $driverCodeInfo['error']];
                }
            }

            $this->db->beginTransaction();

            // Hash password securely
            $passwordHash = password_hash($password, PASSWORD_ARGON2ID, [
                'memory_cost' => 65536,
                'time_cost' => 4,
                'threads' => 3
            ]);

            // Insert user
            $userData = [
                'email' => $email,
                'password_hash' => $passwordHash,
                'full_name' => $fullName,
                'contact_number' => $contactNumber,
                'role' => $role,
                'is_verified' => true, // Auto-verify for now
                'created_at' => date('Y-m-d H:i:s')
            ];

            $userId = $this->db->insert('users', $userData);

            // If driver, create driver record and mark code as used
            if ($role === 'driver' && $userId) {
                $driverData = [
                    'user_id' => $userId,
                    'driver_code' => $driverCode,
                    'route' => $driverCodeInfo['data']['route'],
                    'jeepney_number' => $driverCodeInfo['data']['jeepney_number'],
                    'created_at' => date('Y-m-d H:i:s')
                ];
                
                $this->db->insert('drivers', $driverData);
                
                // Mark driver code as used
                $this->db->update('driver_codes', 
                    ['is_used' => true, 'used_by' => $userId, 'used_at' => date('Y-m-d H:i:s')],
                    'code = ?', [$driverCode]
                );
            }

            $this->db->commit();

            // Log successful registration
            $this->logAction($userId, 'user_registered', 'users', $userId, null, $userData);

            return [
                'success' => true,
                'message' => 'Registration successful',
                'user_id' => $userId
            ];

        } catch (Exception $e) {
            $this->db->rollback();
            error_log("Registration error: " . $e->getMessage());
            return ['success' => false, 'error' => 'Registration failed'];
        }
    }

    /**
     * Secure login with session management
     */
    public function login($email, $password, $rememberMe = false) {
        try {
            // Rate limiting check
            if ($this->isRateLimited($email)) {
                return ['success' => false, 'error' => 'Too many login attempts. Please try again later.'];
            }

            // Get user from database
            $user = $this->db->fetch("
                SELECT u.*, d.driver_code, d.route, d.jeepney_number, d.status as driver_status 
                FROM users u 
                LEFT JOIN drivers d ON u.id = d.user_id 
                WHERE u.email = ? AND u.is_active = true
            ", [$email]);

            if (!$user || !password_verify($password, $user['password_hash'])) {
                $this->logFailedLogin($email);
                return ['success' => false, 'error' => 'Invalid email or password'];
            }

            // Update last login
            $this->db->update('users', ['last_login' => date('Y-m-d H:i:s')], 'id = ?', [$user['id']]);

            // Create secure session
            $sessionToken = $this->createSession($user['id'], $rememberMe);

            // Prepare user data (exclude sensitive info)
            $userData = [
                'id' => $user['id'],
                'email' => $user['email'],
                'full_name' => $user['full_name'],
                'contact_number' => $user['contact_number'],
                'role' => $user['role'],
                'is_verified' => $user['is_verified'],
                'profile_image_url' => $user['profile_image_url']
            ];

            if ($user['role'] === 'driver') {
                $userData['driver_data'] = [
                    'driver_code' => $user['driver_code'],
                    'route' => $user['route'],
                    'jeepney_number' => $user['jeepney_number'],
                    'status' => $user['driver_status']
                ];
            }

            // Log successful login
            $this->logAction($user['id'], 'user_login', 'users', $user['id']);

            return [
                'success' => true,
                'message' => 'Login successful',
                'user' => $userData,
                'session_token' => $sessionToken
            ];

        } catch (Exception $e) {
            error_log("Login error: " . $e->getMessage());
            return ['success' => false, 'error' => 'Login failed'];
        }
    }

    /**
     * Validate session token
     */
    public function validateSession($token) {
        if (!$token) return false;

        $session = $this->db->fetch("
            SELECT s.*, u.id, u.email, u.full_name, u.role, u.is_active
            FROM user_sessions s
            JOIN users u ON s.user_id = u.id
            WHERE s.session_token = ? AND s.is_active = true AND s.expires_at > NOW()
        ", [$token]);

        if (!$session || !$session['is_active']) {
            return false;
        }

        // Update last activity
        $this->db->update('user_sessions', 
            ['last_activity' => date('Y-m-d H:i:s')], 
            'id = ?', [$session['id']]
        );

        return [
            'id' => $session['user_id'],
            'email' => $session['email'],
            'full_name' => $session['full_name'],
            'role' => $session['role']
        ];
    }

    /**
     * Logout user and invalidate session
     */
    public function logout($token) {
        if ($token) {
            $this->db->update('user_sessions', 
                ['is_active' => false], 
                'session_token = ?', [$token]
            );
        }
        
        session_destroy();
        return ['success' => true, 'message' => 'Logged out successfully'];
    }

    /**
     * Create secure session
     */
    private function createSession($userId, $rememberMe = false) {
        $token = bin2hex(random_bytes(32));
        $expiresAt = $rememberMe ? 
            date('Y-m-d H:i:s', time() + (30 * 24 * 3600)) : // 30 days
            date('Y-m-d H:i:s', time() + $this->sessionTimeout); // 1 hour

        $sessionData = [
            'user_id' => $userId,
            'session_token' => $token,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'expires_at' => $expiresAt,
            'created_at' => date('Y-m-d H:i:s')
        ];

        $this->db->insert('user_sessions', $sessionData);
        
        // Store in PHP session as well
        $_SESSION['user_id'] = $userId;
        $_SESSION['session_token'] = $token;

        return $token;
    }

    /**
     * Validate driver code
     */
    private function validateDriverCode($code) {
        $driverCode = $this->db->fetch("
            SELECT * FROM driver_codes 
            WHERE code = ? AND is_active = true AND is_used = false 
            AND (expires_at IS NULL OR expires_at > NOW())
        ", [$code]);

        if (!$driverCode) {
            return ['valid' => false, 'error' => 'Invalid or expired driver code'];
        }

        return [
            'valid' => true,
            'data' => [
                'route' => $driverCode['route'],
                'jeepney_number' => $driverCode['jeepney_number'],
                'driver_name' => $driverCode['driver_name']
            ]
        ];
    }

    /**
     * Validate email format
     */
    private function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /**
     * Validate password strength
     */
    private function validatePassword($password) {
        return preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)[a-zA-Z\d@$!%*?&]{8,}$/', $password);
    }

    /**
     * Check rate limiting for login attempts
     */
    private function isRateLimited($email) {
        $recentAttempts = $this->db->fetch("
            SELECT COUNT(*) as attempt_count 
            FROM audit_logs 
            WHERE action = 'failed_login' 
            AND new_values->>'email' = ? 
            AND created_at > NOW() - INTERVAL '15 minutes'
        ", [$email]);

        return $recentAttempts && $recentAttempts['attempt_count'] >= 5;
    }

    /**
     * Log failed login attempt
     */
    private function logFailedLogin($email) {
        $this->logAction(null, 'failed_login', 'users', null, null, ['email' => $email]);
    }

    /**
     * Log user actions for audit trail
     */
    private function logAction($userId, $action, $resourceType, $resourceId, $oldValues = null, $newValues = null) {
        $logData = [
            'user_id' => $userId,
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'old_values' => $oldValues ? json_encode($oldValues) : null,
            'new_values' => $newValues ? json_encode($newValues) : null,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'created_at' => date('Y-m-d H:i:s')
        ];

        $this->db->insert('audit_logs', $logData);
    }

    /**
     * Clean up expired sessions
     */
    public function cleanupSessions() {
        return $this->db->query("DELETE FROM user_sessions WHERE expires_at < NOW()");
    }
}
?>