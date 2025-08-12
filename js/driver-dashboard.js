/**
 * JeepNi Driver Dashboard JavaScript
 * Matches the exact design from the user's mockup
 */

console.log('JeepNi driver-dashboard.js loaded successfully');

class DriverDashboard {
    constructor() {
        this.userSession = null;
        this.map = null;
        this.currentTrip = null;
        this.tripCount = 0;
        this.passengerMarkers = [];
        this.jeepneyMarker = null;
        this.livePassengerMarkers = [];
        this.livePassengerInterval = null;
        this.liveDriverMarker = null;
        this.driverLocationWatcher = null;
        this.init();
    }

    init() {
        console.log('Initializing driver dashboard...');
        this.checkSession();
        this.loadDriverData();
        this.initializeMap();
        this.setupEventListeners();
        this.loadTodaysTrips();
        this.updateTripDisplay();
        this.startLivePassengerTracking();
    }

    checkSession() {
        this.userSession = JSON.parse(localStorage.getItem('jeepniUserSession') || 'null');
        
        if (!this.userSession || this.userSession.user.role !== 'driver') {
            console.log('No valid driver session found, redirecting to login');
            window.location.href = '/login.html';
            return;
        }
        
        console.log('Valid driver session found:', this.userSession.user.driverData.driverCode);
    }

    loadDriverData() {
        if (!this.userSession) return;
        
        const driverData = this.userSession.user.driverData;
        
        // Update route display
        document.getElementById('currentRoute').textContent = 
            driverData.route.charAt(0).toUpperCase() + driverData.route.slice(1);
        
        // Update plate number (using route-based plate)
        document.getElementById('plateNumber').textContent = driverData.vehicle.plateNumber;
        
        // Update driver code 
        document.getElementById('driverCode').textContent = driverData.driverCode;
        
        console.log('Driver data loaded:', driverData);
    }

    initializeMap() {
        // Initialize Leaflet map centered on Dagupan City
        this.map = L.map('driverMap').setView([16.0511, 120.3408], 13);

        // Add custom tile layer to match the street design
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(this.map);

        // Add custom passenger group markers at realistic Dagupan locations
        this.addPassengerGroups();
        
        // Add driver's jeepney marker
        this.addDriverMarker();
        
        // Add street-style overlays to match the design
        this.customizeMapStyle();
        
        // Fix map disappearing when tab is minimized/restored
        this.setupVisibilityHandlers();
        
        // Force immediate map size refresh
        setTimeout(() => {
            if (this.map) {
                this.map.invalidateSize(true);
            }
        }, 100);
        
        console.log('Interactive map initialized');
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
                        console.log('Driver map refreshed after resize/visibility change');
                    } catch (e) {
                        console.warn('Driver map refresh error:', e);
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
        const mapContainer = document.getElementById('driverMap');
        if (mapContainer) {
            mapContainer.addEventListener('mouseenter', refreshMap);
            mapContainer.addEventListener('click', refreshMap);
        }

        // Continuous map health check - REDUCED frequency to prevent spam
        setInterval(() => {
            if (this.map && document.getElementById('driverMap')) {
                const mapElement = document.getElementById('driverMap');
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

    addPassengerGroups() {
        // Real Dagupan City passenger waiting locations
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
            // Create cartoon-style passenger group icon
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
                    <small>Tap to pick up passengers</small>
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

    addDriverMarker() {
        if (!this.userSession) return;
        
        const route = this.userSession.user.driverData.route;
        const routeColors = {
            'binloc': '#FFD700',
            'boquig': '#32CD32', 
            'gueset': '#4169E1',
            'longos': '#FFB6C1',
            'tondaligan': '#DDA0DD'
        };

        // Driver's current location (simulate based on route)
        const driverLocation = this.getDriverLocation(route);
        
        const jeepneyIcon = L.divIcon({
            html: `
                <div style="
                    background: ${routeColors[route]};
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
                    <div style="
                        position: absolute;
                        top: -8px;
                        right: -8px;
                        background: #28a745;
                        border: 2px solid white;
                        border-radius: 50%;
                        width: 12px;
                        height: 12px;
                        animation: pulse 2s infinite;
                    "></div>
                </div>
                <style>
                    @keyframes pulse {
                        0% { transform: scale(1); }
                        50% { transform: scale(1.2); }
                        100% { transform: scale(1); }
                    }
                </style>
            `,
            className: 'driver-jeepney-marker',
            iconSize: [40, 30],
            iconAnchor: [20, 15]
        });

        this.jeepneyMarker = L.marker([driverLocation.lat, driverLocation.lng], { icon: jeepneyIcon }).addTo(this.map);
        
        this.jeepneyMarker.bindPopup(`
            <div style="text-align: center; min-width: 180px;">
                <strong>Your Jeepney</strong><br>
                <span style="color: ${routeColors[route]};">Route: ${route.charAt(0).toUpperCase() + route.slice(1)}</span><br>
                <span>Code: ${this.userSession.user.driverData.driverCode}</span><br>
                <div style="margin-top: 8px;">
                    <button onclick="window.JeepNi.dashboard.toggleFull()" style="
                        background: linear-gradient(45deg, #FFD700, #FFA500);
                        border: 2px solid white;
                        color: #20C997;
                        padding: 8px 15px;
                        border-radius: 15px;
                        font-weight: bold;
                        cursor: pointer;
                        box-shadow: 0 2px 6px rgba(255,215,0,0.3);
                    ">! Toggle FULL</button>
                </div>
            </div>
        `);
    }

    getDriverLocation(route) {
        // Return specific location based on route using real coordinates
        const routeLocations = {
            'tondaligan': { lat: 16.084194, lng: 120.348134 }, // Tondaligan Centro
            'binloc': { lat: 16.0935083, lng: 120.3675867 }, // Bliss Waiting Shed, Binloc
            'boquig': { lat: 16.076286, lng: 120.3557308 }, // Bonuan Boquig, Baranggay Hall
            'gueset': { lat: 16.046392, lng: 120.343012 }, // Junction area
            'longos': { lat: 16.070591, lng: 120.359635 } // Centro, Longos
        };
        return routeLocations[route] || routeLocations['tondaligan'];
    }

    customizeMapStyle() {
        // Add custom CSS to make map look more like the design
        const mapContainer = document.getElementById('driverMap');
        if (mapContainer) {
            const style = document.createElement('style');
            style.textContent = `
                .leaflet-container {
                    background: #f8f9fa !important;
                }
                .leaflet-tile {
                    filter: sepia(10%) saturate(120%) hue-rotate(10deg);
                }
                .passenger-group-marker {
                    z-index: 1000;
                }
                .driver-jeepney-marker {
                    z-index: 1001;
                }
            `;
            document.head.appendChild(style);
        }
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
        
        // Simulate passenger pickup on map click
        if (this.map) {
            this.map.on('click', (e) => {
                this.handleMapClick(e);
            });
        }
    }

    startTrip() {
        console.log('Starting new trip...');
        
        if (this.currentTrip) {
            this.endTrip();
            return;
        }
        
        // Request location permission and start tracking
        if (navigator.geolocation) {
            navigator.geolocation.getCurrentPosition(
                (position) => {
                    this.currentTrip = {
                        startTime: new Date(),
                        route: this.userSession.user.driverData.route,
                        passengers: 0,
                        coordinates: [],
                        trackingActive: true,
                        currentLocation: [position.coords.latitude, position.coords.longitude]
                    };
                    
                    // Add driver marker to map
                    this.addLiveDriverMarker(position.coords.latitude, position.coords.longitude);
                    
                    // Start location tracking
                    this.startLocationTracking();
                    
                    // Update UI
                    document.getElementById('startTripBtn').style.background = '#FF6B6B';
                    document.getElementById('startTripBtn').textContent = 'SHARING LOCATION';
                    
                    this.showNotification('Location sharing started!', 'success');
                    this.updateTripDisplay();
                },
                (error) => {
                    console.error('Location access denied:', error);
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
            route: this.userSession.user.driverData.route,
            passengers: 0,
            coordinates: [],
            trackingActive: false
        };
        
        document.getElementById('startTripBtn').style.background = '#98FB98';
        document.getElementById('startTripBtn').textContent = 'END TRIP';
        
        this.showNotification('Trip started! Location sharing unavailable.', 'info');
        this.updateTripDisplay();
    }

    startLocationTracking() {
        if (!this.currentTrip) return;
        
        // Track location every 10 seconds
        this.driverLocationWatcher = navigator.geolocation.watchPosition(
            (position) => {
                if (this.currentTrip && this.currentTrip.trackingActive) {
                    this.updateLiveDriverLocation(position.coords.latitude, position.coords.longitude);
                }
            },
            (error) => {
                console.error('Driver location tracking error:', error);
            },
            {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 5000
            }
        );
    }

    addLiveDriverMarker(lat, lng) {
        const route = this.userSession.user.driverData.route;
        const routeColors = {
            'binloc': '#FFD700',
            'boquig': '#32CD32', 
            'gueset': '#4169E1',
            'longos': '#FFB6C1',
            'tondaligan': '#DDA0DD'
        };

        const driverIcon = L.divIcon({
            html: `
                <div style="
                    background: ${routeColors[route] || '#20C997'};
                    border: 3px solid white;
                    border-radius: 10px;
                    width: 60px;
                    height: 40px;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    box-shadow: 0 4px 8px rgba(0,0,0,0.4);
                    position: relative;
                    animation: pulse 2s infinite;
                    font-size: 20px;
                ">
                    🚐
                </div>
                <style>
                    @keyframes pulse {
                        0% { transform: scale(1); }
                        50% { transform: scale(1.1); }
                        100% { transform: scale(1); }
                    }
                </style>
            `,
            className: 'live-driver-marker',
            iconSize: [60, 40],
            iconAnchor: [30, 20]
        });

        this.liveDriverMarker = L.marker([lat, lng], { icon: driverIcon }).addTo(this.map);
        
        this.liveDriverMarker.bindPopup(`
            <div style="text-align: center; min-width: 160px;">
                <strong>🚐 Your Jeepney</strong><br>
                <span style="color: ${routeColors[route] || '#20C997'}; font-weight: bold;">
                    ${route.charAt(0).toUpperCase() + route.slice(1)} Route
                </span><br>
                <span style="color: #28a745; font-size: 12px;">📍 Live Tracking Active</span><br>
                <small style="color: #666;">${new Date().toLocaleTimeString()}</small>
            </div>
        `);

        // Center map on driver location
        this.map.setView([lat, lng], 15);
    }

    updateLiveDriverLocation(lat, lng) {
        if (this.liveDriverMarker && this.currentTrip) {
            this.liveDriverMarker.setLatLng([lat, lng]);
            this.currentTrip.currentLocation = [lat, lng];
            
            // Update popup with new time
            const route = this.userSession.user.driverData.route;
            const routeColors = {
                'binloc': '#FFD700',
                'boquig': '#32CD32', 
                'gueset': '#4169E1',
                'longos': '#FFB6C1',
                'tondaligan': '#DDA0DD'
            };
            
            this.liveDriverMarker.getPopup().setContent(`
                <div style="text-align: center; min-width: 160px;">
                    <strong>🚐 Your Jeepney</strong><br>
                    <span style="color: ${routeColors[route] || '#20C997'}; font-weight: bold;">
                        ${route.charAt(0).toUpperCase() + route.slice(1)} Route
                    </span><br>
                    <span style="color: #28a745; font-size: 12px;">📍 Live Tracking Active</span><br>
                    <small style="color: #666;">Updated: ${new Date().toLocaleTimeString()}</small>
                </div>
            `);
        }
    }

    endTrip() {
        console.log('Ending current trip...');
        
        if (!this.currentTrip) {
            alert('No trip in progress!');
            return;
        }
        
        // Stop location tracking
        if (this.driverLocationWatcher) {
            navigator.geolocation.clearWatch(this.driverLocationWatcher);
            this.driverLocationWatcher = null;
        }
        
        // Remove live driver marker
        if (this.liveDriverMarker) {
            this.map.removeLayer(this.liveDriverMarker);
            this.liveDriverMarker = null;
        }
        
        this.currentTrip.endTime = new Date();
        this.tripCount++;
        
        // Save trip to local storage
        this.saveTripRecord(this.currentTrip);
        
        // Reset UI
        document.getElementById('startTripBtn').style.background = '#90EE90';
        document.getElementById('startTripBtn').textContent = 'START TRIP';
        
        this.currentTrip = null;
        this.showNotification('Trip ended! Location sharing stopped.', 'success');
        this.updateTripDisplay();
        this.loadTodaysTrips();
    }

    updateTripDisplay() {
        document.getElementById('tripCount').textContent = this.tripCount;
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
                <span>${trip.coordinates}</span>
            </div>
        `).join('');
        
        tripsList.innerHTML = tripsHtml;
    }

    getTodaysTrips() {
        // Get trips from localStorage for today
        const today = new Date().toDateString();
        const allTrips = JSON.parse(localStorage.getItem('jeepni_trips') || '[]');
        return allTrips.filter(trip => new Date(trip.date).toDateString() === today);
    }

    saveTripRecord(trip) {
        const trips = JSON.parse(localStorage.getItem('jeepni_trips') || '[]');
        
        const tripRecord = {
            date: trip.startTime.toISOString(),
            startTime: trip.startTime.toLocaleTimeString(),
            endTime: trip.endTime.toLocaleTimeString(),
            route: trip.route,
            passengers: trip.passengers,
            coordinates: `${trip.coordinates.length} stops`,
            driverCode: this.userSession.user.driverData.driverCode
        };
        
        trips.push(tripRecord);
        localStorage.setItem('jeepni_trips', JSON.stringify(trips));
    }

    toggleFull() {
        const fullIndicator = document.getElementById('fullIndicator');
        const isVisible = fullIndicator.style.display !== 'none';
        
        fullIndicator.style.display = isVisible ? 'none' : 'block';
        
        this.showNotification(
            isVisible ? 'FULL indicator hidden' : 'FULL indicator shown', 
            'info'
        );
    }

    handleMapClick(e) {
        if (!this.currentTrip) return;
        
        // Add coordinate to current trip
        this.currentTrip.coordinates.push({
            lat: e.latlng.lat,
            lng: e.latlng.lng,
            time: new Date()
        });
        
        console.log('Location recorded:', e.latlng);
    }

    showNotification(message, type = 'info') {
        // Create and show notification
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

// Global JeepNi object for dashboard
window.JeepNi = {
    dashboard: null,
    
    init() {
        this.dashboard = new DriverDashboard();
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

console.log('JeepNi driver dashboard system initialized');

// Global JeepNi object for driver dashboard
window.JeepNi = window.JeepNi || {};
window.JeepNi.dashboard = null;

window.JeepNi.initDriver = function() {
    window.JeepNi.dashboard = new DriverDashboard();
};

// Auto-initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        JeepNi.initDriver();
    });
} else {
    JeepNi.initDriver();
}

// Add missing methods to DriverDashboard class
DriverDashboard.prototype.startLivePassengerTracking = function() {
    // Check for live passengers every 5 seconds
    this.livePassengerInterval = setInterval(() => {
        this.updateLivePassengers();
    }, 5000);
};

DriverDashboard.prototype.updateLivePassengers = function() {
    // In a real implementation, this would fetch from Firebase
    // For now, simulate checking localStorage for active passenger trips
    const activePassengers = this.getActivePassengers();
    
    // Remove old live passenger markers
    if (this.livePassengerMarkers) {
        this.livePassengerMarkers.forEach(marker => {
            this.map.removeLayer(marker);
        });
    }
    this.livePassengerMarkers = [];
    
    // Add current live passengers
    activePassengers.forEach(passenger => {
        this.addLivePassengerToDriverMap(passenger);
    });
};

DriverDashboard.prototype.getActivePassengers = function() {
    // Simulate getting active passengers from storage
    // In real implementation, this would query Firebase for active trips
    const currentTime = new Date().getTime();
    const activePassengers = [];
    
    // Check if there are recent passenger activities (within last 30 minutes)
    const recentActivities = JSON.parse(localStorage.getItem('jeepni_passenger_trips') || '[]');
    
    // Simulate some active passengers based on recent activities
    if (recentActivities.length > 0) {
        // Add simulated live passenger at random locations near the route
        const routeArea = this.getDriverLocation(this.userSession.user.driverData.route);
        
        // Add 1-3 random passengers near the driver's route
        const passengerCount = Math.floor(Math.random() * 3) + 1;
        
        for (let i = 0; i < passengerCount; i++) {
            const offsetLat = (Math.random() - 0.5) * 0.01; // ~500m radius
            const offsetLng = (Math.random() - 0.5) * 0.01;
            
            activePassengers.push({
                id: `live_passenger_${i}`,
                lat: routeArea.lat + offsetLat,
                lng: routeArea.lng + offsetLng,
                name: `Passenger ${i + 1}`,
                lastUpdate: new Date()
            });
        }
    }
    
    return activePassengers;
};

DriverDashboard.prototype.addLivePassengerToDriverMap = function(passenger) {
    const livePassengerIcon = L.divIcon({
        html: `
            <div style="
                background: linear-gradient(45deg, #FF6B6B, #FF8E8E);
                border: 3px solid white;
                border-radius: 50%;
                width: 25px;
                height: 25px;
                display: flex;
                align-items: center;
                justify-content: center;
                box-shadow: 0 3px 8px rgba(0,0,0,0.3);
                position: relative;
                animation: pulse 2s infinite;
            ">
                <div style="
                    color: white;
                    font-size: 10px;
                    font-weight: bold;
                ">🚶</div>
            </div>
        `,
        className: 'live-passenger-on-driver-map',
        iconSize: [25, 25],
        iconAnchor: [12, 12]
    });

    const marker = L.marker([passenger.lat, passenger.lng], { icon: livePassengerIcon }).addTo(this.map);
    
    marker.bindPopup(`
        <div style="text-align: center; min-width: 120px;">
            <strong>Live Passenger</strong><br>
            <span style="color: #FF6B6B;">${passenger.name}</span><br>
            <small>Last seen: ${passenger.lastUpdate.toLocaleTimeString()}</small><br>
            <button onclick="window.JeepNi.dashboard.notifyPassenger('${passenger.id}')" style="
                background: #20C997;
                border: none;
                color: white;
                padding: 4px 8px;
                border-radius: 6px;
                font-size: 10px;
                cursor: pointer;
                margin-top: 4px;
            ">Notify Pickup</button>
        </div>
    `);

    this.livePassengerMarkers = this.livePassengerMarkers || [];
    this.livePassengerMarkers.push(marker);
};

DriverDashboard.prototype.notifyPassenger = function(passengerId) {
    this.showNotification(`Pickup notification sent to ${passengerId}`, 'success');
    console.log('Notifying passenger:', passengerId);
};

// Global logout function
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