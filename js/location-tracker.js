/**
 * JeepNi Real-time Location Tracking
 * GPS tracking for drivers and passenger location services
 */

class LocationTracker {
    constructor() {
        this.watchId = null;
        this.isTracking = false;
        this.currentPosition = null;
        this.trackingInterval = 10000; // 10 seconds
        this.auth = window.jeepniAuth;
        this.apiBase = '/backend/api/location-tracking.php';
        
        this.checkGeolocationSupport();
    }

    checkGeolocationSupport() {
        if (!navigator.geolocation) {
            console.error('Geolocation is not supported by this browser');
            return false;
        }
        return true;
    }

    async startTracking() {
        if (!this.auth.hasRole('driver')) {
            throw new Error('Only drivers can track location');
        }

        if (this.isTracking) {
            console.log('Location tracking already active');
            return;
        }

        try {
            // Request high accuracy location
            const options = {
                enableHighAccuracy: true,
                timeout: 15000,
                maximumAge: 5000
            };

            this.watchId = navigator.geolocation.watchPosition(
                (position) => this.handleLocationUpdate(position),
                (error) => this.handleLocationError(error),
                options
            );

            this.isTracking = true;
            console.log('Location tracking started');

            // Also update location immediately
            navigator.geolocation.getCurrentPosition(
                (position) => this.handleLocationUpdate(position),
                (error) => console.warn('Initial location failed:', error),
                options
            );

        } catch (error) {
            console.error('Failed to start location tracking:', error);
            throw error;
        }
    }

    stopTracking() {
        if (this.watchId !== null) {
            navigator.geolocation.clearWatch(this.watchId);
            this.watchId = null;
        }
        this.isTracking = false;
        console.log('Location tracking stopped');
    }

    async handleLocationUpdate(position) {
        try {
            const location = {
                latitude: position.coords.latitude,
                longitude: position.coords.longitude,
                heading: position.coords.heading || 0,
                speed: position.coords.speed ? (position.coords.speed * 3.6) : 0, // Convert m/s to km/h
                accuracy: position.coords.accuracy,
                timestamp: new Date().toISOString()
            };

            this.currentPosition = location;

            // Send to server
            await this.updateLocationOnServer(location);

            // Trigger location update event
            window.dispatchEvent(new CustomEvent('locationUpdated', {
                detail: location
            }));

        } catch (error) {
            console.error('Location update failed:', error);
        }
    }

    handleLocationError(error) {
        let errorMessage = 'Location error: ';
        
        switch (error.code) {
            case error.PERMISSION_DENIED:
                errorMessage += 'Location access denied by user';
                break;
            case error.POSITION_UNAVAILABLE:
                errorMessage += 'Location information unavailable';
                break;
            case error.TIMEOUT:
                errorMessage += 'Location request timed out';
                break;
            default:
                errorMessage += 'Unknown location error';
                break;
        }

        console.error(errorMessage);
        
        // Trigger error event
        window.dispatchEvent(new CustomEvent('locationError', {
            detail: { error: errorMessage, code: error.code }
        }));
    }

    async updateLocationOnServer(location) {
        if (!this.auth.isAuthenticated()) {
            throw new Error('Authentication required');
        }

        try {
            const response = await this.auth.authenticatedFetch(
                `${this.apiBase}?action=update_location`,
                {
                    method: 'POST',
                    body: JSON.stringify(location)
                }
            );

            const result = await response.json();
            if (!result.success) {
                throw new Error(result.error);
            }

            return result;
        } catch (error) {
            console.error('Server location update failed:', error);
            throw error;
        }
    }

    async updatePassengerCount(count) {
        if (!this.auth.hasRole('driver')) {
            throw new Error('Only drivers can update passenger count');
        }

        try {
            const updateData = {
                passenger_count: count
            };

            // Include current location if available
            if (this.currentPosition) {
                updateData.latitude = this.currentPosition.latitude;
                updateData.longitude = this.currentPosition.longitude;
            }

            const response = await this.auth.authenticatedFetch(
                '/backend/api/trip-management.php?action=update_capacity',
                {
                    method: 'POST',
                    body: JSON.stringify(updateData)
                }
            );

            const result = await response.json();
            if (!result.success) {
                throw new Error(result.error);
            }

            // Trigger capacity update event
            window.dispatchEvent(new CustomEvent('capacityUpdated', {
                detail: result
            }));

            return result;
        } catch (error) {
            console.error('Passenger count update failed:', error);
            throw error;
        }
    }

    async getNearbyDrivers(userLat, userLng, radius = 5, route = '') {
        try {
            const params = new URLSearchParams({
                action: 'get_nearby_drivers',
                lat: userLat,
                lng: userLng,
                radius: radius
            });

            if (route) {
                params.append('route', route);
            }

            const response = await this.auth.authenticatedFetch(
                `${this.apiBase}?${params}`
            );

            const result = await response.json();
            if (!result.success) {
                throw new Error(result.error);
            }

            return result.drivers;
        } catch (error) {
            console.error('Failed to get nearby drivers:', error);
            throw error;
        }
    }

    async getRouteDrivers(route) {
        try {
            const response = await this.auth.authenticatedFetch(
                `${this.apiBase}?action=get_route_drivers&route=${route}`
            );

            const result = await response.json();
            if (!result.success) {
                throw new Error(result.error);
            }

            return result.drivers;
        } catch (error) {
            console.error('Failed to get route drivers:', error);
            throw error;
        }
    }

    async getLocationHistory(driverId, hours = 24) {
        try {
            const params = new URLSearchParams({
                action: 'get_location_history',
                hours: hours
            });

            if (driverId && this.auth.hasRole('admin')) {
                params.append('driver_id', driverId);
            }

            const response = await this.auth.authenticatedFetch(
                `${this.apiBase}?${params}`
            );

            const result = await response.json();
            if (!result.success) {
                throw new Error(result.error);
            }

            return result.locations;
        } catch (error) {
            console.error('Failed to get location history:', error);
            throw error;
        }
    }

    // Calculate distance between two points (Haversine formula)
    static calculateDistance(lat1, lon1, lat2, lon2) {
        const R = 6371; // Earth's radius in kilometers
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat/2) * Math.sin(dLat/2) +
                  Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                  Math.sin(dLon/2) * Math.sin(dLon/2);
        const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
        return R * c; // Distance in kilometers
    }

    // Format coordinates for display
    static formatCoordinates(lat, lng) {
        return `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
    }

    // Check if user is within a certain distance of a point
    isNearLocation(targetLat, targetLng, radiusKm = 0.5) {
        if (!this.currentPosition) {
            return false;
        }

        const distance = LocationTracker.calculateDistance(
            this.currentPosition.latitude,
            this.currentPosition.longitude,
            targetLat,
            targetLng
        );

        return distance <= radiusKm;
    }

    getCurrentPosition() {
        return this.currentPosition;
    }

    isTrackingActive() {
        return this.isTracking;
    }

    // Request one-time location for passengers
    async getCurrentLocation() {
        return new Promise((resolve, reject) => {
            if (!navigator.geolocation) {
                reject(new Error('Geolocation not supported'));
                return;
            }

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    const location = {
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude,
                        accuracy: position.coords.accuracy,
                        timestamp: new Date().toISOString()
                    };
                    resolve(location);
                },
                (error) => {
                    reject(new Error(`Location error: ${error.message}`));
                },
                {
                    enableHighAccuracy: true,
                    timeout: 10000,
                    maximumAge: 60000
                }
            );
        });
    }
}

// Global location tracker instance
window.locationTracker = new LocationTracker();

console.log('JeepNi Location Tracker loaded');