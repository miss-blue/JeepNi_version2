/**
 * Landing Page Registration System - matches exact user requirements
 * Layout: Full Name, Email, Contact Number, Password (2x2 grid)
 * Plus: Driver Code field (shows only when driver role selected)
 */

console.log('JeepNi landing registration loaded');

class LandingRegistration {
    constructor() {
        this.form = document.getElementById('registrationForm');
        this.selectedRole = 'passenger'; // Default
        this.init();
    }

    init() {
        if (!this.form) {
            console.error('Registration form not found on landing page');
            return;
        }

        this.setupEventListeners();
        console.log('Landing registration initialized');
    }

    setupEventListeners() {
        // Form submission
        this.form.addEventListener('submit', (e) => this.handleSubmit(e));

        // Role selection updates
        window.selectRole = (role) => {
            this.selectedRole = role;
            this.toggleDriverCodeField(role === 'driver');
        };

        // Driver code validation
        const driverCodeInput = document.getElementById('driverCode');
        if (driverCodeInput) {
            driverCodeInput.addEventListener('input', (e) => {
                this.validateDriverCode(e.target.value.trim().toUpperCase());
            });
        }
    }

    toggleDriverCodeField(show) {
        const driverCodeSection = document.getElementById('driverCodeSection');
        if (driverCodeSection) {
            if (show) {
                driverCodeSection.classList.remove('d-none');
            } else {
                driverCodeSection.classList.add('d-none');
                // Clear driver code when hidden
                const driverCodeInput = document.getElementById('driverCode');
                if (driverCodeInput) {
                    driverCodeInput.value = '';
                }
            }
        }
    }

    validateDriverCode(code) {
        const validationDiv = document.getElementById('driverCodeValidation');
        if (!validationDiv || !code) return;

        const validCodes = [
            'DRIVER001', 'DRIVER002', 'DRIVER003',
            'BIN001', 'BOQ001', 'GUE001', 'LON001', 'TON001'
        ];

        if (validCodes.includes(code)) {
            validationDiv.innerHTML = '<small class="text-success">✅ Valid driver code</small>';
        } else if (code.length >= 3) {
            validationDiv.innerHTML = '<small class="text-warning">⚠️ Code will be verified</small>';
        } else {
            validationDiv.innerHTML = '<small class="text-muted">Enter driver code</small>';
        }
    }

    async handleSubmit(event) {
        event.preventDefault();

        const formData = new FormData(this.form);
        const registrationData = {
            fullName: formData.get('fullName').trim(),
            email: formData.get('email')?.trim() || '',
            contactNumber: formData.get('contactNumber').trim(),
            password: formData.get('password'),
            driverCode: formData.get('driverCode')?.trim().toUpperCase() || ''
        };

        // Basic validation
        if (!this.validateForm(registrationData)) {
            return;
        }

        this.showLoading();

        try {
            console.log('Submitting landing page registration:', { ...registrationData, password: '[HIDDEN]' });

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
            this.hideLoading();
        }
    }

    validateForm(data) {
        if (!data.fullName) {
            this.showAlert('Full name is required', 'error');
            document.getElementById('fullName').focus();
            return false;
        }

        if (!data.contactNumber || !data.contactNumber.match(/^09[0-9]{9}$/)) {
            this.showAlert('Valid contact number is required (09XXXXXXXXX)', 'error');
            document.getElementById('contactNumber').focus();
            return false;
        }

        if (!data.password || data.password.length < 6) {
            this.showAlert('Password must be at least 6 characters', 'error');
            document.getElementById('password').focus();
            return false;
        }

        return true;
    }

    handleSuccess(result) {
        const role = result.user.role;
        const roleText = role === 'driver' ? 'driver' : 'passenger';
        
        this.showAlert(`Registration successful! Welcome, ${roleText}!`, 'success');
        
        // Clear form
        this.form.reset();
        this.toggleDriverCodeField(false);
        
        // Show success message longer
        setTimeout(() => {
            this.showAlert('You can now sign in with your credentials!', 'info');
        }, 2000);
    }

    handleInvalidDriverCode() {
        this.showAlert('Invalid driver code! Please check with admin or select passenger.', 'error');
        
        // Reset driver code field only
        const driverCodeInput = document.getElementById('driverCode');
        if (driverCodeInput) {
            driverCodeInput.value = '';
            driverCodeInput.focus();
        }
        
        // Clear validation
        const validationDiv = document.getElementById('driverCodeValidation');
        if (validationDiv) {
            validationDiv.innerHTML = '';
        }
    }

    showLoading() {
        const submitBtn = this.form.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Creating Account...';
        }
    }

    hideLoading() {
        const submitBtn = this.form.querySelector('button[type="submit"]');
        if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = 'Register!';
        }
    }

    showAlert(message, type = 'info') {
        const alertClass = type === 'error' ? 'danger' : type;
        
        // Remove existing alerts
        const existingAlerts = document.querySelectorAll('.landing-alert');
        existingAlerts.forEach(alert => alert.remove());

        // Create new alert
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${alertClass} landing-alert mt-3`;
        alertDiv.innerHTML = `
            <i class="fas ${type === 'success' ? 'fa-check-circle' : type === 'error' ? 'fa-exclamation-triangle' : 'fa-info-circle'} me-2"></i>
            ${message}
        `;

        // Insert after registration section
        const regSection = document.querySelector('.registration-section');
        if (regSection) {
            regSection.parentNode.insertBefore(alertDiv, regSection.nextSibling);
        }

        // Auto-remove after delay (except for persistent success messages)
        if (type !== 'success') {
            setTimeout(() => {
                alertDiv.remove();
            }, 5000);
        }
    }
}

// Initialize when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    // Only initialize on landing page
    if (document.getElementById('registrationForm') && !document.querySelector('.register-card')) {
        new LandingRegistration();
    }
});