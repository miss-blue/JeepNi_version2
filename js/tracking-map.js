/**
 * JeepNi Real-Time Tracking Map JavaScript
 * Displays live jeepney locations with route-colored markers
 */

console.log('JeepNi tracking-map.js loaded successfully');

class JeepNiTrackingMap {
    constructor() {
        this.map = null;
        this.jeepneyMarkers = [];
        this.stopMarkers = [];
        this.routeColors = {
            binloc: '#FFD700',
            boquig: '#32CD32', 
            gueset: '#4169E1',
            longos: '#FFB6C1',
            tondaligan: '#DDA0DD'
        };
        this.updateInterval = null;
        this.init();
    }

    init() {
        console.log('Initializing tracking map...');
        this.initializeMap();
        this.loadJeepneyStops();
        this.loadJeepneyLocations();
        this.startRealTimeUpdates();
        this.updateActiveDriversList();
    }

    initializeMap() {
        // Initialize Leaflet map centered on Dagupan City
        this.map = L.map('map').setView([16.0472, 120.3340], 13);

        // Add OpenStreetMap tiles
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '© OpenStreetMap contributors'
        }).addTo(this.map);

        console.log('Map initialized successfully');
    }

    loadJeepneyStops() {
        // Define 26 specific jeepney stops for all routes
        const jeepneyStops = [
            // Binloc Route (Yellow)
            { name: "Dagupan Terminal", route: "binloc", lat: 16.0472, lng: 120.3340 },
            { name: "City Plaza", route: "binloc", lat: 16.0485, lng: 120.3355 },
            { name: "CSI Mall", route: "binloc", lat: 16.0498, lng: 120.3368 },
            { name: "Binloc Bridge", route: "binloc", lat: 16.0510, lng: 120.3380 },
            { name: "Binloc Market", route: "binloc", lat: 16.0525, lng: 120.3395 },
            
            // Boquig Route (Green) 
            { name: "Dagupan Terminal", route: "boquig", lat: 16.0472, lng: 120.3340 },
            { name: "Magsaysay Bridge", route: "boquig", lat: 16.0460, lng: 120.3325 },
            { name: "Boquig Elementary", route: "boquig", lat: 16.0445, lng: 120.3310 },
            { name: "Boquig Barangay Hall", route: "boquig", lat: 16.0430, lng: 120.3295 },
            { name: "Boquig Riverside", route: "boquig", lat: 16.0415, lng: 120.3280 },
            
            // Gueset Route (Blue)
            { name: "Dagupan Terminal", route: "gueset", lat: 16.0472, lng: 120.3340 },
            { name: "AB Fernandez Ave", route: "gueset", lat: 16.0490, lng: 120.3370 },
            { name: "Gueset Junction", route: "gueset", lat: 16.0505, lng: 120.3385 },
            { name: "Gueset Elementary", route: "gueset", lat: 16.0520, lng: 120.3400 },
            { name: "Gueset Cemetery", route: "gueset", lat: 16.0535, lng: 120.3415 },
            { name: "Gueset Terminal", route: "gueset", lat: 16.0550, lng: 120.3430 },
            
            // Longos Route (Pale Red)
            { name: "Dagupan Terminal", route: "longos", lat: 16.0472, lng: 120.3340 },
            { name: "Perez Boulevard", route: "longos", lat: 16.0455, lng: 120.3360 },
            { name: "Longos Bridge", route: "longos", lat: 16.0440, lng: 120.3375 },
            { name: "Longos Market", route: "longos", lat: 16.0425, lng: 120.3390 },
            { name: "Longos Barangay Hall", route: "longos", lat: 16.0410, lng: 120.3405 },
            
            // Tondaligan Route (Light Purple)
            { name: "Dagupan Terminal", route: "tondaligan", lat: 16.0472, lng: 120.3340 },
            { name: "Bonuan Gueset", route: "tondaligan", lat: 16.0580, lng: 120.3480 },
            { name: "Tondaligan Beach Road", route: "tondaligan", lat: 16.0650, lng: 120.3520 },
            { name: "Tondaligan Beach Resort", route: "tondaligan", lat: 16.0680, lng: 120.3540 },
            { name: "Tondaligan Park", route: "tondaligan", lat: 16.0700, lng: 120.3560 }
        ];

        // Add stop markers to map
        jeepneyStops.forEach(stop => {
            const marker = L.circleMarker([stop.lat, stop.lng], {
                color: this.routeColors[stop.route],
                fillColor: this.routeColors[stop.route],
                fillOpacity: 0.3,
                radius: 6,
                weight: 2
            }).addTo(this.map);

            marker.bindPopup(`
                <strong>${stop.name}</strong><br>
                Route: ${stop.route.charAt(0).toUpperCase() + stop.route.slice(1)}<br>
                <span style="color: ${this.routeColors[stop.route]};">●</span> Stop
            `);

            this.stopMarkers.push(marker);
        });

        console.log(`Loaded ${jeepneyStops.length} jeepney stops`);
    }

    loadJeepneyLocations() {
        // Simulate real jeepney locations (in production, this would come from GPS data)
        const activeJeepneys = [
            // Binloc Route
            { id: "BIN001", route: "binloc", driver: "Rodrigo Santos", lat: 16.0485, lng: 120.3355, status: "en_route", capacity: 15, maxCapacity: 20 },
            { id: "BIN002", route: "binloc", driver: "Ana Martinez", lat: 16.0510, lng: 120.3380, status: "available", capacity: 8, maxCapacity: 20 },
            { id: "BIN003", route: "binloc", driver: "Carlos Lopez", lat: 16.0525, lng: 120.3395, status: "full", capacity: 20, maxCapacity: 20 },
            
            // Boquig Route
            { id: "BOQ001", route: "boquig", driver: "Elena Cruz", lat: 16.0445, lng: 120.3310, status: "available", capacity: 12, maxCapacity: 20 },
            { id: "BOQ002", route: "boquig", driver: "Miguel Torres", lat: 16.0430, lng: 120.3295, status: "en_route", capacity: 18, maxCapacity: 20 },
            
            // Gueset Route
            { id: "GUE001", route: "gueset", driver: "Rosa Mendoza", lat: 16.0490, lng: 120.3370, status: "available", capacity: 5, maxCapacity: 20 },
            { id: "GUE002", route: "gueset", driver: "Jose Rivera", lat: 16.0520, lng: 120.3400, status: "en_route", capacity: 14, maxCapacity: 20 },
            { id: "GUE003", route: "gueset", driver: "Maria Santos", lat: 16.0535, lng: 120.3415, status: "full", capacity: 20, maxCapacity: 20 },
            { id: "GUE004", route: "gueset", driver: "Juan Dela Cruz", lat: 16.0550, lng: 120.3430, status: "available", capacity: 7, maxCapacity: 20 },
            
            // Longos Route
            { id: "LON001", route: "longos", driver: "Pedro Garcia", lat: 16.0440, lng: 120.3375, status: "en_route", capacity: 16, maxCapacity: 20 },
            { id: "LON002", route: "longos", driver: "Carmen Reyes", lat: 16.0425, lng: 120.3390, status: "available", capacity: 3, maxCapacity: 20 },
            
            // Tondaligan Route
            { id: "TON001", route: "tondaligan", driver: "Working Driver", lat: 16.0580, lng: 120.3480, status: "available", capacity: 10, maxCapacity: 20 }
        ];

        // Clear existing markers
        this.jeepneyMarkers.forEach(marker => this.map.removeLayer(marker));
        this.jeepneyMarkers = [];

        // Add jeepney markers
        activeJeepneys.forEach(jeepney => {
            const statusIcon = this.getStatusIcon(jeepney.status);
            const routeColor = this.routeColors[jeepney.route];
            
            // Create custom icon
            const jeepneyIcon = L.divIcon({
                html: `
                    <div style="
                        background: ${routeColor}; 
                        border: 3px solid white; 
                        border-radius: 50%; 
                        width: 30px; 
                        height: 30px; 
                        display: flex; 
                        align-items: center; 
                        justify-content: center;
                        box-shadow: 0 2px 5px rgba(0,0,0,0.3);
                        position: relative;
                    ">
                        <i class="fas fa-bus" style="color: white; font-size: 12px;"></i>
                        <div style="
                            position: absolute; 
                            top: -5px; 
                            right: -5px; 
                            width: 12px; 
                            height: 12px; 
                            border-radius: 50%; 
                            background: ${this.getStatusColor(jeepney.status)};
                            border: 2px solid white;
                        "></div>
                    </div>
                `,
                className: 'jeepney-marker',
                iconSize: [30, 30],
                iconAnchor: [15, 15]
            });

            const marker = L.marker([jeepney.lat, jeepney.lng], { icon: jeepneyIcon }).addTo(this.map);

            marker.bindPopup(`
                <div style="min-width: 200px;">
                    <strong>${jeepney.id}</strong><br>
                    <strong>Driver:</strong> ${jeepney.driver}<br>
                    <strong>Route:</strong> ${jeepney.route.charAt(0).toUpperCase() + jeepney.route.slice(1)}<br>
                    <strong>Status:</strong> <span style="color: ${this.getStatusColor(jeepney.status)};">${statusIcon} ${jeepney.status.replace('_', ' ').toUpperCase()}</span><br>
                    <strong>Capacity:</strong> ${jeepney.capacity}/${jeepney.maxCapacity} 
                    ${jeepney.capacity >= jeepney.maxCapacity ? '<span class="badge bg-danger">FULL</span>' : ''}
                </div>
            `);

            this.jeepneyMarkers.push(marker);
        });

        console.log(`Loaded ${activeJeepneys.length} active jeepneys`);
        this.updateLastUpdateTime();
    }

    getStatusIcon(status) {
        const icons = {
            'available': '●',
            'en_route': '●', 
            'full': '●',
            'offline': '●'
        };
        return icons[status] || '●';
    }

    getStatusColor(status) {
        const colors = {
            'available': '#28a745',
            'en_route': '#ffc107',
            'full': '#dc3545',
            'offline': '#6c757d'
        };
        return colors[status] || '#6c757d';
    }

    startRealTimeUpdates() {
        // Update locations every 30 seconds
        this.updateInterval = setInterval(() => {
            this.loadJeepneyLocations();
            console.log('Updated jeepney locations');
        }, 30000);

        console.log('Real-time updates started');
    }

    updateLastUpdateTime() {
        const now = new Date();
        const timeString = now.toLocaleTimeString();
        const updateElement = document.getElementById('lastUpdate');
        if (updateElement) {
            updateElement.textContent = `Last updated: ${timeString}`;
        }
    }

    updateActiveDriversList() {
        const driversList = document.getElementById('activeDriversList');
        if (!driversList) return;

        const drivers = [
            { name: "Rodrigo Santos", route: "binloc", status: "en_route" },
            { name: "Elena Cruz", route: "boquig", status: "available" },
            { name: "Rosa Mendoza", route: "gueset", status: "available" },
            { name: "Pedro Garcia", route: "longos", status: "en_route" },
            { name: "Working Driver", route: "tondaligan", status: "available" }
        ];

        const driversHtml = drivers.map(driver => `
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span>${driver.name}</span>
                <div>
                    <span style="color: ${this.routeColors[driver.route]};">●</span>
                    <span style="color: ${this.getStatusColor(driver.status)};">●</span>
                </div>
            </div>
        `).join('');

        driversList.innerHTML = driversHtml;
    }

    refresh() {
        console.log('Refreshing map data...');
        this.loadJeepneyLocations();
        this.updateActiveDriversList();
        
        // Show refresh notification
        const alertsContainer = document.getElementById('alertsContainer');
        if (alertsContainer) {
            alertsContainer.innerHTML = `
                <div class="alert alert-success alert-sm">
                    <i class="fas fa-sync-alt me-2"></i>
                    Map data refreshed successfully
                </div>
            `;
            
            // Reset to normal after 3 seconds
            setTimeout(() => {
                alertsContainer.innerHTML = `
                    <div class="alert alert-info alert-sm">
                        <i class="fas fa-info-circle me-2"></i>
                        All systems operating normally
                    </div>
                `;
            }, 3000);
        }
    }

    destroy() {
        if (this.updateInterval) {
            clearInterval(this.updateInterval);
        }
        console.log('Tracking map destroyed');
    }
}

// Initialize map when DOM is ready
let mapInstance = null;

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', () => {
        mapInstance = new JeepNiTrackingMap();
        window.JeepNiMap = mapInstance;
    });
} else {
    mapInstance = new JeepNiTrackingMap();
    window.JeepNiMap = mapInstance;
}

console.log('JeepNi tracking map system initialized');