// JeepNi Registration Module
window.RegistrationManager = class RegistrationManager {
    constructor() {
        this.apiBaseUrl = '/backend/simple-register.php';
        this.driverCodesApiUrl = '/backend/driver-codes.php';
        this.currentRole = null;
        this.availableDriverCodes = [];
        this.staticDriverCodes = [
            { code: 'DRIVER001', route: 'binloc', jeepneyNumber: 'ABC-123', driverName: 'Juan Dela Cruz', isActive: true, isUsed: false },
            { code: 'DRIVER002', route: 'boquig', jeepneyNumber: 'DEF-456', driverName: 'Maria Santos', isActive: true, isUsed: false },
            { code: 'DRIVER003', route: 'gueset', jeepneyNumber: 'GHI-789', driverName: 'Pedro Garcia', isActive: true, isUsed: false },
            { code: 'BIN001', route: 'binloc', jeepneyNumber: 'BIN-001', driverName: 'Rodrigo Santos', isActive: true, isUsed: false },
            { code: 'BOQ001', route: 'boquig', jeepneyNumber: 'BOQ-001', driverName: 'Elena Cruz', isActive: true, isUsed: false },
            { code: 'GUE001', route: 'gueset', jeepneyNumber: 'GUE-001', driverName: 'Miguel Torres', isActive: true, isUsed: false },
            { code: 'LON001', route: 'longos', jeepneyNumber: 'LON-001', driverName: 'Rosa Mendoza', isActive: true, isUsed: false },
            { code: 'TON001', route: 'tondaligan', jeepneyNumber: 'TON-001', driverName: 'Jose Rivera', isActive: true, isUsed: false }
        ];
        this.init();
    }

    init() {
        this.setupEventListeners();
        this.checkSelectedRole();
        this.loadDriverCodes();
    }

    setupEventListeners() {
        // Registration form
        const registrationForm = document.getElementById('registrationForm');
        if (registrationForm) {
            registrationForm.addEventListener('submit', (e) => this.handleRegistration(e));
        }

        // Role selection buttons
        const roleButtons = document.querySelectorAll('[data-role]');
        roleButtons.forEach(button => {
            button.addEventListener('click', (e) => {
                const role = e.target.dataset.role;
                this.selectRole(role);
            });
        });

        // Driver code validation
        const driverCodeInput = document.getElementById('driverCode');
        if (driverCodeInput) {
            driverCodeInput.addEventListener('blur', (e) => this.validateDriverCode(e.target.value));
            driverCodeInput.addEventListener('input', (e) => this.clearDriverCodeValidation());
        }

        // Form validation
        this.setupFormValidation();
    }

    checkSelectedRole() {
        const urlParams = new URLSearchParams(window.location.search);
        const roleParam = urlParams.get('role');
        const storedRole = localStorage.getItem('selectedRole');
        
        this.currentRole = roleParam || storedRole || 'passenger';
        this.updateUIForRole(this.currentRole);
        
        // Update localStorage
        localStorage.setItem('selectedRole', this.currentRole);
    }

    selectRole(role) {
        this.currentRole = role;
        localStorage.setItem('selectedRole', role);
        this.updateUIForRole(role);
    }

    updateUIForRole(role) {
        const roleDisplay = document.getElementById('roleDisplay');
        const driverFields = document.getElementById('driverFields');
        const roleButtons = document.querySelectorAll('[data-role]');
        
        // Update role display
        if (roleDisplay) {
            if (role === 'driver') {
                roleDisplay.textContent = 'Manong Driver Registration';
                roleDisplay.className = 'badge bg-warning text-dark fs-5 p-3';
            } else {
                roleDisplay.textContent = 'Passenger/Student Registration';
                roleDisplay.className = 'badge bg-primary fs-5 p-3';
            }
        }

        // Show/hide driver-specific fields
        if (driverFields) {
            if (role === 'driver') {
                driverFields.classList.remove('d-none');
                this.makeDriverFieldsRequired(true);
            } else {
                driverFields.classList.add('d-none');
                this.makeDriverFieldsRequired(false);
            }
        }

        // Update role buttons
        roleButtons.forEach(button => {
            button.classList.remove('active');
            if (button.dataset.role === role) {
                button.classList.add('active');
            }
        });
    }

    makeDriverFieldsRequired(required) {
        const driverInputs = document.querySelectorAll('#driverFields input, #driverFields select');
        driverInputs.forEach(input => {
            input.required = required;
        });
    }

    async loadDriverCodes() {
        try {
            // Use static driver codes for now
            this.availableDriverCodes = this.staticDriverCodes.filter(code => 
                code.isActive && !code.isUsed
            );
            console.log('Available driver codes loaded:', this.availableDriverCodes.length);
        } catch (error) {
            console.error('Error loading driver codes:', error);
            // Fallback to static codes
            this.availableDriverCodes = this.staticDriverCodes;
        }
    }

    isCodeExpired(code) {
        return code.expiresAt && code.expiresAt < Date.now();
    }

    async validateDriverCode(code) {
        const driverCodeInput = document.getElementById('driverCode');
        const validationDiv = document.getElementById('driverCodeValidation');
        
        if (!code || code.trim().length === 0) {
            this.clearDriverCodeValidation();
            return;
        }

        code = code.trim().toUpperCase();
        
        // Find matching code
        const matchingCode = this.availableDriverCodes.find(dc => dc.code === code);
        
        if (matchingCode) {
            this.showDriverCodeValidation('success', 
                `Valid code for ${matchingCode.driverName} - ${matchingCode.route.toUpperCase()} Route (${matchingCode.jeepneyNumber})`
            );
            
            // Pre-fill driver information
            this.prefillDriverInfo(matchingCode);
            
            return true;
        } else {
            this.showDriverCodeValidation('error', 
                'Invalid driver code. Please check with your administrator.'
            );
            return false;
        }
    }

    prefillDriverInfo(codeData) {
        const routeSelect = document.getElementById('assignedRoute');
        const jeepneyInput = document.getElementById('jeepneyNumber');
        
        if (routeSelect) {
            routeSelect.value = codeData.route;
            routeSelect.disabled = true;
        }
        
        if (jeepneyInput) {
            jeepneyInput.value = codeData.jeepneyNumber;
            jeepneyInput.disabled = true;
        }
    }

    showDriverCodeValidation(type, message) {
        const validationDiv = document.getElementById('driverCodeValidation');
        if (validationDiv) {
            const alertClass = type === 'success' ? 'alert-success' : 'alert-danger';
            const iconClass = type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle';
            
            validationDiv.innerHTML = `
                <div class="alert ${alertClass} alert-sm">
                    <i class="fas ${iconClass} me-2"></i>${message}
                </div>
            `;
        }
    }

    clearDriverCodeValidation() {
        const validationDiv = document.getElementById('driverCodeValidation');
        if (validationDiv) {
            validationDiv.innerHTML = '';
        }
        
        // Re-enable route and jeepney fields
        const routeSelect = document.getElementById('assignedRoute');
        const jeepneyInput = document.getElementById('jeepneyNumber');
        
        if (routeSelect) routeSelect.disabled = false;
        if (jeepneyInput) jeepneyInput.disabled = false;
    }

    setupFormValidation() {
        const form = document.getElementById('registrationForm');
        if (!form) return;

        // Real-time validation
        const inputs = form.querySelectorAll('input, select');
        inputs.forEach(input => {
            input.addEventListener('blur', () => this.validateField(input));
            input.addEventListener('input', () => this.clearFieldError(input));
        });

        // Password confirmation validation
        const password = document.getElementById('password');
        const confirmPassword = document.getElementById('confirmPassword');
        
        if (password && confirmPassword) {
            confirmPassword.addEventListener('input', () => {
                this.validatePasswordMatch(password.value, confirmPassword.value);
            });
        }
    }

    validateField(field) {
        const value = field.value.trim();
        let isValid = true;
        let errorMessage = '';

        switch (field.type) {
            case 'email':
                if (value && !this.isValidEmail(value)) {
                    isValid = false;
                    errorMessage = 'Please enter a valid email address';
                }
                break;
            case 'tel':
                if (value && !this.isValidPhoneNumber(value)) {
                    isValid = false;
                    errorMessage = 'Please enter a valid phone number';
                }
                break;
            case 'password':
                if (value && value.length < 6) {
                    isValid = false;
                    errorMessage = 'Password must be at least 6 characters long';
                }
                break;
        }

        if (field.id === 'fullName' && value) {
            if (value.length < 2) {
                isValid = false;
                errorMessage = 'Full name must be at least 2 characters long';
            }
        }

        this.showFieldValidation(field, isValid, errorMessage);
        return isValid;
    }

    validatePasswordMatch(password, confirmPassword) {
        const confirmField = document.getElementById('confirmPassword');
        if (password !== confirmPassword) {
            this.showFieldValidation(confirmField, false, 'Passwords do not match');
            return false;
        } else {
            this.showFieldValidation(confirmField, true, '');
            return true;
        }
    }

    showFieldValidation(field, isValid, errorMessage) {
        const errorDiv = field.parentNode.querySelector('.field-error');
        
        if (errorDiv) {
            errorDiv.remove();
        }

        if (!isValid && errorMessage) {
            field.classList.add('is-invalid');
            const errorElement = document.createElement('div');
            errorElement.className = 'field-error text-danger small mt-1';
            errorElement.textContent = errorMessage;
            field.parentNode.appendChild(errorElement);
        } else {
            field.classList.remove('is-invalid');
            if (isValid && field.value.trim()) {
                field.classList.add('is-valid');
            }
        }
    }

    clearFieldError(field) {
        field.classList.remove('is-invalid', 'is-valid');
        const errorDiv = field.parentNode.querySelector('.field-error');
        if (errorDiv) {
            errorDiv.remove();
        }
    }

    isValidEmail(email) {
        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        return emailRegex.test(email);
    }

    isValidPhoneNumber(phone) {
        // Philippine phone number validation
        const phoneRegex = /^(\+63|63|0)?[0-9]{10}$/;
        return phoneRegex.test(phone.replace(/\s+/g, ''));
    }

    async handleRegistration(event) {
        event.preventDefault();
        
        // Validate all fields
        const form = event.target;
        const inputs = form.querySelectorAll('input[required], select[required]');
        let isFormValid = true;
        
        inputs.forEach(input => {
            if (!this.validateField(input)) {
                isFormValid = false;
            }
        });

        // Additional driver code validation for drivers
        if (this.currentRole === 'driver') {
            const driverCode = document.getElementById('driverCode').value.trim();
            if (!await this.validateDriverCode(driverCode)) {
                isFormValid = false;
            }
        }

        if (!isFormValid) {
            this.showNotification('Please fix the errors in the form', 'error');
            return;
        }

        try {
            this.showLoading();
            
            const formData = new FormData(form);
            const registrationData = {
                fullName: formData.get('fullName').trim(),
                email: formData.get('email').trim().toLowerCase(),
                password: formData.get('password'),
                contactNumber: formData.get('contactNumber').trim(),
                role: formData.get('role') || this.currentRole || 'passenger'
            };

            // Add driver-specific data
            if (this.currentRole === 'driver') {
                registrationData.driverCode = formData.get('driverCode').trim().toUpperCase();
                registrationData.licenseNumber = formData.get('licenseNumber')?.trim() || null;
            }

            const response = await fetch(this.apiBaseUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(registrationData)
            });

            const result = await response.json();
            
            if (result.success) {
                this.showNotification('Registration successful! Redirecting to your dashboard...', 'success');
                
                // Store user session
                localStorage.setItem('jeepni_current_user', JSON.stringify(result.user));
                localStorage.setItem('jeepni_is_logged_in', 'true');
                localStorage.setItem('jeepni_user_role', result.user.role);
                
                // Redirect after delay
                setTimeout(() => {
                    window.location.href = result.redirectUrl;
                }, 2000);
                
            } else {
                this.showNotification(result.error || 'Registration failed', 'error');
            }
            
        } catch (error) {
            console.error('Registration error:', error);
            this.showNotification('Network error. Please try again.', 'error');
        } finally {
            this.hideLoading();
        }
    }

    showLoading() {
        const submitBtn = document.querySelector('#registrationForm button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Creating Account...';
        }
    }

    hideLoading() {
        const submitBtn = document.querySelector('#registrationForm button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-user-plus me-2"></i>Create Account';
        }
    }

    showNotification(message, type = 'info') {
        // Remove existing notifications
        const existingNotifications = document.querySelectorAll('.registration-notification');
        existingNotifications.forEach(notif => notif.remove());

        // Create new notification
        const notification = document.createElement('div');
        notification.className = `alert alert-${type === 'error' ? 'danger' : type} registration-notification position-fixed`;
        notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
        notification.innerHTML = `
            <i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-circle' : 'fa-info-circle'} me-2"></i>
            ${message}
            <button type="button" class="btn-close" onclick="this.parentElement.remove()"></button>
        `;

        document.body.appendChild(notification);

        // Auto remove after 5 seconds
        setTimeout(() => {
            if (notification.parentNode) {
                notification.remove();
            }
        }, 5000);
    }
}

// Initialize registration manager when DOM is loaded
document.addEventListener('DOMContentLoaded', () => {
    window.registrationManager = new RegistrationManager();
});

// Class is now available globally as window.RegistrationManager