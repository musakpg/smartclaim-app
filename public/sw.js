const DEFAULT_TARGET = '/dashboard';
const SHELL_CACHE = 'smartclaim-shell-v1';
const SHELL_ASSETS = [
    '/manifest.json',
    '/favicon.ico',
    '/apple-touch-icon.png',
    '/icons/icon-192x192.png',
    '/icons/icon-512x512.png',
    '/icons/icon-maskable-192x192.png',
    '/icons/icon-maskable-512x512.png',
];

self.addEventListener('install', event => {
    event.waitUntil((async () => {
        const cache = await caches.open(SHELL_CACHE);
        await Promise.allSettled(SHELL_ASSETS.map(async asset => {
            const response = await fetch(asset, { cache: 'reload' });
            if (response.ok) await cache.put(asset, response);
        }));
        await self.skipWaiting();
    })());
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const oldCaches = (await caches.keys()).filter(key => key.startsWith('smartclaim-shell-') && key !== SHELL_CACHE);
        await Promise.all(oldCaches.map(key => caches.delete(key)));
        await self.clients.claim();
    })());
});

// Always fetch Laravel page navigations from the network. Authenticated HTML is
// deliberately never cached, so a later user cannot see a stale prior session.
self.addEventListener('fetch', event => {
    const request = event.request;
    const requestUrl = new URL(request.url);

    if (request.method !== 'GET' || requestUrl.origin !== self.location.origin) {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(fetch(request).catch(() => new Response(
            'SmartClaim is temporarily offline. Reconnect and try again.',
            { status: 503, statusText: 'Service Unavailable', headers: { 'Content-Type': 'text/plain; charset=utf-8' } }
        )));
        return;
    }

    const path = requestUrl.pathname;
    const isShellAsset = SHELL_ASSETS.includes(path) || path.startsWith('/build/assets/');
    if (!isShellAsset || path.startsWith('/files/') || path.startsWith('/api/')) return;

    event.respondWith((async () => {
        const cache = await caches.open(SHELL_CACHE);
        try {
            const response = await fetch(request);
            if (response.ok && response.type === 'basic') await cache.put(request, response.clone());
            return response;
        } catch (error) {
            const cached = await cache.match(request);
            if (cached) return cached;
            throw error;
        }
    })());
});

self.addEventListener('push', event => {
    event.waitUntil((async () => {
        let payload = {};

        try {
            payload = event.data ? event.data.json() : {};
        } catch (_) {
            payload = { body: event.data ? event.data.text() : '' };
        }

        const title = payload.title || 'SmartClaim Notification';
        const requestedTarget = payload.url || (payload.data && payload.data.url) || DEFAULT_TARGET;
        let target = new URL(DEFAULT_TARGET, self.location.origin);

        try {
            const candidate = new URL(requestedTarget, self.location.origin);
            if (candidate.origin === self.location.origin) target = candidate;
        } catch (_) {
            // Keep the safe dashboard default for malformed notification links.
        }

        await self.registration.showNotification(title, {
            body: payload.body || payload.message || 'You have a new update.',
            icon: '/icons/icon-192x192.png',
            badge: '/icons/icon-192x192.png',
            data: { url: target.pathname + target.search + target.hash },
        });
    })().catch(() => {
        // Push delivery must not create an unhandled service-worker rejection.
    }));
});

self.addEventListener('notificationclick', event => {
    event.notification.close();

    event.waitUntil((async () => {
        const requestedTarget = event.notification.data && event.notification.data.url;
        let target = new URL(DEFAULT_TARGET, self.location.origin);

        try {
            const candidate = new URL(requestedTarget || DEFAULT_TARGET, self.location.origin);
            if (candidate.origin === self.location.origin) target = candidate;
        } catch (_) {
            // Keep the safe dashboard default for malformed notification links.
        }

        const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
        const existing = windows.find(client => new URL(client.url).origin === self.location.origin);

        if (existing) {
            if ('navigate' in existing) await existing.navigate(target.href);
            return existing.focus();
        }

        return self.clients.openWindow(target.href);
    })().catch(() => {
        // Ignore a closed browser window; the notification itself was handled.
    }));
});
