// JeepNi Map Management Module
import { 
    database, 
    DB_PATHS, 
    ROUTES, 
    JEEPNEY_STATUS,
    calculateDistance,
    getRouteColor,
    showErrorMessage,
    showSuccessMessage
} from './firebase-config.js';

import { getCurrentUser } from './auth.js';

import { 
    ref, 
    set, 
    get, 
    onValue, 
    off 
} from 'https://www.gstatic.com/firebasejs/10.7.1/firebase-database.js';

// Map state management
let currentUser = null;
let mapInstance = null;
let mapType = null;
let markers = [];
let userLocationMarker = null;
let realTimeListeners = [];
let locationWatcher = null;
let userLocation = null;

// Map configuration
const mapConfig = {
    defaultCenter: { lat: 16.0436, lng: 120.3337 }, // Dagupan City coordinates
    defaultZoom: 14,
    updateInterval: 5000 // 5 seconds
};

// Initialize map based on current page
document.addEventListener('DOMContentLoaded', async function() {
    try {
        currentUser = await getCurrentUser();
        
        // Determine map type from URL
        const path = window.location.pathname;
        if (path.includes('admin-dashboard.html')) {
            mapType = 'admin';
            await initializeAdminMap();
        } else if (path.includes('driver-dashboard.html')) {
            mapType = 'driver';
            await initializeDriverMap();
        } else if (path.includes('passenger-dashboard.html')) {
            mapType = 'passenger';
            await initializePassengerMap();
        }
    } catch (error) {
        console.error('Map initialization error:', error);
    }
});

// Initialize Admin Map
async function initializeAdminMap() {
    console.log('Initializing admin map...');
    
    const mapContainer = document.getElementById('adminMap');
    if (!mapContainer) return;
    
    try {
        // Create placeholder map interface
        createMapPlaceholder(mapContainer, 'admin');
        
        // Setup real-time location tracking
        setupLocationTracking();
        
        // Load initial locations
        await loadAllLocations();
        
        console.log('Admin map initialized');
        
    } catch (error) {
        console.error('Admin map initialization error:', error);
        showMapError(mapContainer, 'Failed to initialize admin map');
    }
}

// Initialize Driver Map
async function initializeDriverMap() {
    console.log('Initializing driver map...');
    
    const mapContainer = document.getElementById('driverMap');
    if (!mapContainer) return;
    
    try {
        // Create placeholder map interface
        createMapPlaceholder(mapContainer, 'driver');
        
        // Setup location tracking for driver
        await setupDriverLocationSharing();
        
        // Load other jeepneys and passengers
        await loadNearbyLocations();
        
        console.log('Driver map initialized');
        
    } catch (error) {
        console.error('Driver map initialization error:', error);
        showMapError(mapContainer, 'Failed to initialize driver map');
    }
}

// Initialize Passenger Map
async function initializePassengerMap() {
    console.log('Initializing passenger map...');
    
    const mapContainer = document.getElementById('passengerMap');
    if (!mapContainer) return;
    
    try {
        // Create placeholder map interface
        createMapPlaceholder(mapContainer, 'passenger');
        
        // Load jeepney locations
        await loadJeepneyLocations();
        
        console.log('Passenger map initialized');
        
    } catch (error) {
        console.error('Passenger map initialization error:', error);
        showMapError(mapContainer, 'Failed to initialize passenger map');
    }
}

// Create Map Placeholder with Interactive Elements
function createMapPlaceholder(container, type) {
    const mapContent = document.createElement('div');
    mapContent.className = 'map-placeholder-content';
    mapContent.style.cssText = `
        width: 100%;
        height: 100%;
        background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
        border: 2px dashed #dee2e6;
        border-radius: 15px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        position: relative;
        overflow: hidden;
    `;
    
    // Add animated background grid
    const grid = document.createElement('div');
    grid.style.cssText = `
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-image: 
            linear-gradient(rgba(65, 105, 225, 0.1) 1px, transparent 1px),
            linear-gradient(90deg, rgba(65, 105, 225, 0.1) 1px, transparent 1px);
        background-size: 20px 20px;
        animation: grid-move 10s linear infinite;
    `;
    mapContent.appendChild(grid);
    
    // Add map content based on type
    const content = document.createElement('div');
    content.style.cssText = `
        position: relative;
        z-index: 2;
        text-align: center;
        color: #6c757d;
        background: rgba(255, 255, 255, 0.9);
        padding: 2rem;
        border-radius: 10px;
        box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        max-width: 80%;
    `;
    
    content.innerHTML = createMapContentByType(type);
    mapContent.appendChild(content);
    
    // Add location markers container
    const markersContainer = document.createElement('div');
    markersContainer.id = `${type}-markers`;
    markersContainer.style.cssText = `
        position: absolute;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        pointer-events: none;
    `;
    mapContent.appendChild(markersContainer);
    
    container.innerHTML = '';
    container.appendChild(mapContent);
    
    // Add CSS animation
    const style = document.createElement('style');
    style.textContent = `
        @keyframes grid-move {
            0% { transform: translate(0, 0); }
            100% { transform: translate(20px, 20px); }
        }
        
        .marker {
            position: absolute;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            border: 2px solid white;
            box-shadow: 0 2px 5px rgba(0,0,0,0.3);
            transform: translate(-50%, -50%);
            animation: pulse 2s infinite;
            pointer-events: auto;
            cursor: pointer;
        }
        
        .marker.jeepney {
            width: 25px;
            height: 25px;
            border-radius: 15% 85% 15% 85%;
        }
        
        .marker.passenger {
            width: 15px;
            height: 15px;
        }
        
        @keyframes pulse {
            0% { transform: translate(-50%, -50%) scale(1); }
            50% { transform: translate(-50%, -50%) scale(1.1); }
            100% { transform: translate(-50%, -50%) scale(1); }
        }
        
        .marker-tooltip {
            position: absolute;
            bottom: 100%;
            left: 50%;
            transform: translateX(-50%);
            background: rgba(0,0,0,0.8);
            color: white;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            white-space: nowrap;
            opacity: 0;
            transition: opacity 0.3s;
            pointer-events: none;
        }
        
        .marker:hover .marker-tooltip {
            opacity: 1;
        }
    `;
    document.head.appendChild(style);
}

// Create map content based on type
function createMapContentByType(type) {
    switch (type) {
        case 'admin':
            return `
                <i class="fas fa-map fa-3x mb-3 text-primary"></i>
                <h5>Admin Live Tracking Map</h5>
                <p>Real-time monitoring of all jeepneys and passengers</p>
                <div class="map-legend mt-3">
                    <small>
                        <i class="fas fa-bus text-warning me-2"></i>Active Jeepneys
                        <i class="fas fa-bus text-danger ms-3 me-2"></i>Full Jeepneys
                        <i class="fas fa-user text-success ms-3 me-2"></i>Passengers
                    </small>
                </div>
                <div class="mt-3">
                    <div id="admin-location-stats" class="text-muted">
                        <small>Loading location data...</small>
                    </div>
                </div>
            `;
        case 'driver':
            return `
                <i class="fas fa-steering-wheel fa-3x mb-3 text-warning"></i>
                <h5>Driver Navigation Map</h5>
                <p>Your location and nearby passengers</p>
                <div class="map-legend mt-3">
                    <small>
                        <i class="fas fa-bus text-warning me-2"></i>Your Jeepney
                        <i class="fas fa-bus text-primary ms-3 me-2"></i>Other Jeepneys
                        <i class="fas fa-user text-success ms-3 me-2"></i>Passengers
                    </small>
                </div>
                <div class="mt-3">
                    <button class="btn btn-sm btn-primary" onclick="toggleLocationSharing()">
                        <i class="fas fa-location-arrow me-1"></i>Enable Location
                    </button>
                </div>
            `;
        case 'passenger':
            return `
                <i class="fas fa-user fa-3x mb-3 text-primary"></i>
                <h5>Passenger Live Map</h5>
                <p>Find available jeepneys near you</p>
                <div class="map-legend mt-3">
                    <small>
                        <i class="fas fa-bus text-success me-2"></i>Available
                        <i class="fas fa-bus text-danger ms-3 me-2"></i>Full
                        <i class="fas fa-map-marker-alt text-primary ms-3 me-2"></i>Your Location
                    </small>
                </div>
                <div class="mt-3">
                    <button class="btn btn-sm btn-primary" onclick="enableLocationAccess()">
                        <i class="fas fa-location-arrow me-1"></i>Share Location
                    </button>
                </div>
            `;
        default:
            return `
                <i class="fas fa-map fa-3x mb-3"></i>
                <h5>Map Loading...</h5>
                <p>Please wait while the map initializes</p>
            `;
    }
}

// Setup Location Tracking
function setupLocationTracking() {
    const locationsRef = ref(database, DB_PATHS.locations);
    const locationsListener = onValue(locationsRef, (snapshot) => {
        if (snapshot.exists()) {
            updateMapMarkers(snapshot.val());
        }
    });
    
    realTimeListeners.push(() => off(locationsRef, 'value', locationsListener));
}

// Setup Driver Location Sharing
async function setupDriverLocationSharing() {
    try {
        if (!navigator.geolocation) {
            throw new Error('Geolocation not supported');
        }
        
        // Request location permission
        const position = await getCurrentPosition();
        userLocation = {
            latitude: position.coords.latitude,
            longitude: position.coords.longitude
        };
        
        // Add user marker to map
        addUserMarker();
        
        // Start continuous location tracking
        locationWatcher = navigator.geolocation.watchPosition(
            async (position) => {
                userLocation = {
                    latitude: position.coords.latitude,
                    longitude: position.coords.longitude
                };
                
                // Update user marker
                updateUserMarker();
                
                // Send location to database
                await updateUserLocation(position.coords);
            },
            (error) => {
                console.error('Location error:', error);
                showErrorMessage('Location tracking error');
            },
            {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 60000
            }
        );
        
    } catch (error) {
        console.error('Error setting up location sharing:', error);
    }
}

// Load All Locations (Admin)
async function loadAllLocations() {
    try {
        const locationsSnapshot = await get(ref(database, DB_PATHS.locations));
        
        if (locationsSnapshot.exists()) {
            const locations = locationsSnapshot.val();
            updateMapMarkers(locations);
            updateLocationStats(locations);
        }
        
    } catch (error) {
        console.error('Error loading all locations:', error);
    }
}

// Load Nearby Locations (Driver)
async function loadNearbyLocations() {
    try {
        const locationsSnapshot = await get(ref(database, DB_PATHS.locations));
        
        if (locationsSnapshot.exists()) {
            const locations = locationsSnapshot.val();
            const nearbyLocations = filterNearbyLocations(locations, 5); // 5km radius
            updateMapMarkers(nearbyLocations);
        }
        
    } catch (error) {
        console.error('Error loading nearby locations:', error);
    }
}

// Load Jeepney Locations (Passenger)
async function loadJeepneyLocations() {
    try {
        const locationsSnapshot = await get(ref(database, DB_PATHS.locations));
        
        if (locationsSnapshot.exists()) {
            const locations = locationsSnapshot.val();
            const jeepneyLocations = Object.values(locations).filter(loc => loc.userType === 'driver');
            updateMapMarkers(Object.fromEntries(jeepneyLocations.map(loc => [loc.userId, loc])));
            updateNearbyJeepneysList(jeepneyLocations);
        }
        
    } catch (error) {
        console.error('Error loading jeepney locations:', error);
    }
}

// Update Map Markers
function updateMapMarkers(locations) {
    const container = document.querySelector(`#${mapType}-markers`);
    if (!container) return;
    
    // Clear existing markers
    container.innerHTML = '';
    
    Object.values(locations).forEach(location => {
        const marker = createMarker(location);
        container.appendChild(marker);
    });
    
    console.log(`Updated ${Object.keys(locations).length} markers on ${mapType} map`);
}

// Create Marker Element
function createMarker(location) {
    const marker = document.createElement('div');
    marker.className = `marker ${location.userType === 'driver' ? 'jeepney' : 'passenger'}`;
    
    // Calculate position (simplified - in real implementation would use proper map projection)
    const x = ((location.longitude - 120.3) * 1000) + 50; // Simplified coordinate conversion
    const y = ((16.1 - location.latitude) * 1000) + 50;
    
    marker.style.left = `${Math.max(10, Math.min(90, x))}%`;
    marker.style.top = `${Math.max(10, Math.min(90, y))}%`;
    
    // Set marker color based on type and status
    if (location.userType === 'driver') {
        const routeColor = getRouteColor(location.route);
        marker.style.backgroundColor = location.status === 'FULL' ? '#dc3545' : routeColor;
    } else {
        marker.style.backgroundColor = '#28a745';
    }
    
    // Add tooltip
    const tooltip = document.createElement('div');
    tooltip.className = 'marker-tooltip';
    tooltip.innerHTML = createMarkerTooltip(location);
    marker.appendChild(tooltip);
    
    // Add click handler
    marker.addEventListener('click', () => handleMarkerClick(location));
    
    return marker;
}

// Create Marker Tooltip
function createMarkerTooltip(location) {
    if (location.userType === 'driver') {
        const routeName = ROUTES[location.route]?.displayName || 'Unknown Route';
        return `
            <strong>${routeName}</strong><br>
            Status: ${location.status}<br>
            Updated: ${new Date(location.timestamp).toLocaleTimeString()}
        `;
    } else {
        return `
            <strong>Passenger</strong><br>
            Updated: ${new Date(location.timestamp).toLocaleTimeString()}
        `;
    }
}

// Handle Marker Click
function handleMarkerClick(location) {
    console.log('Marker clicked:', location);
    
    // Show details modal or info window
    // Implementation depends on specific requirements
}

// Add User Marker
function addUserMarker() {
    if (!userLocation) return;
    
    const userMarkerLocation = {
        userId: currentUser.uid,
        userType: mapType === 'driver' ? 'driver' : 'passenger',
        latitude: userLocation.latitude,
        longitude: userLocation.longitude,
        status: 'Current Location',
        timestamp: Date.now()
    };
    
    const container = document.querySelector(`#${mapType}-markers`);
    if (container) {
        userLocationMarker = createMarker(userMarkerLocation);
        userLocationMarker.classList.add('user-location');
        userLocationMarker.style.backgroundColor = '#007bff';
        userLocationMarker.style.zIndex = '1000';
        container.appendChild(userLocationMarker);
    }
}

// Update User Marker
function updateUserMarker() {
    if (userLocationMarker && userLocation) {
        const x = ((userLocation.longitude - 120.3) * 1000) + 50;
        const y = ((16.1 - userLocation.latitude) * 1000) + 50;
        
        userLocationMarker.style.left = `${Math.max(10, Math.min(90, x))}%`;
        userLocationMarker.style.top = `${Math.max(10, Math.min(90, y))}%`;
    }
}

// Update User Location in Database
async function updateUserLocation(coords) {
    try {
        const locationData = {
            userId: currentUser.uid,
            userType: mapType === 'driver' ? 'driver' : 'passenger',
            latitude: coords.latitude,
            longitude: coords.longitude,
            accuracy: coords.accuracy,
            timestamp: Date.now()
        };
        
        // Add additional data for drivers
        if (mapType === 'driver') {
            const routeSelect = document.getElementById('routeSelect');
            const statusElement = document.getElementById('jeepneyStatus');
            
            locationData.route = routeSelect?.value || null;
            locationData.status = statusElement?.textContent || 'Available';
        }
        
        await set(ref(database, `${DB_PATHS.locations}/${currentUser.uid}`), locationData);
        
    } catch (error) {
        console.error('Error updating user location:', error);
    }
}

// Filter Nearby Locations
function filterNearbyLocations(locations, radiusKm) {
    if (!userLocation) return locations;
    
    const nearbyLocations = {};
    
    Object.entries(locations).forEach(([userId, location]) => {
        const distance = calculateDistance(
            userLocation.latitude,
            userLocation.longitude,
            location.latitude,
            location.longitude
        );
        
        if (distance <= radiusKm) {
            nearbyLocations[userId] = { ...location, distance };
        }
    });
    
    return nearbyLocations;
}

// Update Location Stats (Admin)
function updateLocationStats(locations) {
    const statsElement = document.getElementById('admin-location-stats');
    if (!statsElement) return;
    
    const drivers = Object.values(locations).filter(loc => loc.userType === 'driver');
    const passengers = Object.values(locations).filter(loc => loc.userType === 'passenger');
    const availableDrivers = drivers.filter(loc => loc.status === 'Available');
    const fullDrivers = drivers.filter(loc => loc.status === 'FULL');
    
    statsElement.innerHTML = `
        <small>
            Active: ${drivers.length} jeepneys, ${passengers.length} passengers<br>
            Available: ${availableDrivers.length} | Full: ${fullDrivers.length}
        </small>
    `;
}

// Update Nearby Jeepneys List (Passenger)
function updateNearbyJeepneysList(jeepneyLocations) {
    const listContainer = document.getElementById('nearbyJeepneysList');
    if (!listContainer) return;
    
    if (!userLocation) {
        listContainer.innerHTML = `
            <div class="text-center text-muted py-4">
                <i class="fas fa-search-location fa-2x mb-3"></i>
                <p>Share your location to see nearby jeepneys</p>
            </div>
        `;
        return;
    }
    
    // Calculate distances and sort by proximity
    const nearbyJeepneys = jeepneyLocations
        .map(jeepney => ({
            ...jeepney,
            distance: calculateDistance(
                userLocation.latitude,
                userLocation.longitude,
                jeepney.latitude,
                jeepney.longitude
            )
        }))
        .filter(jeepney => jeepney.distance <= 2) // Within 2km
        .sort((a, b) => a.distance - b.distance);
    
    if (nearbyJeepneys.length === 0) {
        listContainer.innerHTML = `
            <div class="text-center text-muted py-4">
                <i class="fas fa-search fa-2x mb-3"></i>
                <p>No jeepneys found nearby</p>
            </div>
        `;
        return;
    }
    
    listContainer.innerHTML = nearbyJeepneys.map(jeepney => {
        const routeName = ROUTES[jeepney.route]?.displayName || 'Unknown Route';
        const routeColor = getRouteColor(jeepney.route);
        const eta = Math.ceil(jeepney.distance * 2); // Rough ETA calculation
        
        return `
            <div class="card mb-2">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <span class="badge me-2" style="background-color: ${routeColor}">
                                ${routeName}
                            </span>
                            <span class="badge ${jeepney.status === 'FULL' ? 'bg-danger' : 'bg-success'}">
                                ${jeepney.status}
                            </span>
                        </div>
                        <div class="text-end">
                            <small class="text-muted d-block">${jeepney.distance.toFixed(1)} km away</small>
                            <small class="text-primary">ETA: ~${eta} min</small>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }).join('');
}

// Utility function to get current position as Promise
function getCurrentPosition() {
    return new Promise((resolve, reject) => {
        if (!navigator.geolocation) {
            reject(new Error('Geolocation not supported'));
            return;
        }
        
        navigator.geolocation.getCurrentPosition(resolve, reject, {
            enableHighAccuracy: true,
            timeout: 10000,
            maximumAge: 60000
        });
    });
}

// Show Map Error
function showMapError(container, message) {
    container.innerHTML = `
        <div class="text-center text-danger py-4">
            <i class="fas fa-exclamation-triangle fa-3x mb-3"></i>
            <h5>Map Error</h5>
            <p>${message}</p>
            <button class="btn btn-primary" onclick="location.reload()">
                <i class="fas fa-refresh me-1"></i>Retry
            </button>
        </div>
    `;
}

// Global functions for map interactions
window.refreshMap = function() {
    console.log('Refreshing map...');
    
    switch (mapType) {
        case 'admin':
            loadAllLocations();
            break;
        case 'driver':
            loadNearbyLocations();
            break;
        case 'passenger':
            loadJeepneyLocations();
            break;
    }
};

window.toggleLocationSharing = async function() {
    if (!locationWatcher) {
        await setupDriverLocationSharing();
        showSuccessMessage('Location sharing enabled');
    } else {
        navigator.geolocation.clearWatch(locationWatcher);
        locationWatcher = null;
        showSuccessMessage('Location sharing disabled');
    }
};

window.enableLocationAccess = async function() {
    try {
        const position = await getCurrentPosition();
        userLocation = {
            latitude: position.coords.latitude,
            longitude: position.coords.longitude
        };
        
        addUserMarker();
        
        // Update passenger location
        await updateUserLocation(position.coords);
        
        // Reload jeepney locations to show nearby ones
        await loadJeepneyLocations();
        
        showSuccessMessage('Location access enabled');
        
        // Update location sharing status
        const statusElement = document.getElementById('locationSharingStatus');
        if (statusElement) {
            statusElement.textContent = 'On';
        }
        
    } catch (error) {
        console.error('Location access error:', error);
        showErrorMessage('Failed to access location. Please enable GPS and try again.');
    }
};

// Cleanup on page unload
window.addEventListener('beforeunload', function() {
    realTimeListeners.forEach(cleanup => cleanup());
    
    if (locationWatcher) {
        navigator.geolocation.clearWatch(locationWatcher);
    }
});

console.log('JeepNi map.js loaded successfully');
