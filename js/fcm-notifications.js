// JeepNi Firebase Cloud Messaging System
import { getMessaging, getToken, onMessage } from 'firebase/messaging';

window.FCMNotifications = class FCMNotifications {
    constructor() {
        this.messaging = null;
        this.token = null;
        this.init();
    }

    async init() {
        try {
            // Initialize Firebase Messaging
            this.messaging = getMessaging();
            
            // Request notification permission
            await this.requestPermission();
            
            // Get FCM token
            await this.getFCMToken();
            
            // Listen for foreground messages
            this.setupForegroundListener();
            
        } catch (error) {
            console.error('FCM initialization failed:', error);
        }
    }

    async requestPermission() {
        const permission = await Notification.requestPermission();
        
        if (permission === 'granted') {
            console.log('Notification permission granted');
            return true;
        } else {
            console.warn('Notification permission denied');
            return false;
        }
    }

    async getFCMToken() {
        try {
            const token = await getToken(this.messaging, {
                vapidKey: 'YOUR_VAPID_KEY' // Replace with actual VAPID key
            });
            
            if (token) {
                this.token = token;
                console.log('FCM Token:', token);
                
                // Save token to user profile
                await this.saveTokenToProfile(token);
                
                return token;
            } else {
                console.warn('No FCM token available');
                return null;
            }
        } catch (error) {
            console.error('Error getting FCM token:', error);
            return null;
        }
    }

    async saveTokenToProfile(token) {
        const currentUser = this.getCurrentUser();
        if (!currentUser) return;

        try {
            // Update user profile with FCM token
            const response = await fetch('/backend/api/update-fcm-token.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    userId: currentUser.userId,
                    fcmToken: token
                })
            });

            const result = await response.json();
            if (result.success) {
                console.log('FCM token saved to profile');
            }
        } catch (error) {
            console.error('Error saving FCM token:', error);
        }
    }

    setupForegroundListener() {
        onMessage(this.messaging, (payload) => {
            console.log('Foreground message received:', payload);
            
            // Show notification
            this.showNotification(payload.notification);
            
            // Handle data payload
            if (payload.data) {
                this.handleNotificationData(payload.data);
            }
        });
    }

    showNotification(notification) {
        const { title, body, icon } = notification;
        
        // Create custom notification UI
        const notificationElement = document.createElement('div');
        notificationElement.className = 'alert alert-info notification-popup position-fixed';
        notificationElement.style.cssText = `
            top: 20px; 
            right: 20px; 
            z-index: 9999; 
            min-width: 350px;
            border-left: 4px solid #007bff;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        `;
        
        notificationElement.innerHTML = `
            <div class="d-flex align-items-start">
                <i class="fas fa-bell text-primary me-3 mt-1"></i>
                <div class="flex-grow-1">
                    <h6 class="mb-1 fw-bold">${title}</h6>
                    <p class="mb-0 small">${body}</p>
                    <small class="text-muted">${new Date().toLocaleTimeString()}</small>
                </div>
                <button type="button" class="btn-close ms-2" onclick="this.parentElement.parentElement.remove()"></button>
            </div>
        `;

        document.body.appendChild(notificationElement);

        // Auto remove after 8 seconds
        setTimeout(() => {
            if (notificationElement.parentNode) {
                notificationElement.remove();
            }
        }, 8000);

        // Play notification sound
        this.playNotificationSound();
    }

    handleNotificationData(data) {
        // Handle different notification types
        switch (data.type) {
            case 'peak_hours_prediction':
                this.handlePeakHoursPrediction(data);
                break;
            case 'trip_alert':
                this.handleTripAlert(data);
                break;
            case 'capacity_alert':
                this.handleCapacityAlert(data);
                break;
            default:
                console.log('Unknown notification type:', data.type);
        }
    }

    handlePeakHoursPrediction(data) {
        // Update UI with peak hours information
        const peakHoursDisplay = document.getElementById('peakHoursDisplay');
        if (peakHoursDisplay) {
            peakHoursDisplay.innerHTML = `
                <div class="alert alert-warning">
                    <i class="fas fa-chart-line me-2"></i>
                    <strong>Peak Hours Prediction:</strong> ${data.prediction}
                </div>
            `;
        }
    }

    handleTripAlert(data) {
        // Handle trip-related alerts
        console.log('Trip alert received:', data);
    }

    handleCapacityAlert(data) {
        // Handle capacity alerts (FULL jeepney notifications)
        if (data.status === 'full') {
            this.showNotification({
                title: 'Jeepney Full',
                body: `Route ${data.route} jeepney is now full`,
                icon: '/assets/jeepney-icon.png'
            });
        }
    }

    playNotificationSound() {
        // Create and play notification sound
        const audio = new Audio('/assets/notification-sound.mp3');
        audio.volume = 0.3;
        audio.play().catch(error => {
            console.log('Could not play notification sound:', error);
        });
    }

    async sendNotification(title, body, data = {}) {
        try {
            const response = await fetch('/backend/api/send-notification.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    title,
                    body,
                    data,
                    userId: this.getCurrentUser()?.userId
                })
            });

            const result = await response.json();
            return result;
        } catch (error) {
            console.error('Error sending notification:', error);
            return { success: false, error: error.message };
        }
    }

    getCurrentUser() {
        const userStr = localStorage.getItem('jeepni_current_user');
        return userStr ? JSON.parse(userStr) : null;
    }
};

// Initialize FCM notifications when DOM is loaded
document.addEventListener('DOMContentLoaded', () => {
    window.fcmNotifications = new FCMNotifications();
});