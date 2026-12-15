// Version 1.0
// Service Worker für die installierbare Web-App. Lädt alles aus dem Netz, speichert nichts,
// damit Spielstände und Räume immer aktuell sind. Die Datei ist nur nötig, damit der Browser die App installieren lässt.
self.addEventListener('install', function (event) {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(self.clients.claim());
});

self.addEventListener('fetch', function (event) {
    event.respondWith(fetch(event.request));
});
