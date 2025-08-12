// Firebase Configuration
import { initializeApp } from 'https://www.gstatic.com/firebasejs/10.7.1/firebase-app.js';
import { getAuth } from 'https://www.gstatic.com/firebasejs/10.7.1/firebase-auth.js';
import { getDatabase } from 'https://www.gstatic.com/firebasejs/10.7.1/firebase-database.js';
import { getMessaging } from 'https://www.gstatic.com/firebasejs/10.7.1/firebase-messaging.js';

// Firebase configuration for JeepNi project
// Get configuration from window object set by config.php
const firebaseConfig = window.FIREBASE_CONFIG || {
    apiKey: "placeholder-api-key",
    authDomain: "jeepni-6b6fb.firebaseapp.com",
    databaseURL: "https://jeepni-6b6fb-default-rtdb.firebaseio.com",
    projectId: "jeepni-6b6fb",
    storageBucket: "jeepni-6b6fb.appspot.com",
    messagingSenderId: "110459103900478449203",
    appId: "placeholder-app-id"
};

// Initialize Firebase
const app = initializeApp(firebaseConfig);

// Initialize Firebase services
const auth = getAuth(app);
const database = getDatabase(app);
const messaging = getMessaging(app);

// Export for use in other modules
export { auth, database, messaging };

// Database structure helper functions
export const DB_PATHS = {
    users: 'users',
    drivers: 'drivers',
    passengers: 'passengers',
    trips: 'trips',
    locations: 'locations',
    notifications: 'notifications',
    routes: 'routes',
    jeepneys: 'jeepneys',
    driverCodes: 'driverCodes'
};

// Route configuration
export const ROUTES = {
    binloc: {
        name: 'Binloc',
        color: '#FFD700',
        displayName: 'Binloc'
    },
    boquig: {
        name: 'Boquig',
        color: '#228B22',
        displayName: 'Boquig'
    },
    gueset: {
        name: 'Gueset',
        color: '#4169E1',
        displayName: 'Gueset'
    },
    longos: {
        name: 'Longos',
        color: '#DC143C',
        displayName: 'Longos'
    },
    tondaligan: {
        name: 'Tondaligan',
        color: '#9370DB',
        displayName: 'Tondaligan'
    }
};

// User roles
export const USER_ROLES = {
    ADMIN: 'admin',
    DRIVER: 'driver',
    PASSENGER: 'passenger'
};

// Trip statuses
export const TRIP_STATUS = {
    ACTIVE: 'active',
    COMPLETED: 'completed',
    CANCELLED: 'cancelled'
};

// Jeepney statuses
export const JEEPNEY_STATUS = {
    AVAILABLE: 'available',
    FULL: 'full',
    OFFLINE: 'offline'
};

// Helper function to generate unique IDs
export function generateId() {
    return Date.now().toString(36) + Math.random().toString(36).substr(2);
}

// Helper function to format timestamp
export function formatTimestamp(timestamp) {
    const date = new Date(timestamp);
    return date.toLocaleString('en-PH', {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
}

// Helper function to calculate distance between coordinates
export function calculateDistance(lat1, lon1, lat2, lon2) {
    const R = 6371; // Radius of the Earth in km
    const dLat = (lat2 - lat1) * Math.PI / 180;
    const dLon = (lon2 - lon1) * Math.PI / 180;
    const a = 
        Math.sin(dLat/2) * Math.sin(dLat/2) +
        Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * 
        Math.sin(dLon/2) * Math.sin(dLon/2);
    const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
    const distance = R * c; // Distance in km
    return distance;
}

// Helper function to get route color
export function getRouteColor(routeName) {
    return ROUTES[routeName]?.color || '#6C757D';
}

// Helper function to validate phone number (Philippine format)
export function validatePhoneNumber(phone) {
    const phoneRegex = /^(09|\+639)\d{9}$/;
    return phoneRegex.test(phone);
}

// Helper function to validate email
export function validateEmail(email) {
    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return emailRegex.test(email);
}

// Error handling helper
export function handleFirebaseError(error) {
    console.error('Firebase Error:', error);
    
    switch (error.code) {
        case 'auth/user-not-found':
            return 'No user found with this email address.';
        case 'auth/wrong-password':
            return 'Incorrect password. Please try again.';
        case 'auth/email-already-in-use':
            return 'Email address is already registered.';
        case 'auth/weak-password':
            return 'Password should be at least 6 characters long.';
        case 'auth/invalid-email':
            return 'Please enter a valid email address.';
        case 'auth/too-many-requests':
            return 'Too many failed attempts. Please try again later.';
        case 'permission-denied':
            return 'You do not have permission to perform this action.';
        case 'network-request-failed':
            return 'Network error. Please check your internet connection.';
        default:
            return 'An unexpected error occurred. Please try again.';
    }
}

// Success message helper
export function showSuccessMessage(message) {
    const alertDiv = document.getElementById('successAlert');
    const messageSpan = document.getElementById('successMessage');
    
    if (alertDiv && messageSpan) {
        messageSpan.textContent = message;
        alertDiv.classList.remove('d-none');
        
        setTimeout(() => {
            alertDiv.classList.add('d-none');
        }, 5000);
    }
}

// Error message helper
export function showErrorMessage(message) {
    const alertDiv = document.getElementById('errorAlert');
    const messageSpan = document.getElementById('errorMessage');
    
    if (alertDiv && messageSpan) {
        messageSpan.textContent = message;
        alertDiv.classList.remove('d-none');
        
        setTimeout(() => {
            alertDiv.classList.add('d-none');
        }, 5000);
    }
}

// Loading spinner helper
export function showLoading() {
    const spinner = document.getElementById('loadingSpinner');
    if (spinner) {
        spinner.classList.remove('d-none');
    }
}

export function hideLoading() {
    const spinner = document.getElementById('loadingSpinner');
    if (spinner) {
        spinner.classList.add('d-none');
    }
}

console.log('Firebase configuration loaded');
