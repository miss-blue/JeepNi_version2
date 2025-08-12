/**
 * JeepNi Firebase Messaging Service Worker
 * Handles background push notifications
 */

// Import Firebase scripts
importScripts('https://www.gstatic.com/firebasejs/10.7.1/firebase-app-compat.js');
importScripts('https://www.gstatic.com/firebasejs/10.7.1/firebase-messaging-compat.js');

// Initialize Firebase in service worker
const firebaseConfig = {
  apiKey: "AIzaSyBvOiMvK6qJqG_-9Jl4v3Zw8X4Y1A2B3C", // Will be replaced with actual key
  authDomain: "jeepni-6b6fb.firebaseapp.com", 
  databaseURL: "https://jeepni-6b6fb-default-rtdb.firebaseio.com",
  projectId: "jeepni-6b6fb",
  storageBucket: "jeepni-6b6fb.firebasestorage.app",
  messagingSenderId: "110459103900478449203",
  appId: "1:110459103900478449203:web:abcdef123456" // Will be replaced with actual app ID
};

firebase.initializeApp(firebaseConfig);

// Get messaging instance
const messaging = firebase.messaging();

// Handle background messages
messaging.onBackgroundMessage((payload) => {
  console.log('Received background message:', payload);

  const notificationTitle = payload.notification?.title || 'JeepNi Update';
  const notificationOptions = {
    body: payload.notification?.body || 'New notification from JeepNi',
    icon: '/assets/images/jeepni-icon.png',
    badge: '/assets/images/jeepni-badge.png',
    tag: payload.data?.type || 'jeepni-notification',
    data: payload.data || {},
    requireInteraction: payload.data?.persistent === 'true',
    actions: getNotificationActions(payload.data?.type)
  };

  // Show notification
  return self.registration.showNotification(notificationTitle, notificationOptions);
});

// Handle notification clicks
self.addEventListener('notificationclick', (event) => {
  console.log('Notification clicked:', event);
  
  event.notification.close();

  const data = event.notification.data || {};
  const action = event.action;
  
  // Determine URL based on notification type and action
  let targetUrl = '/';
  
  if (data.type === 'capacity_alert') {
    targetUrl = '/secure-passenger-dashboard.html';
  } else if (data.type === 'prediction_alert') {
    targetUrl = '/secure-driver-dashboard.html';
  } else if (data.type === 'trip_update') {
    targetUrl = data.user_role === 'driver' ? '/secure-driver-dashboard.html' : '/secure-passenger-dashboard.html';
  }

  // Handle action buttons
  if (action === 'view_details') {
    targetUrl += '#notifications';
  } else if (action === 'find_jeepney') {
    targetUrl = '/secure-passenger-dashboard.html#nearby';
  }

  // Focus or open window
  event.waitUntil(
    clients.matchAll({ type: 'window', includeUncontrolled: true })
      .then((clientList) => {
        // Check if app is already open
        for (const client of clientList) {
          if (client.url.includes(self.location.origin)) {
            client.focus();
            client.postMessage({
              type: 'notification_clicked',
              data: data,
              action: action
            });
            return;
          }
        }
        
        // Open new window if app is not open
        return clients.openWindow(targetUrl);
      })
  );
});

// Handle notification close
self.addEventListener('notificationclose', (event) => {
  console.log('Notification closed:', event.notification.data);
  
  // Track notification dismissal analytics here if needed
});

// Get appropriate notification actions based on type
function getNotificationActions(type) {
  switch (type) {
    case 'capacity_alert':
      return [
        {
          action: 'find_jeepney',
          title: 'Find Another',
          icon: '/assets/images/search-icon.png'
        },
        {
          action: 'view_details',
          title: 'View Details',
          icon: '/assets/images/info-icon.png'
        }
      ];
    
    case 'prediction_alert':
      return [
        {
          action: 'view_details',
          title: 'View Prediction',
          icon: '/assets/images/chart-icon.png'
        }
      ];
      
    case 'trip_update':
      return [
        {
          action: 'view_details',
          title: 'View Trip',
          icon: '/assets/images/trip-icon.png'
        }
      ];
      
    default:
      return [
        {
          action: 'view_details',
          title: 'View Details',
          icon: '/assets/images/info-icon.png'
        }
      ];
  }
}

// Handle service worker installation
self.addEventListener('install', (event) => {
  console.log('JeepNi messaging service worker installed');
  self.skipWaiting();
});

// Handle service worker activation
self.addEventListener('activate', (event) => {
  console.log('JeepNi messaging service worker activated');
  event.waitUntil(self.clients.claim());
});

// Handle push events (fallback for older browsers)
self.addEventListener('push', (event) => {
  if (event.data) {
    const data = event.data.json();
    console.log('Push event received:', data);
    
    const title = data.notification?.title || 'JeepNi';
    const options = {
      body: data.notification?.body || 'New update available',
      icon: '/assets/images/jeepni-icon.png',
      badge: '/assets/images/jeepni-badge.png',
      data: data.data || {}
    };
    
    event.waitUntil(
      self.registration.showNotification(title, options)
    );
  }
});

console.log('JeepNi Firebase Messaging Service Worker loaded');