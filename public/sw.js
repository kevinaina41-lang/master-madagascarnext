// public/sw.js
// Service Worker minimal pour permettre l'installation PWA

self.addEventListener('install', (event) => {
    self.skipWaiting();
});

self.addEventListener('activate', (event) => {
    event.waitUntil(clients.claim());
});

self.addEventListener('fetch', (event) => {
    // On laisse passer toutes les requêtes (pas de cache complexe pour l'instant)
    return;
});