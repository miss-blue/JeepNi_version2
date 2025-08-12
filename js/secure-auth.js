/**
 * JeepNi Secure Authentication Helper
 * Handles authentication checks and session management for secure dashboards
 */

console.log('JeepNi secure-auth.js loaded successfully');

// Check authentication status
function checkAuth() {
    try {
        const session = localStorage.getItem('jeepniUserSession');
        if (!session) {
            console.log('No session found, redirecting to login');
            // Add a small delay to prevent rapid redirects
            setTimeout(() => {
                window.location.href = '/login.html';
            }, 100);
            return false;
        }

        const sessionData = JSON.parse(session);
        if (!sessionData.user || !sessionData.sessionToken) {
            console.log('Invalid session data, redirecting to login');
            localStorage.removeItem('jeepniUserSession');
            setTimeout(() => {
                window.location.href = '/login.html';
            }, 100);
            return false;
        }

        console.log('Valid session found for:', sessionData.user.fullName);
        return sessionData;
    } catch (error) {
        console.error('Auth check error:', error);
        localStorage.removeItem('jeepniUserSession');
        setTimeout(() => {
            window.location.href = '/login.html';
        }, 100);
        return false;
    }
}

// Initialize authentication on page load
document.addEventListener('DOMContentLoaded', function() {
    console.log('Initializing secure authentication...');
    
    // Add a small delay to allow session to be properly stored
    setTimeout(() => {
        const session = checkAuth();
        
        if (session) {
            // Update admin info display
            const adminInfo = document.getElementById('adminInfo');
            if (adminInfo) {
                adminInfo.textContent = session.user.fullName + ' (' + session.user.role + ')';
            }
            
            console.log('Admin dashboard initialized for:', session.user.fullName);
        }
    }, 200);
});

// Logout function
function logout() {
    console.log('Logging out admin user...');
    localStorage.removeItem('jeepniUserSession');
    window.location.href = '/login.html';
}

// Export functions for global use
window.checkAuth = checkAuth;
window.logout = logout;