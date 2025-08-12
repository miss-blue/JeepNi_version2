# JeepNi Firebase Database Schema

## Organization Principle
All collections use **userId** as the primary key for consistency and easy cross-referencing.

## Database Structure

### 1. users/{userId}
**Purpose**: Main user accounts table
**Key**: userId (generated: DRV_timestamp_random or PSG_timestamp_random)

```json
{
  "userId": "DRV_374472_9779",
  "fullName": "Juan Dela Cruz",
  "email": "juan@example.com",
  "contactNumber": "09123456789",
  "role": "driver",
  "passwordHash": "hashed_password",
  "isVerified": true,
  "isActive": true,
  "registrationDate": 1754375472000,
  "lastLogin": 1754375672000,
  "profile": {
    "avatar": null,
    "preferences": {
      "notifications": true,
      "language": "en",
      "theme": "light"
    }
  },
  "driverData": {
    "driverCode": "DRIVER001",
    "route": "binloc",
    "jeepneyNumber": "ABC-123",
    "licenseNumber": "1234567890",
    "status": "offline",
    "isAvailable": false,
    "capacity": {
      "current": 0,
      "maximum": 20
    },
    "vehicle": {
      "plateNumber": "ABC-123",
      "model": "Jeepney",
      "route": "binloc",
      "capacity": 20
    }
  }
}
```

### 2. drivers/{userId}
**Purpose**: Driver-specific operational data
**Key**: userId (same as users table)

```json
{
  "userId": "DRV_374472_9779",
  "driverCode": "DRIVER001",
  "route": "binloc",
  "jeepneyNumber": "ABC-123",
  "status": "offline",
  "isAvailable": false,
  "capacity": {
    "current": 0,
    "maximum": 20
  },
  "vehicle": {
    "plateNumber": "ABC-123",
    "model": "Jeepney",
    "route": "binloc",
    "capacity": 20
  }
}
```

### 3. locations/{userId}
**Purpose**: Real-time driver location tracking
**Key**: userId (driver's userId)

```json
{
  "userId": "DRV_374472_9779",
  "lat": 16.0413,
  "lng": 120.3384,
  "timestamp": 1754375472000,
  "status": "available",
  "route": "binloc",
  "heading": 45,
  "speed": 25,
  "passengers": 8,
  "capacity": 20,
  "lastUpdate": 1754375472000
}
```

### 4. trips/{tripId}
**Purpose**: Trip logging and history
**Key**: tripId (generated: TRIP_timestamp_random)

```json
{
  "tripId": "TRIP_374472_1234",
  "driverId": "DRV_374472_9779",
  "passengerId": "PSG_374472_5678",
  "route": "binloc",
  "startTime": 1754375472000,
  "endTime": 1754375672000,
  "status": "completed",
  "startLocation": {
    "lat": 16.0413,
    "lng": 120.3384,
    "address": "Bonuan Terminal"
  },
  "endLocation": {
    "lat": 16.0513,
    "lng": 120.3484,
    "address": "Binloc Terminal"
  },
  "fare": 15.00,
  "distance": 15.2,
  "duration": 2700000
}
```

### 5. driverCodes/{driverCode}
**Purpose**: Driver verification codes management
**Key**: driverCode (e.g., "DRIVER001", "BIN001")

```json
{
  "code": "DRIVER001",
  "route": "binloc",
  "jeepneyNumber": "ABC-123",
  "driverName": "Juan Dela Cruz",
  "isActive": true,
  "isUsed": true,
  "usedBy": "DRV_374472_9779",
  "usedDate": 1754375472000,
  "createdDate": 1754375372000,
  "expiryDate": 1785911472000,
  "createdBy": "admin"
}
```

### 6. routes/{routeId}
**Purpose**: Route definitions and information
**Key**: routeId (e.g., "binloc", "boquig")

```json
{
  "routeId": "binloc",
  "routeName": "Binloc",
  "color": "#FFD700",
  "description": "Bonuan to Binloc route",
  "stops": [
    "Bonuan Terminal",
    "City Hall", 
    "Market",
    "Binloc Terminal"
  ],
  "distance": "15.2",
  "estimatedTime": "45",
  "fare": "15.00"
}
```

### 7. notifications/{notificationId}
**Purpose**: System and user notifications
**Key**: notificationId (generated: NOTIF_timestamp_random)

```json
{
  "notificationId": "NOTIF_374472_1111",
  "type": "trip_update",
  "title": "Trip Started",
  "message": "Your jeepney ride has started",
  "timestamp": 1754375472000,
  "recipients": ["PSG_374472_5678"],
  "isRead": false,
  "targetUserId": "PSG_374472_5678",
  "relatedTripId": "TRIP_374472_1234"
}
```

## Key Design Principles

1. **Consistent userId Usage**: All collections use userId as primary key for easy joins
2. **Role-based Data**: Driver-specific data stored in both users and drivers collections
3. **Real-time Optimization**: Locations table optimized for frequent updates
4. **Audit Trail**: Creation dates, modification dates, and user tracking
5. **Flexible Notifications**: Support for individual and broadcast notifications

## Query Examples

### Get all driver locations:
```javascript
database.ref('locations').once('value')
```

### Get specific driver's current location:
```javascript
database.ref('locations/' + driverId).once('value')
```

### Get user's trip history:
```javascript
database.ref('trips').orderByChild('passengerId').equalTo(userId).once('value')
```

### Get active driver codes:
```javascript
database.ref('driverCodes').orderByChild('isActive').equalTo(true).once('value')
```