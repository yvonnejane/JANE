/**
 * Service Worker for Yvonne Auto Parts PWA
 * Provides offline functionality and caching
 */

const CACHE_NAME = 'yvonne-auto-v1';
const OFFLINE_URL = '/offline.html';

// Core assets to cache
const CORE_ASSETS = [
    '/',
    '/index.html',
    '/login.php',
    '/dashboard.php',
    '/inventory.php',
    '/sell.php',
    '/style.css',
    '/api/config.php',
    '/api/auth.php',
    '/api/inventory.php',
    '/manifest.json',
    '/icons/icon-192x192.png',
    '/icons/icon-512x512.png'
];

// Install event - cache core assets
self.addEventListener('install', event => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(cache => {
                console.log('Caching core assets');
                return cache.addAll(CORE_ASSETS);
            })
            .then(() => self.skipWaiting())
            .catch(error => {
                console.error('Failed to cache core assets:', error);
            })
    );
});

// Activate event - clean up old caches
self.addEventListener('activate', event => {
    event.waitUntil(
        caches.keys().then(cacheNames => {
            return Promise.all(
                cacheNames.map(cacheName => {
                    if (cacheName !== CACHE_NAME) {
                        console.log('Deleting old cache:', cacheName);
                        return caches.delete(cacheName);
                    }
                })
            );
        }).then(() => self.clients.claim())
    );
});

// Fetch event - network first for API, cache first for static assets
self.addEventListener('fetch', event => {
    const request = event.request;
    const url = new URL(request.url);
    
    // Skip non-GET requests
    if (request.method !== 'GET') {
        return;
    }
    
    // API requests - network first
    if (url.pathname.includes('/api/')) {
        event.respondWith(
            fetch(request)
                .then(response => {
                    // Clone response for caching
                    if (response.ok) {
                        const responseClone = response.clone();
                        caches.open(CACHE_NAME).then(cache => {
                            cache.put(request, responseClone);
                        });
                    }
                    return response;
                })
                .catch(() => {
                    // Network failed, try cache
                    return caches.match(request)
                        .then(response => {
                            if (response) {
                                return response;
                            }
                            // Return offline response for API
                            return new Response(
                                JSON.stringify({ 
                                    error: 'Offline', 
                                    message: 'Cannot connect to server' 
                                }),
                                {
                                    status: 503,
                                    headers: { 'Content-Type': 'application/json' }
                                }
                            );
                        });
                })
        );
        return;
    }
    
    // Navigation requests - network first
    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request)
                .then(response => {
                    // Update cache
                    const responseClone = response.clone();
                    caches.open(CACHE_NAME).then(cache => {
                        cache.put(request, responseClone);
                    });
                    return response;
                })
                .catch(() => {
                    return caches.match(request)
                        .then(response => response || caches.match(OFFLINE_URL));
                })
        );
        return;
    }
    
    // Static assets - cache first
    event.respondWith(
        caches.match(request)
            .then(response => {
                if (response) {
                    return response;
                }
                
                return fetch(request)
                    .then(response => {
                        // Don't cache non-successful responses
                        if (!response || response.status !== 200) {
                            return response;
                        }
                        
                        // Clone and cache
                        const responseClone = response.clone();
                        caches.open(CACHE_NAME).then(cache => {
                            cache.put(request, responseClone);
                        });
                        
                        return response;
                    })
                    .catch(() => {
                        // Return fallback for images
                        if (request.destination === 'image') {
                            return caches.match('/icons/icon-192x192.png');
                        }
                    });
            })
    );
});

// Background sync for offline data
self.addEventListener('sync', event => {
    if (event.tag === 'sync-inventory') {
        event.waitUntil(syncOfflineData());
    }
});

// Push notifications
self.addEventListener('push', event => {
    const data = event.data.json();
    
    const options = {
        body: data.body,
        icon: '/icons/icon-192x192.png',
        badge: '/icons/icon-192x192.png',
        vibrate: [100, 50, 100],
        data: {
            url: data.url || '/'
        }
    };
    
    event.waitUntil(
        self.registration.showNotification(data.title, options)
    );
});

// Notification click
self.addEventListener('notificationclick', event => {
    event.notification.close();
    
    event.waitUntil(
        clients.matchAll({ type: 'window' }).then(clientList => {
            for (const client of clientList) {
                if (client.url === '/' && 'focus' in client) {
                    return client.focus();
                }
            }
            if (clients.openWindow) {
                return clients.openWindow(event.notification.data.url || '/');
            }
        })
    );
});

// Periodic sync for inventory updates
self.addEventListener('periodicsync', event => {
    if (event.tag === 'update-inventory') {
        event.waitUntil(updateInventoryCache());
    }
});

// Helper functions
async function syncOfflineData() {
    // Sync offline changes when back online
    console.log('Syncing offline data...');
    // Implementation would sync pending transactions
}

async function updateInventoryCache() {
    // Update cached inventory data
    console.log('Updating inventory cache...');
    
    try {
        const response = await fetch('/api/inventory');
        if (response.ok) {
            const cache = await caches.open(CACHE_NAME);
            await cache.put('/api/inventory', response.clone());
        }
    } catch (error) {
        console.error('Failed to update inventory cache:', error);
    }
}