# Firebase Setup Guide for JeepNi

## Current Status
✅ Registration system is working with Firebase-compatible data structure  
✅ Local JSON storage is functioning as backup  
⚠️ Firebase integration ready but needs proper credentials  

## How to Enable Firebase Integration

### Step 1: Get Firebase Service Account
1. Go to [Firebase Console](https://console.firebase.google.com/)
2. Select your project: `jeepni-6b6fb`
3. Go to Project Settings → Service Accounts
4. Click "Generate new private key"
5. Download the JSON file

### Step 2: Add Service Account to Project
1. Rename the downloaded file to: `firebase-service-account.json`
2. Place it in the project root directory
3. The system will automatically detect and use it

### Step 3: Verify Integration
- The backend will automatically log "Firebase integration enabled successfully"
- New registrations will be saved to both local JSON and Firebase
- Existing local users can be synced to Firebase

## Firebase Database Structure
Users are stored with this structure:
```
/users/{userId}
├── userId: "DRV_timestamp_random" or "PSG_timestamp_random"
├── fullName: string
├── email: string|null
├── contactNumber: string
├── role: "driver"|"passenger"
├── passwordHash: string (bcrypt)
├── isVerified: boolean
├── isActive: boolean
├── registrationDate: timestamp
├── lastLogin: timestamp|null
├── profile: object
└── driverData: object (for drivers only)
```

## Benefits of Firebase Integration
- Real-time synchronization across devices
- Automatic backup and recovery
- Scalable user management
- Push notification support
- Enhanced security features

## Fallback Behavior
Without Firebase credentials:
- ✅ All registration features work normally
- ✅ Data saved to local JSON file
- ✅ System ready for Firebase upgrade
- ⚠️ No real-time sync between devices