/**
 * JeepNi Passenger Dashboard JavaScript
 * Matches the exact design from the user's mockup
 */

console.log('JeepNi passenger-dashboard.js loaded successfully');

class PassengerDashboard {
    constructor() {
        this.userSession = null;
        this.map = null;
        this.currentTrip = null;
        this.tripCount = 0;
        this.jeepneyMarkers = [];
        this.passengerMarkers = [];
        this.livePassengerMarker = null;
        this.locationWatcher = null;
        this.init();
    }

    init() {
        console.log('Initializing passenger dashboard...');
        this.checkSession();
        this.loadPassengerData();
        this.initializeMap();
        this.setupEventListeners();
        this.loadTodaysTrips();
        this.updateTripDisplay();
    }

    checkSession() {
        this.userSession = JSON.parse(localStorage.getItem('jeepniUserSession') || 'null');
        
        console.log('Passenger dashboard - checking session:', this.userSession);
        
        if (!this.userSession) {
            console.log('No session found, redirecting to login');
            window.location.href = '/login.html';
            return;
        }
        
        if (this.userSession.user.role !== 'passenger') {
            console.log('Not a passenger session. Role:', this.userSession.user.role);
            console.log('Clearing session and redirecting to login');
            localStorage.removeItem('jeepniUserSession');
            window.location.href = '/login.html';
            return;
        }
        
        console.log('Valid passenger session found:', this.userSession.user.fullName);
    }

    loadPassengerData() {
        if (!this.userSession) return;
        
        const userData = this.userSession.user;
        
        // Update passenger user ID (use email prefix or phone)
        const userId = userData.email ? 
            userData.email.split('@')[0].toUpperCase() : 
            userData.phone?.substring(7) || 'PASS001';
        
        document.getElementById('passengerUserId').textContent = userId;
        
        // Set default route preference (could be stored in user preferences)
        document.getElementById('currentRoute').textContent = 'Tondaligan';
        
        console.log('Passenger data loaded:', userData);
    }

    initializeMap() {
        // Initialize Leaflet map centered on Dagupan City
        this.map = L.map('passengerMap').setView([16.0511, 120.3408], 13);

        // Add tile layer
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(this.map);

        // Add jeepney markers (showing active jeepneys)
        this.addJeepneyMarkers();
        
        // Add passenger group markers
        this.addPassengerGroups();
        
        // Fix map disappearing when tab is minimized/restored
        this.setupVisibilityHandlers();
        
        // Force immediate map size refresh
        setTimeout(() => {
            if (this.map) {
                this.map.invalidateSize(true);
            }
        }, 100);
        
        console.log('Passenger map initialized');
    }
    
    setupVisibilityHandlers() {
        // Create a debounced map refresh function
        let resizeTimeout;
        const refreshMap = () => {
            if (this.map) {
                clearTimeout(resizeTimeout);
                resizeTimeout = setTimeout(() => {
                    try {
                        this.map.invalidateSize(true);
                        this.map._onResize();
                        console.log('Map refreshed after resize/visibility change');
                    } catch (e) {
                        console.warn('Map refresh error:', e);
                    }
                }, 50);
            }
        };

        // Handle ALL possible resize and visibility events
        const events = [
            'resize', 'orientationchange', 'focus', 'blur', 
            'pageshow', 'load', 'DOMContentLoaded'
        ];
        
        events.forEach(event => {
            window.addEventListener(event, refreshMap);
        });

        // Handle page visibility changes (tab minimize/restore)
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) {
                refreshMap();
            }
        });
        
        // Handle browser window state changes
        window.addEventListener('beforeunload', () => {
            if (this.map) {
                this.map.remove();
            }
        });

        // Force map refresh on any mouse interaction with map container
        const mapContainer = document.getElementById('passengerMap');
        if (mapContainer) {
            mapContainer.addEventListener('mouseenter', refreshMap);
            mapContainer.addEventListener('click', refreshMap);
        }

        // Continuous map health check - REDUCED frequency to prevent spam
        setInterval(() => {
            if (this.map && document.getElementById('passengerMap')) {
                const mapElement = document.getElementById('passengerMap');
                if (mapElement && mapElement.offsetWidth > 0 && mapElement.offsetHeight > 0) {
                    // Only refresh if map container size changed significantly
                    const currentSize = this.map.getSize();
                    if (!currentSize || currentSize.x === 0 || currentSize.y === 0) {
                        refreshMap();
                    }
                }
            }
        }, 5000); // Increased to 5 seconds to reduce console spam
    }

    addJeepneyMarkers() {
        // Active jeepneys at real Dagupan locations
        const jeepneyLocations = [
            { lat: 16.046392, lng: 120.343012, route: 'gueset', code: 'GUE001', capacity: 15, isFull: false }, // Junction
            { lat: 16.0935083, lng: 120.3675867, route: 'binloc', code: 'BIN001', capacity: 12, isFull: false }, // Bliss Binloc
            { lat: 16.084194, lng: 120.348134, route: 'tondaligan', code: 'TON001', capacity: 20, isFull: true }, // Tondaligan Centro
            { lat: 16.070591, lng: 120.359635, route: 'longos', code: 'LON001', capacity: 8, isFull: false }, // Centro Longos
            { lat: 16.076286, lng: 120.3557308, route: 'boquig', code: 'BOQ001', capacity: 18, isFull: false } // Bonuan Boquig Hall
        ];

        const routeColors = {
            'binloc': '#FFD700',
            'boquig': '#32CD32', 
            'gueset': '#4169E1',
            'longos': '#FFB6C1',
            'tondaligan': '#DDA0DD'
        };

        jeepneyLocations.forEach((jeepney, index) => {
            const jeepneyIcon = L.divIcon({
                html: `
                    <div style="
                        background: ${routeColors[jeepney.route]};
                        border: 3px solid white;
                        border-radius: 8px;
                        width: 40px;
                        height: 30px;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        box-shadow: 0 4px 8px rgba(0,0,0,0.3);
                        position: relative;
                    ">
                        <div style="
                            background: #FFD700;
                            border-radius: 3px;
                            width: 25px;
                            height: 15px;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            font-size: 8px;
                            color: #333;
                            font-weight: bold;
                        ">🚐</div>
                        ${jeepney.isFull ? `
                            <div style="
                                position: absolute;
                                top: -8px;
                                right: -8px;
                                background: linear-gradient(45deg, #FFD700, #FFA500);
                                border: 2px solid white;
                                border-radius: 8px;
                                padding: 2px 4px;
                                font-size: 8px;
                                color: #20C997;
                                font-weight: bold;
                            ">FULL</div>
                        ` : ''}
                    </div>
                `,
                className: 'jeepney-marker',
                iconSize: [40, 30],
                iconAnchor: [20, 15]
            });

            const marker = L.marker([jeepney.lat, jeepney.lng], { icon: jeepneyIcon }).addTo(this.map);
            
            marker.bindPopup(`
                <div style="text-align: center; min-width: 180px;">
                    <strong>${jeepney.code}</strong><br>
                    <span style="color: ${routeColors[jeepney.route]};">Route: ${jeepney.route.charAt(0).toUpperCase() + jeepney.route.slice(1)}</span><br>
                    <span>Passengers: ${jeepney.capacity}/20</span><br>
                    <span style="color: ${jeepney.isFull ? '#dc3545' : '#28a745'};">
                        ${jeepney.isFull ? 'FULL' : 'Available'}
                    </span><br>
                    <div style="margin-top: 8px;">
                        <button onclick="window.JeepNi.passenger.requestPickup('${jeepney.code}')" style="
                            background: #20C997;
                            border: none;
                            color: white;
                            padding: 6px 12px;
                            border-radius: 10px;
                            font-size: 12px;
                            cursor: pointer;
                        ">${jeepney.isFull ? 'Join Queue' : 'Request Pickup'}</button>
                    </div>
                </div>
            `);

            this.jeepneyMarkers.push(marker);
        });
    }

    addPassengerGroups() {
        // Real Dagupan City passenger waiting locations - same as driver dashboard
        const passengerLocations = [
            { lat: 16.0754843, lng: 120.3546182, count: 3, location: "Saint Gabriel The Archangel Parish" },
            { lat: 16.073742, lng: 120.351614, count: 2, location: "Alip, Boquig Waiting Shed" },
            { lat: 16.076286, lng: 120.3557308, count: 4, location: "Bonuan Boquig, Baranggay Hall" },
            { lat: 16.066106, lng: 120.353298, count: 5, location: "Sagor, Longos" },
            { lat: 16.070591, lng: 120.359635, count: 2, location: "Centro, Longos" },
            { lat: 16.0710835, lng: 120.3591833, count: 3, location: "Don Leon Francisco Maramba Elementary School" },
            { lat: 16.0756322, lng: 120.3656381, count: 2, location: "Bonuan Boquig - Biazon Waiting Shed" },
            { lat: 16.078721, lng: 120.360024, count: 4, location: "Bonuan Buquig National Highschool" },
            { lat: 16.075331, lng: 120.342945, count: 6, location: "7 Eleven Bonuan" },
            { lat: 16.073780, lng: 120.340295, count: 3, location: "North Central, Don Marcelo Elementary" },
            { lat: 16.0716342, lng: 120.3342172, count: 2, location: "MCDo Bonuan" },
            { lat: 16.0511218, lng: 120.3408555, count: 8, location: "Nepo Mall / Universidad De Dagupan" },
            { lat: 16.046392, lng: 120.343012, count: 12, location: "Junction / Phinma-University of Pangasinan" },
            { lat: 16.048645, lng: 120.341774, count: 4, location: "Region 1 Medical Center" },
            { lat: 16.043989, lng: 120.335708, count: 7, location: "CSI City Mall" },
            { lat: 16.042155, lng: 120.342460, count: 3, location: "Hererro-Perez Waiting Shed" },
            { lat: 16.042842, lng: 120.344109, count: 5, location: "Victory, Five Star" },
            { lat: 16.0444626, lng: 120.3425649, count: 9, location: "SM Center Dagupan" },
            { lat: 16.043786, lng: 120.344272, count: 6, location: "DBP" },
            { lat: 16.084194, lng: 120.348134, count: 4, location: "Tondaligan Centro" },
            { lat: 16.090689, lng: 120.3622115, count: 3, location: "Region 1 MC Annex" },
            { lat: 16.0935083, lng: 120.3675867, count: 5, location: "Bliss Waiting Shed, Binloc" },
            { lat: 16.0959466, lng: 120.3724469, count: 7, location: "Leisure Coast Resort" },
            { lat: 16.1002609, lng: 120.3778482, count: 4, location: "Binloc Barangay Hall" }
        ];

        passengerLocations.forEach((location, index) => {
            const passengerIcon = L.divIcon({
                html: `
                    <div style="
                        background: linear-gradient(45deg, #8A2BE2, #9370DB);
                        border: 3px solid white;
                        border-radius: 15px 15px 5px 15px;
                        width: 50px;
                        height: 40px;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        box-shadow: 0 3px 8px rgba(0,0,0,0.3);
                        position: relative;
                    ">
                        <div style="
                            display: flex;
                            gap: 2px;
                            align-items: center;
                        ">
                            ${this.generatePassengerFaces(location.count)}
                        </div>
                        <div style="
                            position: absolute;
                            bottom: -15px;
                            left: 50%;
                            transform: translateX(-50%);
                            width: 0;
                            height: 0;
                            border-left: 8px solid transparent;
                            border-right: 8px solid transparent;
                            border-top: 12px solid #8A2BE2;
                        "></div>
                    </div>
                `,
                className: 'passenger-group-marker',
                iconSize: [50, 40],
                iconAnchor: [25, 52]
            });

            const marker = L.marker([location.lat, location.lng], { icon: passengerIcon }).addTo(this.map);
            
            marker.bindPopup(`
                <div style="text-align: center; min-width: 150px;">
                    <strong>${location.location}</strong><br>
                    <span style="color: #8A2BE2; font-size: 16px;">👥 ${location.count} waiting</span><br>
                    <small>Estimated wait time: 5-10 mins</small>
                </div>
            `);

            this.passengerMarkers.push(marker);
        });
    }

    generatePassengerFaces(count) {
        let faces = '';
        for (let i = 0; i < Math.min(count, 4); i++) {
            faces += `<div style="
                width: 8px;
                height: 8px;
                background: #FFE4B5;
                border-radius: 50%;
                border: 1px solid #DEB887;
                margin: 1px;
            "></div>`;
        }
        return faces;
    }

    setupEventListeners() {
        // Start Trip button
        document.getElementById('startTripBtn').addEventListener('click', () => {
            this.startTrip();
        });
        
        // End Trip button
        document.getElementById('endTripBtn').addEventListener('click', () => {
            this.endTrip();
        });
    }

    startTrip() {
        console.log('Starting passenger trip...');
        
        if (this.currentTrip) {
            alert('Trip already in progress!');
            return;
        }
        
        // Request location permission and start tracking
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                (position) => {
                    this.currentTrip = {
                        startTime: new Date(),
                        startLocation: [position.coords.latitude, position.coords.longitude],
                        passengers: 1,
                        trackingActive: true
                    };
                    
                    // Add passenger marker to map
                    this.addLivePassengerMarker(position.coords.latitude, position.coords.longitude);
                    
                    // Start location tracking
                    this.startLocationTracking();
                    
                    // Update UI
                    document.getElementById('startTripBtn').style.background = '#98FB98';
                    document.getElementById('startTripBtn').textContent = 'SHARING LOCATION';
                    
                    this.showNotification('Trip started! Location sharing active.', 'success');
                    this.updateTripDisplay();
                },
                (error) => {
                    console.error('Location access denied:', error);
                    // Fallback to manual location selection
                    this.startTripManual();
                }
            );
        } else {
            this.startTripManual();
        }
    }

    startTripManual() {
        // Fallback when geolocation is not available
        this.currentTrip = {
            startTime: new Date(),
            startLocation: 'Manual Location',
            passengers: 1,
            trackingActive: false
        };
        
        document.getElementById('startTripBtn').style.background = '#98FB98';
        document.getElementById('startTripBtn').textContent = 'TRIP IN PROGRESS';
        
        this.showNotification('Trip started! Click map to set your location.', 'info');
        this.updateTripDisplay();
    }

    startLocationTracking() {
        if (!this.currentTrip) return;
        
        // Track location every 10 seconds
        this.locationWatcher = navigator.geolocation.watchPosition(
            (position) => {
                if (this.currentTrip && this.currentTrip.trackingActive) {
                    this.updateLivePassengerLocation(position.coords.latitude, position.coords.longitude);
                }
            },
            (error) => {
                console.error('Location tracking error:', error);
            },
            {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 5000
            }
        );
    }

    addLivePassengerMarker(lat, lng) {
        const passengerIcon = L.divIcon({
            html: `
                <div style="
                    background: linear-gradient(45deg, #FF6B6B, #FF8E8E);
                    border: 3px solid white;
                    border-radius: 50%;
                    width: 30px;
                    height: 30px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    box-shadow: 0 3px 8px rgba(0,0,0,0.3);
                    position: relative;
                    animation: pulse 2s infinite;
                ">
                    <div style="
                        color: white;
                        font-size: 14px;
                        font-weight: bold;
                    ">ME</div>
                </div>
                <style>
                    @keyframes pulse {
                        0% { transform: scale(1); }
                        50% { transform: scale(1.1); }
                        100% { transform: scale(1); }
                    }
                </style>
            `,
            className: 'live-passenger-marker',
            iconSize: [30, 30],
            iconAnchor: [15, 15]
        });

        this.livePassengerMarker = L.marker([lat, lng], { icon: passengerIcon }).addTo(this.map);
        
        this.livePassengerMarker.bindPopup(`
            <div style="text-align: center; min-width: 120px;">
                <strong>Your Location</strong><br>
                <span style="color: #FF6B6B;">Live Tracking Active</span><br>
                <small>${new Date().toLocaleTimeString()}</small>
            </div>
        `);

        // Center map on passenger location
        this.map.setView([lat, lng], 15);
    }

    updateLivePassengerLocation(lat, lng) {
        if (this.livePassengerMarker) {
            this.livePassengerMarker.setLatLng([lat, lng]);
            
            // Update popup with new time
            this.livePassengerMarker.getPopup().setContent(`
                <div style="text-align: center; min-width: 120px;">
                    <strong>Your Location</strong><br>
                    <span style="color: #FF6B6B;">Live Tracking Active</span><br>
                    <small>Updated: ${new Date().toLocaleTimeString()}</small>
                </div>
            `);
        }
    }

    endTrip() {
        console.log('Ending passenger trip...');
        
        if (!this.currentTrip) {
            alert('No trip in progress!');
            return;
        }
        
        // Log trip data to backend
        this.logTripData();
        
        // Stop location tracking
        if (this.locationWatcher) {
            navigator.geolocation.clearWatch(this.locationWatcher);
            this.locationWatcher = null;
        }
        
        // Remove live passenger marker
        if (this.livePassengerMarker) {
            this.map.removeLayer(this.livePassengerMarker);
            this.livePassengerMarker = null;
        }
        
        this.currentTrip.endTime = new Date();
        this.tripCount++;
        
        // Save trip to local storage
        this.saveTripRecord(this.currentTrip);
        
        // Reset UI
        document.getElementById('startTripBtn').style.background = '#90EE90';
        document.getElementById('startTripBtn').textContent = 'START TRIP';
        
        this.currentTrip = null;
        this.showNotification('Trip completed! Location sharing stopped.', 'success');
        this.updateTripDisplay();
        this.loadTodaysTrips();
    }

    updateTripDisplay() {
        document.getElementById('tripCount').textContent = this.tripCount;
    }

    logTripData() {
        if (!this.currentTrip || !this.userSession) return;
        
        const tripData = {
            userId: this.userSession.user.userId,
            userRole: 'passenger',
            startTime: this.currentTrip.startTime.getTime(),
            endTime: this.currentTrip.endTime ? this.currentTrip.endTime.getTime() : new Date().getTime(),
            route: document.getElementById('currentRoute').textContent,
            startLocation: Array.isArray(this.currentTrip.startLocation) ? 
                `${this.currentTrip.startLocation[0]}, ${this.currentTrip.startLocation[1]}` : 
                this.currentTrip.startLocation,
            endLocation: this.currentTrip.endLocation || 'Not specified',
            coordinates: this.currentTrip.coordinates || [],
            duration: this.currentTrip.duration || 0,
            distance: this.currentTrip.distance || 0,
            passengers: this.currentTrip.passengers || 1,
            status: 'completed'
        };
        
        console.log('Logging trip data:', tripData);
        
        // Send to backend
        fetch('/backend/trip-logger.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(tripData)
        })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                console.log('Trip logged successfully:', data.tripId);
                console.log('Saved to:', data.savedTo);
            } else {
                console.error('Failed to log trip:', data.error);
            }
        })
        .catch(error => {
            console.error('Error logging trip:', error);
        });
    }

    loadTodaysTrips() {
        const tripsList = document.getElementById('tripsList');
        const trips = this.getTodaysTrips();
        
        if (trips.length === 0) {
            tripsList.innerHTML = `
                <div style="text-align: center; color: rgba(255,255,255,0.7); padding: 20px;">
                    No trips recorded today
                </div>
            `;
            return;
        }
        
        const tripsHtml = trips.map(trip => `
            <div style="
                background: rgba(255,255,255,0.1);
                border-radius: 8px;
                padding: 8px;
                margin: 5px 0;
                display: flex;
                justify-content: space-between;
                font-size: 11px;
            ">
                <span>${trip.startTime}</span>
                <span>${trip.endTime || 'In Progress'}</span>
                <span>${trip.startLocation}</span>
            </div>
        `).join('');
        
        tripsList.innerHTML = tripsHtml;
    }

    getTodaysTrips() {
        const today = new Date().toDateString();
        const allTrips = JSON.parse(localStorage.getItem('jeepni_passenger_trips') || '[]');
        return allTrips.filter(trip => new Date(trip.date).toDateString() === today);
    }

    saveTripRecord(trip) {
        const trips = JSON.parse(localStorage.getItem('jeepni_passenger_trips') || '[]');
        
        const tripRecord = {
            date: trip.startTime.toISOString(),
            startTime: trip.startTime.toLocaleTimeString(),
            endTime: trip.endTime.toLocaleTimeString(),
            startLocation: trip.startLocation,
            passengers: trip.passengers,
            passengerName: this.userSession.user.fullName
        };
        
        trips.push(tripRecord);
        localStorage.setItem('jeepni_passenger_trips', JSON.stringify(trips));
    }

    requestPickup(jeepneyCode) {
        this.showNotification(`Pickup requested from ${jeepneyCode}. Driver will be notified.`, 'info');
        console.log('Pickup requested from:', jeepneyCode);
    }

    showNotification(message, type = 'info') {
        const notification = document.createElement('div');
        notification.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            background: ${type === 'success' ? '#28a745' : type === 'error' ? '#dc3545' : '#17a2b8'};
            color: white;
            padding: 15px 20px;
            border-radius: 8px;
            z-index: 9999;
            font-weight: bold;
            box-shadow: 0 4px 8px rgba(0,0,0,0.3);
        `;
        notification.textContent = message;
        
        document.body.appendChild(notification);
        
        setTimeout(() => {
            if (notification.parentNode) {
                notification.parentNode.removeChild(notification);
            }
        }, 3000);
    }
}

// Global JeepNi object for passenger dashboard
window.JeepNi = window.JeepNi || {};
window.JeepNi.passenger = null;

window.JeepNi.initPassenger = function() {
    window.JeepNi.passenger = new PassengerDashboard();
};

// Auto-initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        JeepNi.initPassenger();
    });
} else {
    JeepNi.initPassenger();
}

console.log('JeepNi passenger dashboard system initialized');

// Global logout function for passenger dashboard
window.JeepNi = window.JeepNi || {};
window.JeepNi.logout = function() {
    console.log('Logging out user...');
    
    // Clear session data
    localStorage.removeItem('jeepniUserSession');
    
    // Show logout message
    alert('You have been logged out successfully!');
    
    // Redirect to login page
    window.location.href = '/login.html';
};