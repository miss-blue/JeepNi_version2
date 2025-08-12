/**
 * JeepNi Notification System
 * Handles push notifications, capacity alerts, and real-time updates
 */

class NotificationSystem {
    constructor() {
        this.auth = window.jeepniAuth;
        this.apiBase = '/backend/api/notification-system.php';
        this.notifications = [];
        this.isInitialized = false;
        this.pollingInterval = null;
        
        this.initializeNotifications();
    }

    async initializeNotifications() {
        if (!this.auth.isAuthenticated()) {
            console.log('User not authenticated, skipping notification init');
            return;
        }

        try {
            // Initialize FCM if available
            await this.initializeFCM();

            // Request notification permission
            if ('Notification' in window) {
                const permission = await Notification.requestPermission();
                console.log('Notification permission:', permission);
            }

            // Load existing notifications
            await this.loadNotifications();

            // Start polling for new notifications
            this.startPolling();

            this.isInitialized = true;
            console.log('Notification system initialized');

        } catch (error) {
            console.error('Failed to initialize notifications:', error);
        }
    }

    async initializeFCM() {
        try {
            // Register service worker
            if ('serviceWorker' in navigator) {
                const registration = await navigator.serviceWorker.register('/firebase-messaging-sw.js');
                console.log('Service worker registered:', registration);

                // Initialize Firebase messaging if config is available
                if (window.firebase && window.firebase.messaging) {
                    const messaging = window.firebase.messaging();
                    
                    // Get FCM token (VAPID key will be configured when available)
                    const token = await messaging.getToken();
                    
                    if (token) {
                        console.log('FCM token:', token);
                        await this.saveFCMToken(token);
                        
                        // Listen for token refresh
                        messaging.onTokenRefresh(async () => {
                            const refreshedToken = await messaging.getToken();
                            await this.saveFCMToken(refreshedToken);
                        });
                        
                        // Handle foreground messages
                        messaging.onMessage((payload) => {
                            this.handleForegroundMessage(payload);
                        });
                    }
                }
            }
        } catch (error) {
            console.log('FCM not available or not configured:', error.message);
        }
    }

    async saveFCMToken(token) {
        try {
            // Save token to server for sending notifications
            await this.auth.authenticatedFetch('/backend/api/fcm-token.php', {
                method: 'POST',
                body: JSON.stringify({ fcm_token: token })
            });
        } catch (error) {
            console.error('Failed to save FCM token:', error);
        }
    }

    handleForegroundMessage(payload) {
        console.log('Foreground message received:', payload);
        
        // Show in-app notification for foreground messages
        this.showLocalNotification(
            payload.notification?.title || 'JeepNi Update',
            payload.notification?.body || 'New notification',
            { 
                type: payload.data?.type || 'info',
                data: payload.data 
            }
        );
    }

    async loadNotifications(limit = 20, offset = 0) {
        try {
            const response = await this.auth.authenticatedFetch(
                `${this.apiBase}?action=get_notifications&limit=${limit}&offset=${offset}`
            );

            const result = await response.json();
            if (result.success) {
                this.notifications = result.notifications;
                this.updateNotificationUI();
                return result.notifications;
            } else {
                throw new Error(result.error);
            }
        } catch (error) {
            console.error('Failed to load notifications:', error);
            return [];
        }
    }

    async markAsRead(notificationId) {
        try {
            const response = await this.auth.authenticatedFetch(
                `${this.apiBase}?action=mark_read`,
                {
                    method: 'POST',
                    body: JSON.stringify({ notification_id: notificationId })
                }
            );

            const result = await response.json();
            if (result.success) {
                // Update local notification status
                const notification = this.notifications.find(n => n.id === notificationId);
                if (notification) {
                    notification.is_read = true;
                }
                this.updateNotificationUI();
            }

            return result;
        } catch (error) {
            console.error('Failed to mark notification as read:', error);
            throw error;
        }
    }

    async sendCapacityAlert(status, passengerCount, location = '') {
        if (!this.auth.hasRole('driver')) {
            throw new Error('Only drivers can send capacity alerts');
        }

        try {
            const alertData = {
                status: status, // 'full', 'almost_full', 'available'
                passenger_count: passengerCount,
                location: location
            };

            const response = await this.auth.authenticatedFetch(
                `${this.apiBase}?action=capacity_alert`,
                {
                    method: 'POST',
                    body: JSON.stringify(alertData)
                }
            );

            const result = await response.json();
            if (result.success) {
                this.showLocalNotification(
                    'Capacity Alert Sent',
                    `Alert sent to passengers about ${status} status`
                );
            }

            return result;
        } catch (error) {
            console.error('Failed to send capacity alert:', error);
            throw error;
        }
    }

    async sendCustomNotification(title, message, targetRole = 'passenger', targetUserId = null, data = {}) {
        if (!this.auth.hasRole('admin') && !this.auth.hasRole('driver')) {
            throw new Error('Unauthorized to send notifications');
        }

        try {
            const notificationData = {
                type: 'custom',
                title: title,
                message: message,
                target_role: targetRole,
                target_user_id: targetUserId,
                data: data
            };

            const response = await this.auth.authenticatedFetch(
                `${this.apiBase}?action=send_notification`,
                {
                    method: 'POST',
                    body: JSON.stringify(notificationData)
                }
            );

            return await response.json();
        } catch (error) {
            console.error('Failed to send custom notification:', error);
            throw error;
        }
    }

    showLocalNotification(title, message, options = {}) {
        // Show browser notification if permission granted
        if ('Notification' in window && Notification.permission === 'granted') {
            const notification = new Notification(title, {
                body: message,
                icon: '/assets/images/jeepni-icon.png',
                badge: '/assets/images/jeepni-badge.png',
                tag: options.tag || 'jeepni-notification',
                requireInteraction: options.persistent || false,
                ...options
            });

            notification.onclick = function() {
                window.focus();
                this.close();
                if (options.onClick) {
                    options.onClick();
                }
            };

            // Auto-close after 5 seconds unless persistent
            if (!options.persistent) {
                setTimeout(() => notification.close(), 5000);
            }
        }

        // Also show in-app notification
        this.showInAppNotification(title, message, options.type || 'info');
    }

    showInAppNotification(title, message, type = 'info') {
        // Create notification element
        const notificationElement = document.createElement('div');
        notificationElement.className = `alert alert-${type} alert-dismissible fade show notification-toast`;
        notificationElement.style.cssText = `
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            max-width: 350px;
            box-shadow: 0 4px 8px rgba(0,0,0,0.1);
        `;

        notificationElement.innerHTML = `
            <div class="d-flex align-items-start">
                <div class="me-2">
                    <i class="fas ${this.getIconForType(type)}"></i>
                </div>
                <div class="flex-grow-1">
                    <strong>${title}</strong>
                    <div class="small">${message}</div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        `;

        document.body.appendChild(notificationElement);

        // Auto-remove after 5 seconds
        setTimeout(() => {
            if (notificationElement.parentNode) {
                notificationElement.remove();
            }
        }, 5000);
    }

    getIconForType(type) {
        const icons = {
            'success': 'fa-check-circle',
            'info': 'fa-info-circle',
            'warning': 'fa-exclamation-triangle',
            'danger': 'fa-exclamation-circle',
            'capacity': 'fa-users',
            'prediction': 'fa-chart-line'
        };
        return icons[type] || 'fa-bell';
    }

    updateNotificationUI() {
        // Update notification badge
        const unreadCount = this.notifications.filter(n => !n.is_read).length;
        const badges = document.querySelectorAll('.notification-badge');
        badges.forEach(badge => {
            badge.textContent = unreadCount;
            badge.style.display = unreadCount > 0 ? 'inline' : 'none';
        });

        // Update notification dropdown/list
        const container = document.getElementById('notificationContainer');
        if (container) {
            this.renderNotificationList(container);
        }

        // Trigger notification count update event
        window.dispatchEvent(new CustomEvent('notificationCountUpdated', {
            detail: { unreadCount, totalCount: this.notifications.length }
        }));
    }

    renderNotificationList(container) {
        if (this.notifications.length === 0) {
            container.innerHTML = `
                <div class="text-center p-3 text-muted">
                    <i class="fas fa-bell-slash fa-2x mb-2"></i>
                    <p>No notifications yet</p>
                </div>
            `;
            return;
        }

        const notificationsHtml = this.notifications.map(notification => `
            <div class="notification-item ${notification.is_read ? 'read' : 'unread'}" data-id="${notification.id}">
                <div class="d-flex align-items-start p-3 border-bottom">
                    <div class="me-2">
                        <i class="fas ${this.getIconForType(notification.type)} text-primary"></i>
                    </div>
                    <div class="flex-grow-1">
                        <h6 class="mb-1">${notification.title}</h6>
                        <p class="mb-1 small text-muted">${notification.message}</p>
                        <small class="text-muted">${this.formatTime(notification.sent_at)}</small>
                    </div>
                    ${!notification.is_read ? `
                        <button class="btn btn-sm btn-outline-primary mark-read-btn" data-id="${notification.id}">
                            <i class="fas fa-check"></i>
                        </button>
                    ` : ''}
                </div>
            </div>
        `).join('');

        container.innerHTML = notificationsHtml;

        // Add click handlers for mark as read buttons
        container.querySelectorAll('.mark-read-btn').forEach(btn => {
            btn.addEventListener('click', async (e) => {
                e.stopPropagation();
                const notificationId = btn.dataset.id;
                await this.markAsRead(notificationId);
            });
        });
    }

    formatTime(timestamp) {
        const date = new Date(timestamp);
        const now = new Date();
        const diffMinutes = Math.floor((now - date) / (1000 * 60));

        if (diffMinutes < 1) return 'Just now';
        if (diffMinutes < 60) return `${diffMinutes}m ago`;
        if (diffMinutes < 1440) return `${Math.floor(diffMinutes / 60)}h ago`;
        return date.toLocaleDateString();
    }

    startPolling(intervalMs = 30000) {
        if (this.pollingInterval) {
            clearInterval(this.pollingInterval);
        }

        this.pollingInterval = setInterval(async () => {
            if (this.auth.isAuthenticated()) {
                const oldCount = this.notifications.filter(n => !n.is_read).length;
                await this.loadNotifications();
                const newCount = this.notifications.filter(n => !n.is_read).length;

                // Show notification if new unread notifications
                if (newCount > oldCount) {
                    this.showLocalNotification(
                        'New Notification',
                        `You have ${newCount} unread notifications`,
                        { type: 'info' }
                    );
                }
            }
        }, intervalMs);
    }

    stopPolling() {
        if (this.pollingInterval) {
            clearInterval(this.pollingInterval);
            this.pollingInterval = null;
        }
    }

    // Capacity management helpers for drivers
    async updateCapacity(passengerCount, maxCapacity = 16) {
        if (!this.auth.hasRole('driver')) {
            return;
        }

        const percentage = (passengerCount / maxCapacity) * 100;
        let status = 'available';
        let shouldAlert = false;

        if (percentage >= 100) {
            status = 'full';
            shouldAlert = true;
        } else if (percentage >= 80) {
            status = 'almost_full';
            shouldAlert = true;
        }

        if (shouldAlert) {
            await this.sendCapacityAlert(status, passengerCount);
        }

        // Update UI
        this.updateCapacityDisplay(passengerCount, maxCapacity, status);

        return { status, percentage };
    }

    updateCapacityDisplay(current, max, status) {
        const elements = document.querySelectorAll('.capacity-display');
        elements.forEach(element => {
            const percentage = (current / max) * 100;
            
            element.innerHTML = `
                <div class="d-flex justify-content-between align-items-center">
                    <span>Passengers: ${current}/${max}</span>
                    <span class="badge bg-${this.getCapacityColor(status)}">${status.replace('_', ' ').toUpperCase()}</span>
                </div>
                <div class="progress mt-1">
                    <div class="progress-bar bg-${this.getCapacityColor(status)}" 
                         role="progressbar" 
                         style="width: ${percentage}%" 
                         aria-valuenow="${percentage}" 
                         aria-valuemin="0" 
                         aria-valuemax="100">
                    </div>
                </div>
            `;
        });
    }

    getCapacityColor(status) {
        const colors = {
            'available': 'success',
            'almost_full': 'warning',
            'full': 'danger'
        };
        return colors[status] || 'secondary';
    }

    // Clean up when user logs out
    cleanup() {
        this.stopPolling();
        this.notifications = [];
        this.isInitialized = false;
    }
}

// Global notification system instance
window.notificationSystem = new NotificationSystem();

// Listen for auth state changes
window.addEventListener('authStateChanged', function(event) {
    if (event.detail.authenticated) {
        window.notificationSystem.initializeNotifications();
    } else {
        window.notificationSystem.cleanup();
    }
});

console.log('JeepNi Notification System loaded');