<?php
/**
 * JeepNi Configuration Script
 * Provides Firebase configuration to frontend with environment variables
 */

// Set proper headers
header('Content-Type: application/javascript');
header('Access-Control-Allow-Origin: *');
header('Cache-Control: no-cache, must-revalidate');

// Get Firebase credentials from environment variables
$firebaseApiKey = getenv('VITE_FIREBASE_API_KEY') ?: '';
$firebaseAppId = getenv('VITE_FIREBASE_APP_ID') ?: '';

// Output JavaScript configuration
echo "// Firebase Configuration for JeepNi
window.FIREBASE_CONFIG = {
    apiKey: '" . addslashes($firebaseApiKey) . "',
    authDomain: 'jeepni-6b6fb.firebaseapp.com',
    databaseURL: 'https://jeepni-6b6fb-default-rtdb.firebaseio.com',
    projectId: 'jeepni-6b6fb',
    storageBucket: 'jeepni-6b6fb.appspot.com',
    messagingSenderId: '110459103900478449203',
    appId: '" . addslashes($firebaseAppId) . "'
};

console.log('Firebase configuration loaded from server');
";
?>