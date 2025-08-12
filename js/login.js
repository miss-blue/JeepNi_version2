/**
 * JeepNi Login System JavaScript
 * Handles user authentication and role-based redirection
 */

console.log('JeepNi login.js loaded successfully');

class LoginManager {
    constructor() {
        this.loginForm = null;
        this.isLoading = false;
        this.init();
    }

    init() {
        console.log('Initializing login manager...');
        this.setupEventListeners();
        this.checkExistingSession();
    }

    setupEventListeners() {
        // Wait for DOM to be ready
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', () => {
                this.bindFormEvents();
            });
        } else {
            this.bindFormEvents();
        }
    }

    bindFormEvents() {
        this.loginForm = document.getElementById('loginForm');
        
        if (this.loginForm) {
            console.log('Login form found, binding events');
            this.loginForm.addEventListener('submit', (e) => this.handleLogin(e));
            
            // Add real-time validation
            const loginInput = document.getElementById('loginIdentifier');
            const passwordInput = document.getElementById('password');
            
            if (loginInput) {
                loginInput.addEventListener('input', () => this.validateField(loginInput));
            }
            
            if (passwordInput) {
                passwordInput.addEventListener('input', () => this.validateField(passwordInput));
            }
        } else {
            console.log('Login form not found, retrying in 500ms');
            setTimeout(() => this.bindFormEvents(), 500);
        }
    }

    validateField(field) {
        const errorElement = document.getElementById(field.id + 'Error');
        
        if (field.value.trim() === '') {
            this.showFieldError(field, errorElement, 'This field is required');
            return false;
        } else {
            this.clearFieldError(field, errorElement);
            return true;
        }
    }

    showFieldError(field, errorElement, message) {
        field.classList.add('is-invalid');
        if (errorElement) {
            errorElement.textContent = message;
            errorElement.style.display = 'block';
        }
    }

    clearFieldError(field, errorElement) {
        field.classList.remove('is-invalid');
        if (errorElement) {
            errorElement.textContent = '';
            errorElement.style.display = 'none';
        }
    }

    async handleLogin(event) {
        event.preventDefault();
        
        if (this.isLoading) {
            console.log('Login already in progress');
            return;
        }

        console.log('Handling login submission');
        
        const formData = new FormData(this.loginForm);
        const loginData = {
            loginIdentifier: formData.get('loginIdentifier').trim(),
            password: formData.get('password')
        };

        // Validate form data
        if (!this.validateLoginData(loginData)) {
            return;
        }

        this.setLoadingState(true);

        try {
            console.log('Sending login request...');
            
            const response = await fetch('/backend/simple-login.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(loginData)
            });

            const result = await response.json();
            console.log('Login response:', result);

            if (result.success) {
                this.handleLoginSuccess(result);
            } else {
                this.handleLoginError(result.error || 'Login failed');
            }

        } catch (error) {
            console.error('Login error:', error);
            this.handleLoginError('Network error. Please check your connection and try again.');
        } finally {
            this.setLoadingState(false);
        }
    }

    validateLoginData(data) {
        let isValid = true;
        
        const loginInput = document.getElementById('loginIdentifier');
        const passwordInput = document.getElementById('password');
        const loginError = document.getElementById('loginIdentifierError');
        const passwordError = document.getElementById('passwordError');

        // Validate login identifier
        if (!data.loginIdentifier) {
            this.showFieldError(loginInput, loginError, 'Email or phone number is required');
            isValid = false;
        } else {
            this.clearFieldError(loginInput, loginError);
        }

        // Validate password
        if (!data.password) {
            this.showFieldError(passwordInput, passwordError, 'Password is required');
            isValid = false;
        } else {
            this.clearFieldError(passwordInput, passwordError);
        }

        return isValid;
    }

    handleLoginSuccess(result) {
        console.log('Login successful:', result.user.role);
        
        // Store user session data
        this.storeUserSession(result);
        
        // Show success message
        this.showAlert('Login successful! Redirecting...', 'success');
        
        // Redirect after short delay
        setTimeout(() => {
            console.log('Redirecting to:', result.redirectUrl);
            window.location.href = result.redirectUrl;
        }, 1000);
    }

    handleLoginError(errorMessage) {
        console.error('Login failed:', errorMessage);
        this.showAlert(errorMessage, 'error');
        
        // Reset form if needed
        const passwordInput = document.getElementById('password');
        if (passwordInput) {
            passwordInput.value = '';
            passwordInput.focus();
        }
    }

    storeUserSession(loginResult) {
        // Store user data in localStorage for session management
        const sessionData = {
            user: loginResult.user,
            sessionToken: loginResult.sessionToken,
            loginTime: Date.now(),
            redirectUrl: loginResult.redirectUrl
        };
        
        localStorage.setItem('jeepniUserSession', JSON.stringify(sessionData));
        console.log('User session stored');
    }

    checkExistingSession() {
        const sessionData = localStorage.getItem('jeepniUserSession');
        
        if (sessionData) {
            try {
                const session = JSON.parse(sessionData);
                const sessionAge = Date.now() - session.loginTime;
                const maxSessionAge = 24 * 60 * 60 * 1000; // 24 hours
                
                if (sessionAge < maxSessionAge) {
                    console.log('Valid session found, redirecting...');
                    console.log('User role:', session.user.role);
                    
                    // Get proper redirect URL based on user role
                    let redirectUrl;
                    if (session.user.role === 'driver') {
                        redirectUrl = '/secure-driver-dashboard.html';
                    } else if (session.user.role === 'passenger') {
                        redirectUrl = '/secure-passenger-dashboard.html';
                    } else if (session.user.role === 'admin') {
                        redirectUrl = '/secure-admin-dashboard.html';
                    } else {
                        redirectUrl = '/secure-passenger-dashboard.html'; // Default
                    }
                    
                    console.log('Redirect URL:', redirectUrl);
                    window.location.href = redirectUrl;
                    return;
                }
            } catch (error) {
                console.error('Invalid session data:', error);
            }
            
            // Clear invalid session
            localStorage.removeItem('jeepniUserSession');
        }
    }

    setLoadingState(loading) {
        this.isLoading = loading;
        
        const submitButton = document.querySelector('button[type="submit"]');
        const loginInputs = document.querySelectorAll('#loginForm input');
        
        if (submitButton) {
            submitButton.disabled = loading;
            submitButton.innerHTML = loading 
                ? '<span class="spinner-border spinner-border-sm me-2"></span>Logging in...'
                : 'Login';
        }
        
        loginInputs.forEach(input => {
            input.disabled = loading;
        });
    }

    showAlert(message, type = 'info') {
        // Remove existing alerts
        const existingAlerts = document.querySelectorAll('.alert');
        existingAlerts.forEach(alert => alert.remove());
        
        // Create new alert
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${type === 'error' ? 'danger' : type} alert-dismissible fade show`;
        alertDiv.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
        
        // Insert alert before the form
        const form = document.getElementById('loginForm');
        if (form && form.parentNode) {
            form.parentNode.insertBefore(alertDiv, form);
        }
        
        // Auto-remove success alerts after 3 seconds
        if (type === 'success') {
            setTimeout(() => {
                if (alertDiv.parentNode) {
                    alertDiv.remove();
                }
            }, 3000);
        }
    }

    // Utility method to get current user session
    static getCurrentUser() {
        const sessionData = localStorage.getItem('jeepniUserSession');
        if (sessionData) {
            try {
                const session = JSON.parse(sessionData);
                const sessionAge = Date.now() - session.loginTime;
                const maxSessionAge = 24 * 60 * 60 * 1000; // 24 hours
                
                if (sessionAge < maxSessionAge) {
                    return session.user;
                }
            } catch (error) {
                console.error('Invalid session data:', error);
            }
        }
        return null;
    }

    // Utility method to logout
    static logout() {
        localStorage.removeItem('jeepniUserSession');
        window.location.href = '/login.html';
    }
}

// Initialize login manager when script loads
const loginManager = new LoginManager();

// Make utility methods available globally
window.JeepNi = window.JeepNi || {};
window.JeepNi.getCurrentUser = LoginManager.getCurrentUser;
window.JeepNi.logout = LoginManager.logout;

console.log('JeepNi login system initialized');