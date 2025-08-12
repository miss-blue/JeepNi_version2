/**
 * Simple JeepNi Registration System
 * Implements exact user requirements:
 * 1. Full Name, Phone Number, Password (required)
 * 2. Email (optional)
 * 3. Driver Code (given by admin) - determines role
 * 4. No driver code = passenger
 * 5. Valid driver code = driver
 * 6. Invalid driver code = reset form
 */

console.log('JeepNi simple registration system loaded');

class SimpleRegistration {
    constructor() {
        this.form = document.getElementById('registrationForm');
        this.isSubmitting = false;
        this.init();
    }

    init() {
        if (!this.form) {
            console.error('Registration form not found');
            return;
        }

        this.setupEventListeners();
        console.log('Simple registration system initialized');
    }

    setupEventListeners() {
        // Form submission
        this.form.addEventListener('submit', (e) => this.handleSubmit(e));

        // Driver code input validation
        const driverCodeInput = document.getElementById('driverCode');
        const validationDiv = document.getElementById('driverCodeValidation');

        if (driverCodeInput && validationDiv) {
            driverCodeInput.addEventListener('input', (e) => {
                const code = e.target.value.trim().toUpperCase();
                this.validateDriverCodeInput(code, validationDiv);
            });
        }
    }

    validateDriverCodeInput(code, validationDiv) {
        if (code === '') {
            validationDiv.innerHTML = '<small class="text-muted">📝 Will register as passenger</small>';
            return;
        }

        // Valid driver codes from admin
        const validCodes = [
            'DRIVER001', 'DRIVER002', 'DRIVER003',
            'BIN001', 'BOQ001', 'GUE001', 'LON001', 'TON001'
        ];

        if (validCodes.includes(code)) {
            validationDiv.innerHTML = '<small class="text-success">✅ Valid driver code - will register as driver</small>';
        } else if (code.length >= 3) {
            validationDiv.innerHTML = '<small class="text-warning">⚠️ Code will be verified during registration</small>';
        } else {
            validationDiv.innerHTML = '<small class="text-muted">Enter complete driver code</small>';
        }
    }

    async handleSubmit(event) {
        event.preventDefault();

        if (this.isSubmitting) return;

        // Basic validation
        if (!this.validateForm()) {
            return;
        }

        this.isSubmitting = true;
        this.showLoading();

        try {
            const formData = new FormData(this.form);
            const registrationData = {
                fullName: formData.get('fullName').trim(),
                contactNumber: formData.get('contactNumber').trim(),
                password: formData.get('password'),
                email: formData.get('email')?.trim() || '',
                driverCode: formData.get('driverCode')?.trim().toUpperCase() || ''
            };

            console.log('Submitting registration:', { ...registrationData, password: '[HIDDEN]' });

            const response = await fetch('/backend/simple-register.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify(registrationData)
            });

            const result = await response.json();
            console.log('Registration response:', result);

            if (result.success) {
                this.handleSuccess(result);
            } else if (result.error && result.error.includes('Invalid driver code')) {
                this.handleInvalidDriverCode();
            } else {
                this.showAlert(result.error || 'Registration failed', 'error');
            }

        } catch (error) {
            console.error('Registration error:', error);
            this.showAlert('Network error. Please try again.', 'error');
        } finally {
            this.isSubmitting = false;
            this.hideLoading();
        }
    }

    validateForm() {
        const fullName = document.getElementById('fullName').value.trim();
        const contactNumber = document.getElementById('contactNumber').value.trim();
        const password = document.getElementById('password').value;

        if (!fullName) {
            this.showAlert('Full name is required', 'error');
            document.getElementById('fullName').focus();
            return false;
        }

        if (!contactNumber || !contactNumber.match(/^09[0-9]{9}$/)) {
            this.showAlert('Valid phone number is required (09XXXXXXXXX)', 'error');
            document.getElementById('contactNumber').focus();
            return false;
        }

        if (!password || password.length < 6) {
            this.showAlert('Password must be at least 6 characters', 'error');
            document.getElementById('password').focus();
            return false;
        }

        return true;
    }

    handleSuccess(result) {
        const role = result.user.role;
        const roleText = role === 'driver' ? 'driver' : 'passenger';
        
        this.showAlert(`Registration successful! Welcome, ${roleText}! Redirecting to login...`, 'success');
        
        // Redirect to login after delay
        setTimeout(() => {
            window.location.href = '/login.html';
        }, 2000);
    }

    handleInvalidDriverCode() {
        this.showAlert('Invalid driver code! Form has been reset. Please check your driver code or leave blank to register as passenger.', 'error');
        
        // Reset entire form
        this.form.reset();
        
        // Clear validation
        const validationDiv = document.getElementById('driverCodeValidation');
        if (validationDiv) {
            validationDiv.innerHTML = '';
        }
        
        // Focus first field
        document.getElementById('fullName').focus();
    }

    showLoading() {
        const submitBtn = this.form.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Creating Account...';
        }
    }

    hideLoading() {
        const submitBtn = this.form.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = '<i class="fas fa-user-plus me-2"></i>Register Account';
        }
    }

    showAlert(message, type = 'info') {
        const alertClass = type === 'error' ? 'danger' : type;
        
        // Remove existing alerts
        const existingAlerts = document.querySelectorAll('.registration-alert');
        existingAlerts.forEach(alert => alert.remove());

        // Create new alert
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${alertClass} registration-alert`;
        alertDiv.innerHTML = `
            <i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-triangle' : 'fa-info-circle'} me-2"></i>
            ${message}
        `;

        // Insert before form
        this.form.parentNode.insertBefore(alertDiv, this.form);

        // Auto-remove after delay
        setTimeout(() => {
            alertDiv.remove();
        }, 5000);
    }
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    new SimpleRegistration();
});