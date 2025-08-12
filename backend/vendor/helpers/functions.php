<?php
/**
 * Helper Functions for JeepNi Backend
 */

if (!function_exists('sanitizeInput')) {
    /**
     * Sanitize user input
     */
    function sanitizeInput($input) {
        if (is_array($input)) {
            return array_map('sanitizeInput', $input);
        }
        
        return htmlspecialchars(strip_tags(trim($input)), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('validateEmail')) {
    /**
     * Validate email address
     */
    function validateEmail($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }
}

if (!function_exists('generateUUID')) {
    /**
     * Generate a UUID v4
     */
    function generateUUID() {
        return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            mt_rand(0, 0xffff), mt_rand(0, 0xffff),
            mt_rand(0, 0xffff),
            mt_rand(0, 0x0fff) | 0x4000,
            mt_rand(0, 0x3fff) | 0x8000,
            mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
        );
    }
}

if (!function_exists('logActivity')) {
    /**
     * Log system activity
     */
    function logActivity($message, $level = 'INFO', $context = []) {
        $timestamp = date('Y-m-d H:i:s');
        $contextStr = !empty($context) ? json_encode($context) : '';
        $logEntry = "[{$timestamp}] {$level}: {$message} {$contextStr}" . PHP_EOL;
        
        $logFile = __DIR__ . '/../../logs/jeepni_' . date('Y-m-d') . '.log';
        
        // Create logs directory if it doesn't exist
        $logDir = dirname($logFile);
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
        
        file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
    }
}

if (!function_exists('isValidRoute')) {
    /**
     * Validate route name
     */
    function isValidRoute($route) {
        $validRoutes = ['binloc', 'boquig', 'gueset', 'longos', 'tondaligan'];
        return in_array(strtolower($route), $validRoutes);
    }
}

if (!function_exists('formatPhilippinePhoneNumber')) {
    /**
     * Format Philippine phone number
     */
    function formatPhilippinePhoneNumber($phone) {
        // Remove all non-numeric characters except +
        $cleaned = preg_replace('/[^\d+]/', '', $phone);
        
        // Convert to international format (+63)
        if (preg_match('/^09\d{9}$/', $cleaned)) {
            return '+63' . substr($cleaned, 1);
        } elseif (preg_match('/^639\d{9}$/', $cleaned)) {
            return '+' . $cleaned;
        } elseif (preg_match('/^\+639\d{9}$/', $cleaned)) {
            return $cleaned;
        } elseif (preg_match('/^9\d{9}$/', $cleaned)) {
            return '+63' . $cleaned;
        }
        
        return $phone; // Return original if no pattern matches
    }
}

if (!function_exists('calculateDistance')) {
    /**
     * Calculate distance between two coordinates using Haversine formula
     */
    function calculateDistance($lat1, $lon1, $lat2, $lon2) {
        $earthRadius = 6371; // km

        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat/2) * sin($dLat/2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon/2) * sin($dLon/2);

        $c = 2 * atan2(sqrt($a), sqrt(1-$a));
        
        return $earthRadius * $c;
    }
}

if (!function_exists('estimateETA')) {
    /**
     * Estimate ETA based on distance
     */
    function estimateETA($distanceKm, $avgSpeedKmh = 15) {
        $timeHours = $distanceKm / $avgSpeedKmh;
        $timeMinutes = round($timeHours * 60);
        return max($timeMinutes, 1); // Minimum 1 minute
    }
}

if (!function_exists('generateSecureToken')) {
    /**
     * Generate a secure random token
     */
    function generateSecureToken($length = 32) {
        if (function_exists('random_bytes')) {
            return bin2hex(random_bytes($length / 2));
        } elseif (function_exists('openssl_random_pseudo_bytes')) {
            return bin2hex(openssl_random_pseudo_bytes($length / 2));
        } else {
            // Fallback to less secure method
            return substr(str_shuffle(str_repeat('0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ', ceil($length/62))), 1, $length);
        }
    }
}

if (!function_exists('rateLimitCheck')) {
    /**
     * Simple rate limiting check
     */
    function rateLimitCheck($identifier, $maxRequests = 100, $timeWindow = 3600) {
        $cacheFile = __DIR__ . '/../../cache/rate_limit_' . md5($identifier) . '.json';
        
        // Create cache directory if it doesn't exist
        $cacheDir = dirname($cacheFile);
        if (!is_dir($cacheDir)) {
            mkdir($cacheDir, 0755, true);
        }
        
        $now = time();
        $data = [];
        
        if (file_exists($cacheFile)) {
            $data = json_decode(file_get_contents($cacheFile), true) ?: [];
        }
        
        // Clean old entries
        $data = array_filter($data, function($timestamp) use ($now, $timeWindow) {
            return ($now - $timestamp) < $timeWindow;
        });
        
        // Check if limit exceeded
        if (count($data) >= $maxRequests) {
            return false;
        }
        
        // Add current request
        $data[] = $now;
        file_put_contents($cacheFile, json_encode($data));
        
        return true;
    }
}

if (!function_exists('compressOutput')) {
    /**
     * Compress output for better performance
     */
    function compressOutput($output) {
        if (function_exists('gzencode') && isset($_SERVER['HTTP_ACCEPT_ENCODING']) && 
            strpos($_SERVER['HTTP_ACCEPT_ENCODING'], 'gzip') !== false) {
            header('Content-Encoding: gzip');
            return gzencode($output);
        }
        
        return $output;
    }
}
?>
