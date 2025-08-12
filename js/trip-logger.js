// JeepNi Trip Logging System
window.TripLogger = class TripLogger {
    constructor() {
        this.apiUrl = '/backend/api/trip-logging.php';
        this.currentTrip = null;
        this.isTracking = false;
        this.init();
    }

    init() {
        // Check for active trip on page load
        this.checkActiveTrip();
        this.setupEventListeners();
    }

    setupEventListeners() {
        // Listen for start trip button
        const startTripBtn = document.getElementById('startTripBtn');
        if (startTripBtn) {
            startTripBtn.addEventListener('click', () => this.startTrip());
        }

        // Listen for end trip button
        const endTripBtn = document.getElementById('endTripBtn');
        if (endTripBtn) {
            endTripBtn.addEventListener('click', () => this.endTrip());
        }

        // Listen for capacity updates
        const capacitySlider = document.getElementById('capacitySlider');
        if (capacitySlider) {
            capacitySlider.addEventListener('change', (e) => this.updateCapacity(e.target.value));
        }
    }

    async checkActiveTrip() {
        const currentUser = this.getCurrentUser();
        if (!currentUser || currentUser.role !== 'driver') return;

        try {
            const response = await fetch(`${this.apiUrl}?driverId=${currentUser.userId}`);
            const result = await response.json();
            
            if (result.success && result.trips.length > 0) {
                // Find active trip
                const activeTrip = result.trips.find(trip => trip.status === 'active');
                if (activeTrip) {
                    this.currentTrip = activeTrip;
                    this.updateTripUI(true);
                }
            }
        } catch (error) {
            console.error('Error checking active trip:', error);
        }
    }

    async startTrip() {
        const currentUser = this.getCurrentUser();
        if (!currentUser || currentUser.role !== 'driver') {
            this.showError('Only drivers can start trips');
            return;
        }

        try {
            // Get current location
            const location = await this.getCurrentLocation();
            
            const tripData = {
                action: 'start_trip',
                driverId: currentUser.userId,
                route: currentUser.driverData?.route || 'unknown',
                startLocation: {
                    lat: location.lat,
                    lng: location.lng,
                    address: 'Current Location'
                },
                fare: 12.00
            };

            const response = await fetch(this.apiUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(tripData)
            });

            const result = await response.json();
            
            if (result.success) {
                this.currentTrip = result.trip;
                this.updateTripUI(true);
                this.showSuccess('Trip started successfully!');
                
                // Start location tracking
                this.startLocationTracking();
            } else {
                this.showError(result.error || 'Failed to start trip');
            }
        } catch (error) {
            console.error('Error starting trip:', error);
            this.showError('Failed to start trip. Please try again.');
        }
    }

    async endTrip() {
        if (!this.currentTrip) {
            this.showError('No active trip found');
            return;
        }

        try {
            // Get current location
            const location = await this.getCurrentLocation();
            
            const tripData = {
                action: 'end_trip',
                tripId: this.currentTrip.tripId,
                endLocation: {
                    lat: location.lat,
                    lng: location.lng,
                    address: 'Current Location'
                },
                finalCapacity: this.getCurrentCapacity()
            };

            const response = await fetch(this.apiUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(tripData)
            });

            const result = await response.json();
            
            if (result.success) {
                this.currentTrip = null;
                this.updateTripUI(false);
                this.showSuccess('Trip ended successfully!');
                
                // Stop location tracking
                this.stopLocationTracking();
            } else {
                this.showError(result.error || 'Failed to end trip');
            }
        } catch (error) {
            console.error('Error ending trip:', error);
            this.showError('Failed to end trip. Please try again.');
        }
    }

    async updateCapacity(capacity) {
        if (!this.currentTrip) return;

        try {
            const response = await fetch(this.apiUrl, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    tripId: this.currentTrip.tripId,
                    currentCapacity: parseInt(capacity)
                })
            });

            const result = await response.json();
            
            if (result.success) {
                this.currentTrip.currentCapacity = parseInt(capacity);
                this.updateCapacityDisplay(capacity);
            }
        } catch (error) {
            console.error('Error updating capacity:', error);
        }
    }

    async getCurrentLocation() {
        return new Promise((resolve, reject) => {
            if (!navigator.geolocation) {
                reject(new Error('Geolocation not supported'));
                return;
            }

            navigator.geolocation.getCurrentPosition(
                position => {
                    resolve({
                        lat: position.coords.latitude,
                        lng: position.coords.longitude
                    });
                },
                error => {
                    // Fallback to default Dagupan location
                    resolve({
                        lat: 16.0433,
                        lng: 120.3334
                    });
                }
            );
        });
    }

    startLocationTracking() {
        if (this.isTracking) return;
        
        this.isTracking = true;
        this.locationInterval = setInterval(() => {
            this.updateLocation();
        }, 30000); // Update every 30 seconds
    }

    stopLocationTracking() {
        this.isTracking = false;
        if (this.locationInterval) {
            clearInterval(this.locationInterval);
        }
    }

    async updateLocation() {
        if (!this.currentTrip) return;

        try {
            const location = await this.getCurrentLocation();
            
            await fetch(this.apiUrl, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    tripId: this.currentTrip.tripId,
                    currentLocation: location
                })
            });
        } catch (error) {
            console.error('Error updating location:', error);
        }
    }

    updateTripUI(isActive) {
        const startBtn = document.getElementById('startTripBtn');
        const endBtn = document.getElementById('endTripBtn');
        const tripStatus = document.getElementById('tripStatus');
        const capacityControls = document.getElementById('capacityControls');

        if (startBtn) startBtn.style.display = isActive ? 'none' : 'block';
        if (endBtn) endBtn.style.display = isActive ? 'block' : 'none';
        if (tripStatus) {
            tripStatus.textContent = isActive ? 'Trip Active' : 'No Active Trip';
            tripStatus.className = isActive ? 'badge bg-success' : 'badge bg-secondary';
        }
        if (capacityControls) {
            capacityControls.style.display = isActive ? 'block' : 'none';
        }
    }

    updateCapacityDisplay(capacity) {
        const capacityDisplay = document.getElementById('capacityDisplay');
        const capacitySlider = document.getElementById('capacitySlider');
        
        if (capacityDisplay) {
            capacityDisplay.textContent = `${capacity}/16`;
        }
        if (capacitySlider) {
            capacitySlider.value = capacity;
        }

        // Update status badge
        const isFull = parseInt(capacity) >= 16;
        const statusBadge = document.getElementById('fullStatusBadge');
        if (statusBadge) {
            statusBadge.textContent = isFull ? 'FULL' : 'AVAILABLE';
            statusBadge.className = isFull ? 'badge bg-danger' : 'badge bg-success';
        }
    }

    getCurrentCapacity() {
        const slider = document.getElementById('capacitySlider');
        return slider ? parseInt(slider.value) : 0;
    }

    getCurrentUser() {
        const userStr = localStorage.getItem('jeepni_current_user');
        return userStr ? JSON.parse(userStr) : null;
    }

    showError(message) {
        console.error(message);
        // Add UI notification
        this.showNotification(message, 'error');
    }

    showSuccess(message) {
        console.log(message);
        // Add UI notification
        this.showNotification(message, 'success');
    }

    showNotification(message, type) {
        // Create notification element
        const notification = document.createElement('div');
        notification.className = `alert alert-${type === 'error' ? 'danger' : 'success'} position-fixed`;
        notification.style.cssText = 'top: 20px; right: 20px; z-index: 9999; min-width: 300px;';
        notification.innerHTML = `
            <i class="fas ${type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle'} me-2"></i>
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
};

// Initialize trip logger when DOM is loaded
document.addEventListener('DOMContentLoaded', () => {
    window.tripLogger = new TripLogger();
});