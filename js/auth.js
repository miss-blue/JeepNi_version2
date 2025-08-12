// JeepNi Authentication Module
import { 
    auth, 
    database, 
    DB_PATHS, 
    USER_ROLES, 
    generateId, 
    handleFirebaseError,
    validateEmail,
    validatePhoneNumber
} from './firebase-config.js';

import { 
    createUserWithEmailAndPassword, 
    signInWithEmailAndPassword, 
    signOut,
    onAuthStateChanged,
    updateProfile
} from 'https://www.gstatic.com/firebasejs/10.7.1/firebase-auth.js';

import { 
    ref, 
    set, 
    get, 
    update, 
    child, 
    push 
} from 'https://www.gstatic.com/firebasejs/10.7.1/firebase-database.js';

// Authentication state management
let currentUser = null;
let authInitialized = false;

// Initialize auth state listener
onAuthStateChanged(auth, (user) => {
    currentUser = user;
    authInitialized = true;
    console.log('Auth state changed:', user ? 'signed in' : 'signed out');
});

// Register new user
export async function registerUser(userData) {
    try {
        console.log('Registering user:', userData.email);

        // Validate driver code if user is a driver
        if (userData.userType === 'driver') {
            const isValidDriverCode = await validateDriverCode(userData.driverCode);
            if (!isValidDriverCode) {
                return {
                    success: false,
                    error: 'Invalid driver code. Please contact the administrator.'
                };
            }
        }

        // Check if phone number is already in use
        const phoneExists = await checkPhoneNumberExists(userData.contactNumber);
        if (phoneExists) {
            return {
                success: false,
                error: 'This phone number is already registered.'
            };
        }

        // Create Firebase Auth user
        const userCredential = await createUserWithEmailAndPassword(
            auth, 
            userData.email, 
            userData.password
        );

        const user = userCredential.user;

        // Update user profile
        await updateProfile(user, {
            displayName: userData.fullName
        });

        // Prepare user data for database
        const dbUserData = {
            uid: user.uid,
            email: userData.email,
            fullName: userData.fullName,
            firstName: userData.firstName || userData.fullName.split(' ')[0],
            lastName: userData.lastName || userData.fullName.split(' ').slice(1).join(' '),
            contactNumber: userData.contactNumber,
            role: userData.userType,
            createdAt: Date.now(),
            lastActive: Date.now(),
            status: 'active',
            isOnline: false
        };

        // Add role-specific data
        if (userData.userType === 'driver') {
            dbUserData.driverCode = userData.driverCode;
            dbUserData.jeepneyAssigned = null;
            dbUserData.routeAssigned = null;
            dbUserData.isOnDuty = false;
        }

        // Save user data to Realtime Database
        await set(ref(database, `${DB_PATHS.users}/${user.uid}`), dbUserData);

        // Add to role-specific collection
        if (userData.userType === 'driver') {
            await set(ref(database, `${DB_PATHS.drivers}/${user.uid}`), {
                ...dbUserData,
                driverCode: userData.driverCode,
                totalTrips: 0,
                rating: 5.0,
                isVerified: false
            });
        } else {
            await set(ref(database, `${DB_PATHS.passengers}/${user.uid}`), {
                ...dbUserData,
                preferredRoutes: [],
                tripHistory: []
            });
        }

        // Mark driver code as used
        if (userData.userType === 'driver') {
            await update(ref(database, `${DB_PATHS.driverCodes}/${userData.driverCode}`), {
                used: true,
                usedBy: user.uid,
                usedAt: Date.now()
            });
        }

        console.log('User registered successfully:', user.uid);
        return { success: true, user: dbUserData };

    } catch (error) {
        console.error('Registration error:', error);
        return {
            success: false,
            error: handleFirebaseError(error)
        };
    }
}

// Login user
export async function loginUser(loginData) {
    try {
        console.log('Logging in user:', loginData.email);

        // Validate driver code if user is a driver
        if (loginData.role === 'driver' && loginData.driverCode) {
            const isValidDriverCode = await validateDriverCodeForUser(loginData.email, loginData.driverCode);
            if (!isValidDriverCode) {
                return {
                    success: false,
                    error: 'Invalid driver code for this account.'
                };
            }
        }

        // Sign in with Firebase Auth
        const userCredential = await signInWithEmailAndPassword(
            auth,
            loginData.email,
            loginData.password
        );

        const user = userCredential.user;

        // Get user data from database
        const userData = await getUserData(user.uid);
        if (!userData) {
            return {
                success: false,
                error: 'User data not found. Please contact support.'
            };
        }

        // Verify role matches expected role
        if (loginData.role !== 'passenger' && userData.role !== loginData.role) {
            return {
                success: false,
                error: 'Invalid user role for this login type.'
            };
        }

        // Update last active and online status
        await update(ref(database, `${DB_PATHS.users}/${user.uid}`), {
            lastActive: Date.now(),
            isOnline: true
        });

        console.log('User logged in successfully:', user.uid);
        return { success: true, user: userData };

    } catch (error) {
        console.error('Login error:', error);
        return {
            success: false,
            error: handleFirebaseError(error)
        };
    }
}

// Logout user
export async function logout() {
    try {
        if (currentUser) {
            // Update online status
            await update(ref(database, `${DB_PATHS.users}/${currentUser.uid}`), {
                isOnline: false,
                lastActive: Date.now()
            });
        }

        await signOut(auth);
        currentUser = null;
        console.log('User logged out successfully');
        return { success: true };

    } catch (error) {
        console.error('Logout error:', error);
        return {
            success: false,
            error: handleFirebaseError(error)
        };
    }
}

// Get current user data
export async function getCurrentUser() {
    try {
        if (!currentUser) {
            return null;
        }

        const userData = await getUserData(currentUser.uid);
        return userData;

    } catch (error) {
        console.error('Error getting current user:', error);
        return null;
    }
}

// Get user data from database
async function getUserData(uid) {
    try {
        const snapshot = await get(ref(database, `${DB_PATHS.users}/${uid}`));
        return snapshot.exists() ? snapshot.val() : null;
    } catch (error) {
        console.error('Error getting user data:', error);
        return null;
    }
}

// Validate driver code
async function validateDriverCode(driverCode) {
    try {
        const snapshot = await get(ref(database, `${DB_PATHS.driverCodes}/${driverCode}`));
        
        if (!snapshot.exists()) {
            return false;
        }

        const codeData = snapshot.val();
        return codeData.isActive && !codeData.used;

    } catch (error) {
        console.error('Error validating driver code:', error);
        return false;
    }
}

// Validate driver code for specific user
async function validateDriverCodeForUser(email, driverCode) {
    try {
        // Get all users and find one with matching email
        const usersSnapshot = await get(ref(database, DB_PATHS.users));
        
        if (!usersSnapshot.exists()) {
            return false;
        }

        const users = usersSnapshot.val();
        const userRecord = Object.values(users).find(user => user.email === email);
        
        if (!userRecord || userRecord.role !== 'driver') {
            return false;
        }

        return userRecord.driverCode === driverCode;

    } catch (error) {
        console.error('Error validating driver code for user:', error);
        return false;
    }
}

// Check if phone number already exists
async function checkPhoneNumberExists(phoneNumber) {
    try {
        const usersSnapshot = await get(ref(database, DB_PATHS.users));
        
        if (!usersSnapshot.exists()) {
            return false;
        }

        const users = usersSnapshot.val();
        return Object.values(users).some(user => user.contactNumber === phoneNumber);

    } catch (error) {
        console.error('Error checking phone number:', error);
        return false;
    }
}

// Admin functions for managing driver codes
export async function generateDriverCode() {
    try {
        const code = generateId().toUpperCase().substring(0, 8);
        
        await set(ref(database, `${DB_PATHS.driverCodes}/${code}`), {
            code: code,
            isActive: true,
            used: false,
            createdAt: Date.now(),
            createdBy: currentUser?.uid || 'system'
        });

        return { success: true, code: code };

    } catch (error) {
        console.error('Error generating driver code:', error);
        return {
            success: false,
            error: handleFirebaseError(error)
        };
    }
}

// Get all users (admin only)
export async function getAllUsers() {
    try {
        const usersSnapshot = await get(ref(database, DB_PATHS.users));
        
        if (!usersSnapshot.exists()) {
            return { success: true, users: [] };
        }

        const users = Object.values(usersSnapshot.val());
        
        // Sort by creation date
        users.sort((a, b) => (b.createdAt || 0) - (a.createdAt || 0));

        return { success: true, users: users };

    } catch (error) {
        console.error('Error getting all users:', error);
        return {
            success: false,
            error: handleFirebaseError(error)
        };
    }
}

// Get users by role
export async function getUsersByRole(role) {
    try {
        const collection = role === 'driver' ? DB_PATHS.drivers : DB_PATHS.passengers;
        const snapshot = await get(ref(database, collection));
        
        if (!snapshot.exists()) {
            return { success: true, users: [] };
        }

        const users = Object.values(snapshot.val());
        users.sort((a, b) => (b.createdAt || 0) - (a.createdAt || 0));

        return { success: true, users: users };

    } catch (error) {
        console.error('Error getting users by role:', error);
        return {
            success: false,
            error: handleFirebaseError(error)
        };
    }
}

// Update user status (admin only)
export async function updateUserStatus(uid, status) {
    try {
        await update(ref(database, `${DB_PATHS.users}/${uid}`), {
            status: status,
            updatedAt: Date.now()
        });

        return { success: true };

    } catch (error) {
        console.error('Error updating user status:', error);
        return {
            success: false,
            error: handleFirebaseError(error)
        };
    }
}

// Check if user is authenticated
export function isAuthenticated() {
    return currentUser !== null;
}

// Check if user has specific role
export async function hasRole(requiredRole) {
    try {
        if (!currentUser) {
            return false;
        }

        const userData = await getUserData(currentUser.uid);
        return userData && userData.role === requiredRole;

    } catch (error) {
        console.error('Error checking user role:', error);
        return false;
    }
}

// Wait for auth initialization
export function waitForAuth() {
    return new Promise((resolve) => {
        if (authInitialized) {
            resolve(currentUser);
        } else {
            const unsubscribe = onAuthStateChanged(auth, (user) => {
                unsubscribe();
                resolve(user);
            });
        }
    });
}

console.log('JeepNi auth.js loaded successfully');
