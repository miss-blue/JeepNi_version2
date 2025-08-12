<?php

/**
 * Composer Autoloader for JeepNi Backend
 * 
 * This file provides a basic autoloader for the required dependencies.
 * In a production environment, you would install these via Composer.
 * 
 * Required packages for this project:
 * - kreait/firebase-php (Firebase Admin SDK)
 * - dompdf/dompdf (PDF generation)
 * - vlucas/phpdotenv (Environment variables)
 */

// Check if Composer's actual autoloader exists
if (file_exists(__DIR__ . '/../../vendor/autoload.php')) {
    require_once __DIR__ . '/../../vendor/autoload.php';
    return;
}

// Fallback autoloader implementation
spl_autoload_register(function ($className) {
    // Convert namespace to file path
    $file = __DIR__ . '/src/' . str_replace('\\', '/', $className) . '.php';
    
    if (file_exists($file)) {
        require_once $file;
        return true;
    }
    
    // Try alternative paths for common libraries
    $alternativePaths = [
        'Kreait\\Firebase\\' => __DIR__ . '/kreait/firebase-php/src/',
        'Dompdf\\' => __DIR__ . '/dompdf/dompdf/src/',
        'Dotenv\\' => __DIR__ . '/vlucas/phpdotenv/src/'
    ];
    
    foreach ($alternativePaths as $namespace => $path) {
        if (strpos($className, $namespace) === 0) {
            $relativePath = substr($className, strlen($namespace));
            $file = $path . str_replace('\\', '/', $relativePath) . '.php';
            
            if (file_exists($file)) {
                require_once $file;
                return true;
            }
        }
    }
    
    return false;
});

// Load environment variables if available
if (class_exists('Dotenv\\Dotenv')) {
    try {
        $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../..');
        $dotenv->load();
    } catch (Exception $e) {
        error_log('Could not load .env file: ' . $e->getMessage());
    }
}

// Define version constants
if (!defined('JEEPNI_VERSION')) {
    define('JEEPNI_VERSION', '1.0.0');
}

if (!defined('FIREBASE_SDK_VERSION')) {
    define('FIREBASE_SDK_VERSION', '7.0');
}

// Error reporting for development
if ($_ENV['APP_ENV'] ?? 'production' === 'development') {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
} else {
    error_reporting(E_ERROR | E_WARNING | E_PARSE);
    ini_set('display_errors', 0);
}

// Set timezone
date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'Asia/Manila');

// Load helper functions
require_once __DIR__ . '/helpers/functions.php';

/**
 * Installation Instructions:
 * 
 * To properly set up the dependencies, run the following commands:
 * 
 * 1. Install Composer (if not already installed):
 *    curl -sS https://getcomposer.org/installer | php
 *    sudo mv composer.phar /usr/local/bin/composer
 * 
 * 2. Create composer.json in the backend directory:
 *    {
 *        "require": {
 *            "kreait/firebase-php": "^7.0",
 *            "dompdf/dompdf": "^2.0",
 *            "vlucas/phpdotenv": "^5.0"
 *        },
 *        "autoload": {
 *            "psr-4": {
 *                "JeepNi\\": "src/"
 *            }
 *        }
 *    }
 * 
 * 3. Install dependencies:
 *    cd backend && composer install
 * 
 * 4. Create .env file with your Firebase credentials:
 *    FIREBASE_PROJECT_ID=your-project-id
 *    FIREBASE_PRIVATE_KEY_ID=your-private-key-id
 *    FIREBASE_PRIVATE_KEY="your-private-key"
 *    FIREBASE_CLIENT_EMAIL=your-client-email
 *    FIREBASE_CLIENT_ID=your-client-id
 *    FIREBASE_CLIENT_CERT_URL=your-client-cert-url
 *    FIREBASE_DATABASE_URL=https://your-project-default-rtdb.firebaseio.com
 *    SMS_API_KEY=your-sms-api-key
 *    SMS_API_URL=your-sms-api-endpoint
 */
?>
