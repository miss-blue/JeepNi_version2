/**
 * JeepNi Dashboard JavaScript
 * Handles dashboard functionality without ES6 imports
 */

console.log('JeepNi dashboard.js loaded successfully');

// Dashboard Manager Class
class DashboardManager {
    constructor() {
        this.userSession = null;
        this.init();
    }

    init() {
        console.log('Initializing dashboard...');
        this.checkSession();
        this.loadUserData();
        this.setupEventListeners();
    }

    checkSession() {
        // Get session from localStorage
        this.userSession = JSON.parse(localStorage.getItem('jeepniUserSession') || 'null');
        
        if (!this.userSession) {
            console.log('No valid session found, redirecting to login');
            window.location.href = '/login.html';
            return;
        }
        
        console.log('Valid session found:', this.userSession.user.role);
    }

    loadUserData() {
        if (!this.userSession) return;
        
        const user = this.userSession.user;
        
        // Update welcome message
        const welcomeElement = document.getElementById('driverWelcome');
        if (welcomeElement) {
            welcomeElement.textContent = `Welcome, ${user.fullName}`;
        }
        
        // Load role-specific data
        if (user.role === 'driver' && user.driverData) {
            this.loadDriverData(user.driverData);
        } else if (user.role === 'passenger') {
            this.loadPassengerData(user);
        }
    }

    loadDriverData(driverData) {
        console.log('Loading driver data:', driverData);
        
        // Update route display
        const routeElement = document.getElementById('driverRoute');
        if (routeElement && driverData.route) {
            routeElement.textContent = driverData.route.charAt(0).toUpperCase() + driverData.route.slice(1);
            routeElement.className = `badge bg-${this.getRouteColor(driverData.route)}`;
        }
        
        // Update vehicle display
        const vehicleElement = document.getElementById('driverVehicle');
        if (vehicleElement && driverData.vehicle) {
            vehicleElement.textContent = `${driverData.vehicle.model} - ${driverData.vehicle.plateNumber}`;
        }
        
        // Update status
        const statusElement = document.getElementById('driverStatus');
        if (statusElement && driverData.status) {
            statusElement.value = driverData.status;
        }
        
        // Update capacity
        this.updateCapacityDisplay(driverData.capacity);
    }

    loadPassengerData(user) {
        console.log('Loading passenger data:', user);
        
        // Update welcome message
        const welcomeElement = document.getElementById('passengerWelcome') || document.getElementById('driverWelcome');
        if (welcomeElement) {
            welcomeElement.textContent = `Welcome, ${user.fullName}`;
        }
    }

    getRouteColor(route) {
        const colors = {
            'binloc': 'warning',
            'boquig': 'success', 
            'gueset': 'primary',
            'longos': 'danger',
            'tondaligan': 'info'
        };
        return colors[route] || 'secondary';
    }

    updateCapacityDisplay(capacity) {
        if (!capacity) return;
        
        const currentCapacityInput = document.querySelector('input[placeholder="0"]');
        const maxCapacitySpan = document.querySelector('span');
        const fullIndicator = document.querySelector('.badge.bg-warning');
        
        if (currentCapacityInput) {
            currentCapacityInput.value = capacity.current || 0;
        }
        
        if (maxCapacitySpan && capacity.maximum) {
            maxCapacitySpan.textContent = `/ ${capacity.maximum}`;
        }
        
        // Update FULL indicator
        if (fullIndicator && capacity.current >= capacity.maximum) {
            fullIndicator.textContent = 'FULL';
            fullIndicator.className = 'badge bg-danger';
        }
    }

    setupEventListeners() {
        // Status change handler
        const statusSelect = document.getElementById('driverStatus');
        if (statusSelect) {
            statusSelect.addEventListener('change', (e) => {
                this.updateDriverStatus(e.target.value);
            });
        }
        
        // Capacity update handler
        const capacityInput = document.querySelector('input[placeholder="0"]');
        if (capacityInput) {
            capacityInput.addEventListener('change', (e) => {
                this.updateCapacity(parseInt(e.target.value) || 0);
            });
        }
        
        // Quick action buttons
        this.setupQuickActions();
        
        // Initialize mini map
        this.initializeMiniMap();
    }

    setupQuickActions() {
        // Start Trip button
        const startTripBtn = document.querySelector('.btn-success');
        if (startTripBtn) {
            startTripBtn.addEventListener('click', () => {
                this.startTrip();
            });
        }
        
        // End Trip button  
        const endTripBtn = document.querySelector('.btn-danger');
        if (endTripBtn) {
            endTripBtn.addEventListener('click', () => {
                this.endTrip();
            });
        }
        
        // Emergency button
        const emergencyBtn = document.querySelector('.btn-warning');
        if (emergencyBtn) {
            emergencyBtn.addEventListener('click', () => {
                this.handleEmergency();
            });
        }
    }

    updateDriverStatus(newStatus) {
        console.log('Updating driver status to:', newStatus);
        
        // Update session
        if (this.userSession && this.userSession.user.driverData) {
            this.userSession.user.driverData.status = newStatus;
            localStorage.setItem('jeepniUserSession', JSON.stringify(this.userSession));
        }
        
        // Send to backend (simplified for now)
        this.showNotification(`Status updated to: ${newStatus}`, 'info');
    }

    updateCapacity(newCapacity) {
        console.log('Updating capacity to:', newCapacity);
        
        // Update session
        if (this.userSession && this.userSession.user.driverData) {
            this.userSession.user.driverData.capacity.current = newCapacity;
            localStorage.setItem('jeepniUserSession', JSON.stringify(this.userSession));
            
            // Update display
            this.updateCapacityDisplay(this.userSession.user.driverData.capacity);
        }
    }

    startTrip() {
        console.log('Starting trip...');
        this.showNotification('Trip started successfully!', 'success');
        this.updateDriverStatus('en_route');
    }

    endTrip() {
        console.log('Ending trip...');
        this.showNotification('Trip ended successfully!', 'success');
        this.updateDriverStatus('available');
    }

    handleEmergency() {
        console.log('Emergency button pressed!');
        this.showNotification('Emergency alert sent!', 'warning');
    }

    showNotification(message, type = 'info') {
        // Create notification element
        const notification = document.createElement('div');
        notification.className = `alert alert-${type} alert-dismissible fade show position-fixed`;
        notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
        notification.innerHTML = `
            ${message}
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        `;
        
        document.body.appendChild(notification);
        
        // Auto-remove after 3 seconds
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, 3000);
    }

    initializeMiniMap() {
        // Create a simple mini map preview
        const miniMap = document.getElementById('miniMap');
        if (!miniMap) return;
        
        // Create a simulated mini map with current driver location
        const userSession = this.userSession;
        if (userSession && userSession.user.role === 'driver') {
            const route = userSession.user.driverData?.route || 'tondaligan';
            const routeColors = {
                'binloc': '#FFD700',
                'boquig': '#32CD32', 
                'gueset': '#4169E1',
                'longos': '#FFB6C1',
                'tondaligan': '#DDA0DD'
            };
            
            miniMap.innerHTML = `
                <div style="
                    background: linear-gradient(135deg, #e3f2fd 0%, #bbdefb 100%);
                    height: 100%;
                    position: relative;
                    border-radius: 8px;
                    overflow: hidden;
                ">
                    <div style="
                        position: absolute;
                        top: 50%;
                        left: 50%;
                        transform: translate(-50%, -50%);
                        background: ${routeColors[route]};
                        border: 3px solid white;
                        border-radius: 50%;
                        width: 40px;
                        height: 40px;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        box-shadow: 0 4px 8px rgba(0,0,0,0.3);
                        animation: pulse 2s infinite;
                    ">
                        <i class="fas fa-bus" style="color: white; font-size: 16px;"></i>
                    </div>
                    <div style="
                        position: absolute;
                        bottom: 10px;
                        left: 10px;
                        background: rgba(255,255,255,0.9);
                        padding: 5px 8px;
                        border-radius: 15px;
                        font-size: 12px;
                        font-weight: bold;
                        color: ${routeColors[route]};
                    ">
                        ${route.charAt(0).toUpperCase() + route.slice(1)} Route
                    </div>
                    <div style="
                        position: absolute;
                        top: 10px;
                        right: 10px;
                        background: rgba(40,167,69,0.9);
                        padding: 3px 6px;
                        border-radius: 10px;
                        font-size: 10px;
                        color: white;
                    ">
                        LIVE
                    </div>
                    <!-- Animated dots for other jeepneys -->
                    <div style="
                        position: absolute;
                        top: 30%;
                        left: 20%;
                        width: 8px;
                        height: 8px;
                        background: #32CD32;
                        border-radius: 50%;
                        animation: blink 3s infinite;
                    "></div>
                    <div style="
                        position: absolute;
                        top: 70%;
                        left: 75%;
                        width: 8px;
                        height: 8px;
                        background: #4169E1;
                        border-radius: 50%;
                        animation: blink 3s infinite 1s;
                    "></div>
                    <div style="
                        position: absolute;
                        top: 60%;
                        left: 30%;
                        width: 8px;
                        height: 8px;
                        background: #FFD700;
                        border-radius: 50%;
                        animation: blink 3s infinite 2s;
                    "></div>
                </div>
                <style>
                    @keyframes pulse {
                        0% { transform: translate(-50%, -50%) scale(1); }
                        50% { transform: translate(-50%, -50%) scale(1.1); }
                        100% { transform: translate(-50%, -50%) scale(1); }
                    }
                    @keyframes blink {
                        0%, 50% { opacity: 1; }
                        51%, 100% { opacity: 0.3; }
                    }
                </style>
            `;
        }
    }

    openFullMap() {
        console.log('Opening full tracking map...');
        window.location.href = '/tracking-map.html';
    }

    logout() {
        console.log('Logging out...');
        localStorage.removeItem('jeepniUserSession');
        window.location.href = '/login.html';
    }
}

// Global JeepNi object for dashboard
window.JeepNi = {
    dashboard: null,
    
    init() {
        this.dashboard = new DashboardManager();
    },
    
    logout() {
        if (this.dashboard) {
            this.dashboard.logout();
        }
    }
};

// Auto-initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        JeepNi.init();
    });
} else {
    JeepNi.init();
}

console.log('JeepNi dashboard system initialized');