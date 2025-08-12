/**
 * JeepNi Firebase Realtime Database Integration
 * Real-time location tracking, notifications, and live updates
 */

import { initializeApp } from 'firebase/app';
import { getDatabase, ref, set, get, onValue, off, push, serverTimestamp } from 'firebase/database';

class FirebaseRealtime {
    constructor() {
        this.app = null;
        this.database = null;
        this.listeners = new Map();
        this.isInitialized = false;
        
        this.initializeFirebase();
    }

    async initializeFirebase() {
        try {
            // Get Firebase config from server
            const response = await fetch('/config.php?firebase_config=1');
            const config = await response.json();

            if (config.success) {
                this.app = initializeApp(config.firebase);
                this.database = getDatabase(this.app);
                this.isInitialized = true;
                console.log('Firebase Realtime Database initialized');
            } else {
                throw new Error('Failed to load Firebase config');
            }
        } catch (error) {
            console.error('Firebase initialization failed:', error);
        }
    }

    /**
     * Real-time driver location tracking for passengers
     */
    subscribeToDriverLocations(route = null, callback) {
        if (!this.isInitialized) {
            console.error('Firebase not initialized');
            return null;
        }

        const path = route ? `routes/${route}/active_drivers` : 'drivers/locations';
        const driversRef = ref(this.database, path);
        
        const unsubscribe = onValue(driversRef, (snapshot) => {
            const drivers = snapshot.val() || {};
            
            // Filter online drivers only
            const onlineDrivers = Object.entries(drivers)
                .filter(([id, driver]) => driver.is_online && driver.status !== 'offline')
                .map(([id, driver]) => ({
                    id,
                    ...driver,
                    // Calculate time since last update
                    lastUpdateMinutes: Math.floor((Date.now() - driver.last_update.timestamp) / (1000 * 60))
                }))
                .filter(driver => driver.lastUpdateMinutes <= 10); // Only show drivers active in last 10 minutes

            callback(onlineDrivers);
        });

        // Store listener for cleanup
        const listenerId = `drivers_${route || 'all'}`;
        this.listeners.set(listenerId, { ref: driversRef, unsubscribe });
        
        return listenerId;
    }

    /**
     * Update driver location (for drivers)
     */
    async updateDriverLocation(driverId, locationData) {
        if (!this.isInitialized) {
            throw new Error('Firebase not initialized');
        }

        const locationRef = ref(this.database, `drivers/locations/${driverId}/location`);
        const statusRef = ref(this.database, `drivers/locations/${driverId}/status`);
        const passengersRef = ref(this.database, `drivers/locations/${driverId}/passengers`);
        const timestampRef = ref(this.database, `drivers/locations/${driverId}/last_update`);

        try {
            // Update location
            await set(locationRef, {
                lat: locationData.latitude,
                lng: locationData.longitude,
                heading: locationData.heading || 0,
                speed: locationData.speed || 0,
                accuracy: locationData.accuracy || 0
            });

            // Update status and passengers
            await set(statusRef, locationData.status || 'available');
            await set(passengersRef, {
                current: locationData.passenger_count || 0,
                capacity: locationData.capacity || 16,
                percentage: Math.round(((locationData.passenger_count || 0) / (locationData.capacity || 16)) * 100)
            });

            // Update timestamp
            await set(timestampRef, {
                timestamp: Date.now(),
                server_time: serverTimestamp()
            });

            return { success: true };
        } catch (error) {
            console.error('Failed to update Firebase location:', error);
            throw error;
        }
    }

    /**
     * Subscribe to real-time notifications
     */
    subscribeToNotifications(userId, userRole, callback) {
        if (!this.isInitialized) {
            console.error('Firebase not initialized');
            return null;
        }

        // Listen to both user-specific and role-based notifications
        const userNotificationsRef = ref(this.database, `notifications/users/${userId}`);
        const roleNotificationsRef = ref(this.database, `notifications/roles/${userRole}`);

        const userListener = onValue(userNotificationsRef, (snapshot) => {
            const notifications = snapshot.val() || {};
            this.processNotifications(notifications, callback);
        });

        const roleListener = onValue(roleNotificationsRef, (snapshot) => {
            const notifications = snapshot.val() || {};
            this.processNotifications(notifications, callback);
        });

        // Store listeners
        const listenerId = `notifications_${userId}`;
        this.listeners.set(listenerId, {
            userRef: userNotificationsRef,
            roleRef: roleNotificationsRef,
            userListener,
            roleListener
        });

        return listenerId;
    }

    processNotifications(notifications, callback) {
        const notificationList = Object.entries(notifications)
            .map(([id, notification]) => ({
                id,
                ...notification,
                // Check if notification is still valid
                isExpired: notification.expires_at && notification.expires_at < Date.now()
            }))
            .filter(notification => !notification.isExpired)
            .sort((a, b) => b.created_at - a.created_at);

        callback(notificationList);
    }

    /**
     * Send capacity alert (for drivers)
     */
    async sendCapacityAlert(driverId, status, passengerCount, location = '') {
        if (!this.isInitialized) {
            throw new Error('Firebase not initialized');
        }

        const alertData = {
            driver_id: driverId,
            status: status,
            passenger_count: passengerCount,
            location: location,
            timestamp: Date.now(),
            server_time: serverTimestamp()
        };

        const alertRef = ref(this.database, `alerts/capacity/${Date.now()}`);
        
        try {
            await set(alertRef, alertData);
            
            // Also update driver status immediately
            await this.updateDriverStatus(driverId, status, passengerCount);
            
            return { success: true };
        } catch (error) {
            console.error('Failed to send capacity alert:', error);
            throw error;
        }
    }

    /**
     * Update driver status
     */
    async updateDriverStatus(driverId, status, passengerCount) {
        const statusRef = ref(this.database, `drivers/locations/${driverId}/status`);
        const passengersRef = ref(this.database, `drivers/locations/${driverId}/passengers/current`);
        
        await set(statusRef, status);
        await set(passengersRef, passengerCount);
    }

    /**
     * Get nearby drivers (one-time fetch)
     */
    async getNearbyDrivers(userLat, userLng, radiusKm = 5) {
        if (!this.isInitialized) {
            throw new Error('Firebase not initialized');
        }

        const driversRef = ref(this.database, 'drivers/locations');
        const snapshot = await get(driversRef);
        const drivers = snapshot.val() || {};

        const nearbyDrivers = Object.entries(drivers)
            .filter(([id, driver]) => {
                if (!driver.is_online || driver.status === 'offline') return false;
                
                const distance = this.calculateDistance(
                    userLat, userLng,
                    driver.location.lat, driver.location.lng
                );
                
                return distance <= radiusKm;
            })
            .map(([id, driver]) => ({
                id,
                ...driver,
                distance: this.calculateDistance(
                    userLat, userLng,
                    driver.location.lat, driver.location.lng
                )
            }))
            .sort((a, b) => a.distance - b.distance);

        return nearbyDrivers;
    }

    /**
     * Subscribe to trip updates
     */
    subscribeToTripUpdates(tripId, callback) {
        if (!this.isInitialized) {
            console.error('Firebase not initialized');
            return null;
        }

        const tripRef = ref(this.database, `trips/active/${tripId}`);
        
        const unsubscribe = onValue(tripRef, (snapshot) => {
            const trip = snapshot.val();
            callback(trip);
        });

        const listenerId = `trip_${tripId}`;
        this.listeners.set(listenerId, { ref: tripRef, unsubscribe });
        
        return listenerId;
    }

    /**
     * Update trip status
     */
    async updateTripStatus(tripId, status, additionalData = {}) {
        if (!this.isInitialized) {
            throw new Error('Firebase not initialized');
        }

        const tripRef = ref(this.database, `trips/active/${tripId}`);
        
        const updateData = {
            status,
            last_update: {
                timestamp: Date.now(),
                server_time: serverTimestamp()
            },
            ...additionalData
        };

        await set(tripRef, updateData);
    }

    /**
     * Calculate distance between two points (Haversine formula)
     */
    calculateDistance(lat1, lon1, lat2, lon2) {
        const R = 6371; // Earth's radius in kilometers
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = Math.sin(dLat/2) * Math.sin(dLat/2) +
                  Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) *
                  Math.sin(dLon/2) * Math.sin(dLon/2);
        const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
        return R * c;
    }

    /**
     * Unsubscribe from specific listener
     */
    unsubscribe(listenerId) {
        const listener = this.listeners.get(listenerId);
        if (listener) {
            if (listener.unsubscribe) {
                off(listener.ref, 'value', listener.unsubscribe);
            }
            if (listener.userListener) {
                off(listener.userRef, 'value', listener.userListener);
                off(listener.roleRef, 'value', listener.roleListener);
            }
            this.listeners.delete(listenerId);
        }
    }

    /**
     * Cleanup all listeners
     */
    cleanup() {
        this.listeners.forEach((listener, listenerId) => {
            this.unsubscribe(listenerId);
        });
        this.listeners.clear();
    }

    /**
     * Check connection status
     */
    checkConnection() {
        if (!this.isInitialized) return false;
        
        const connectedRef = ref(this.database, '.info/connected');
        return new Promise((resolve) => {
            onValue(connectedRef, (snapshot) => {
                resolve(snapshot.val() === true);
            }, { onlyOnce: true });
        });
    }
}

// Global Firebase Realtime instance
window.firebaseRealtime = new FirebaseRealtime();

// Auto-cleanup on page unload
window.addEventListener('beforeunload', () => {
    if (window.firebaseRealtime) {
        window.firebaseRealtime.cleanup();
    }
});

console.log('Firebase Realtime Database integration loaded');