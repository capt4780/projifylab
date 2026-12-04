'use strict';

const cacheName = policy.prefix + policy.cache;
const assets = new Set(policy.paths.filter(path => new URL(path).origin === self.location.origin));

self.addEventListener('install', event => {
    event.waitUntil(self.skipWaiting());
});

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        const names = await caches.keys();
        await Promise.all(names.filter(name => name.startsWith(policy.prefix) && name !== cacheName).map(name => caches.delete(name)));
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', event => {
    const request = event.request;
    if (request.method !== 'GET' || !assets.has(request.url)) return;
    event.respondWith((async () => {
        const publicRequest = new Request(request.url, { credentials: 'omit' });
        const cache = await caches.open(cacheName);
        try {
            const response = await fetch(publicRequest);
            if (response.ok && !response.redirected && response.headers.get('Content-Type')?.startsWith('image/png')) {
                await cache.put(publicRequest, response.clone()).catch(() => {});
            }
            return response;
        } catch (error) {
            const saved = await cache.match(publicRequest);
            if (saved) return saved;
            throw error;
        }
    })());
});
