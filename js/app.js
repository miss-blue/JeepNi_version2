// JeepNi Main Application Logic
import { 
    auth, 
    showErrorMessage, 
    showSuccessMessage, 
    validateEmail, 
    validatePhoneNumber,
    hideLoading,
    showLoading 
} from './firebase-config.js';

import { 
    registerUser, 
    loginUser, 
    getCurrentUser, 
    logout as authLogout 
} from './auth.js';

// Global application state
window.JeepNi = {
    currentUser: null,
    selectedRole: null,
    isInitialized: false
};

// Initialize application
document.addEventListener('DOMContentLoaded', async function() {
    console.log('Initializing JeepNi application...');
    
    try {
        // Check authentication state
        auth.onAuthStateChanged(async (user) => {
            if (user) {
                console.log('User authenticated:', user.uid);
                await handleAuthenticatedUser(user);
            } else {
                console.log('User not authenticated');
                handleUnauthenticatedUser();
            }
        });

        // Initialize page-specific functionality
        initializePageSpecific();
        
    } catch (error) {
        console.error('Application initialization failed:', error);
        showErrorMessage('Failed to initialize application. Please refresh the page.');
    }
});

// Handle authenticated user redirection
async function handleAuthenticatedUser(user) {
    try {
        const userRole = await getCurrentUser();
        if (userRole) {
            // Redirect based on role if not already on correct dashboard
            const currentPage = window.location.pathname;
            
            if (currentPage.includes('index.html') || currentPage.includes('login.html') || currentPage.includes('register.html') || currentPage === '/') {
                switch (userRole.role) {
                    case 'admin':
                        window.location.href = 'admin-dashboard.html';
                        break;
                    case 'driver':
                        window.location.href = 'driver-dashboard.html';
                        break;
                    case 'passenger':
                        window.location.href = 'passenger-dashboard.html';
                        break;
                    default:
                        console.error('Unknown user role:', userRole.role);
                        await authLogout();
                }
            }
        }
    } catch (error) {
        console.error('Error handling authenticated user:', error);
    }
}

// Handle unauthenticated user
function handleUnauthenticatedUser() {
    const protectedPages = ['admin-dashboard.html', 'driver-dashboard.html', 'passenger-dashboard.html'];
    const currentPage = window.location.pathname;
    
    if (protectedPages.some(page => currentPage.includes(page))) {
        window.location.href = 'index.html';
    }
}

// Initialize page-specific functionality
function initializePageSpecific() {
    const currentPage = window.location.pathname;
    
    if (currentPage.includes('index.html') || currentPage === '/') {
        initializeLandingPage();
    } else if (currentPage.includes('login.html')) {
        initializeLoginPage();
    } else if (currentPage.includes('register.html')) {
        initializeRegisterPage();
    }
}

// Landing page initialization
function initializeLandingPage() {
    console.log('Initializing landing page...');
    
    // Registration form handler
    const registrationForm = document.getElementById('registrationForm');
    if (registrationForm) {
        registrationForm.addEventListener('submit', handleRegistration);
    }

    // Role selection buttons
    window.selectRole = function(role) {
        console.log('Role selected:', role);
        localStorage.setItem('selectedRole', role);
        window.location.href = 'login.html';
    };

    // Show login modal/redirect
    window.showLogin = function() {
        window.location.href = 'login.html';
    };

    // Smooth scrolling for navigation links
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });
}

// Login page initialization
function initializeLoginPage() {
    console.log('Initializing login page...');
    
    const loginForm = document.getElementById('loginForm');
    if (loginForm) {
        loginForm.addEventListener('submit', handleLogin);
    }
}

// Register page initialization
function initializeRegisterPage() {
    console.log('Initializing register page...');
    
    const registrationForm = document.getElementById('registrationForm');
    if (registrationForm) {
        registrationForm.addEventListener('submit', handleRegistration);
    }
}

// Handle user registration
async function handleRegistration(event) {
    event.preventDefault();
    
    try {
        showLoading();
        
        // Get form data
        const formData = new FormData(event.target);
        const userData = {};
        
        // Handle different form structures
        if (formData.get('fullName')) {
            // Landing page registration form
            userData.fullName = formData.get('fullName');
            userData.email = formData.get('email');
            userData.contactNumber = formData.get('contactNumber');
            userData.password = formData.get('password');
            userData.userType = 'passenger'; // Default for landing page
        } else {
            // Dedicated registration page
            userData.firstName = formData.get('firstName');
            userData.lastName = formData.get('lastName');
            userData.fullName = `${userData.firstName} ${userData.lastName}`;
            userData.email = formData.get('email');
            userData.contactNumber = formData.get('contactNumber');
            userData.password = formData.get('password');
            userData.confirmPassword = formData.get('confirmPassword');
            userData.userType = formData.get('userType');
            userData.driverCode = formData.get('driverCode');
        }

        // Validation
        if (!validateRegistrationData(userData)) {
            return;
        }

        // Register user
        const result = await registerUser(userData);
        
        if (result.success) {
            showSuccessMessage('Registration successful! Please sign in with your credentials.');
            
            // Redirect after short delay
            setTimeout(() => {
                window.location.href = 'login.html';
            }, 2000);
        } else {
            showErrorMessage(result.error || 'Registration failed. Please try again.');
        }
        
    } catch (error) {
        console.error('Registration error:', error);
        showErrorMessage('Registration failed. Please try again.');
    } finally {
        hideLoading();
    }
}

// Handle user login
async function handleLogin(event) {
    event.preventDefault();
    
    try {
        showLoading();
        
        const formData = new FormData(event.target);
        const loginData = {
            email: formData.get('email'),
            password: formData.get('password'),
            driverCode: formData.get('driverCode'),
            role: localStorage.getItem('selectedRole') || 'passenger'
        };

        // Validation
        if (!validateLoginData(loginData)) {
            return;
        }

        // Attempt login
        const result = await loginUser(loginData);
        
        if (result.success) {
            showSuccessMessage('Login successful! Redirecting...');
            // Redirection handled by auth state change
        } else {
            showErrorMessage(result.error || 'Login failed. Please try again.');
        }
        
    } catch (error) {
        console.error('Login error:', error);
        showErrorMessage('Login failed. Please try again.');
    } finally {
        hideLoading();
    }
}

// Validate registration data
function validateRegistrationData(userData) {
    // Email validation
    if (!validateEmail(userData.email)) {
        showErrorMessage('Please enter a valid email address.');
        return false;
    }

    // Phone validation
    if (!validatePhoneNumber(userData.contactNumber)) {
        showErrorMessage('Please enter a valid Philippine phone number (09XXXXXXXXX).');
        return false;
    }

    // Password validation
    if (userData.password.length < 6) {
        showErrorMessage('Password must be at least 6 characters long.');
        return false;
    }

    // Confirm password validation (if present)
    if (userData.confirmPassword && userData.password !== userData.confirmPassword) {
        showErrorMessage('Passwords do not match.');
        return false;
    }

    // Driver code validation
    if (userData.userType === 'driver' && !userData.driverCode) {
        showErrorMessage('Driver code is required for driver registration.');
        return false;
    }

    // Full name validation
    if (!userData.fullName || userData.fullName.trim().length < 2) {
        showErrorMessage('Please enter your full name.');
        return false;
    }

    return true;
}

// Validate login data
function validateLoginData(loginData) {
    if (!validateEmail(loginData.email)) {
        showErrorMessage('Please enter a valid email address.');
        return false;
    }

    if (!loginData.password) {
        showErrorMessage('Please enter your password.');
        return false;
    }

    if (loginData.role === 'driver' && !loginData.driverCode) {
        showErrorMessage('Driver code is required for driver login.');
        return false;
    }

    return true;
}

// Utility functions for dashboard pages
window.logout = async function() {
    try {
        showLoading();
        await authLogout();
        showSuccessMessage('Logged out successfully.');
        window.location.href = 'index.html';
    } catch (error) {
        console.error('Logout error:', error);
        showErrorMessage('Error logging out. Please try again.');
    } finally {
        hideLoading();
    }
};

// Format time duration
window.formatDuration = function(milliseconds) {
    const seconds = Math.floor(milliseconds / 1000);
    const minutes = Math.floor(seconds / 60);
    const hours = Math.floor(minutes / 60);
    
    return `${hours.toString().padStart(2, '0')}:${(minutes % 60).toString().padStart(2, '0')}:${(seconds % 60).toString().padStart(2, '0')}`;
};

// Get current timestamp
window.getCurrentTimestamp = function() {
    return new Date().toISOString();
};

// Format Philippine currency
window.formatCurrency = function(amount) {
    return new Intl.NumberFormat('en-PH', {
        style: 'currency',
        currency: 'PHP'
    }).format(amount);
};

// Get geolocation
window.getCurrentLocation = function() {
    return new Promise((resolve, reject) => {
        if (!navigator.geolocation) {
            reject(new Error('Geolocation is not supported by this browser'));
            return;
        }

        navigator.geolocation.getCurrentPosition(
            (position) => {
                resolve({
                    latitude: position.coords.latitude,
                    longitude: position.coords.longitude,
                    accuracy: position.coords.accuracy,
                    timestamp: Date.now()
                });
            },
            (error) => {
                let message = 'Location access failed';
                switch (error.code) {
                    case error.PERMISSION_DENIED:
                        message = 'Location access denied by user';
                        break;
                    case error.POSITION_UNAVAILABLE:
                        message = 'Location information unavailable';
                        break;
                    case error.TIMEOUT:
                        message = 'Location request timed out';
                        break;
                }
                reject(new Error(message));
            },
            {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 60000
            }
        );
    });
};

// Watch location changes
window.watchLocation = function(callback, errorCallback) {
    if (!navigator.geolocation) {
        errorCallback(new Error('Geolocation is not supported'));
        return null;
    }

    return navigator.geolocation.watchPosition(
        (position) => {
            callback({
                latitude: position.coords.latitude,
                longitude: position.coords.longitude,
                accuracy: position.coords.accuracy,
                timestamp: Date.now()
            });
        },
        (error) => {
            errorCallback(error);
        },
        {
            enableHighAccuracy: true,
            timeout: 10000,
            maximumAge: 60000
        }
    );
};

console.log('JeepNi app.js loaded successfully');
