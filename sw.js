// Copia dell'app per l'uso senza rete. Generato da tools/build.sh: non modificare sw.js a mano.
const VERSIONE = '04497fb8a3a2';
const CACHE = 'bussola-' + VERSIONE;
const FILE = [
    "./",
    "vendor/app.css",
    "vendor/manifest.webmanifest",
    "vendor/leaflet/leaflet.js",
    "vendor/leaflet/leaflet.css",
    "vendor/fonts/fraunces.woff2",
    "vendor/fonts/ibm-plex-mono-400.woff2",
    "vendor/fonts/ibm-plex-mono-500.woff2",
    "vendor/fonts/ibm-plex-mono-600.woff2",
    "vendor/fonts/inter-400.woff2",
    "vendor/fonts/inter-500.woff2",
    "vendor/fonts/inter-600.woff2",
    "vendor/fonts/inter-700.woff2",
    "vendor/icone/apple-touch-icon.png",
    "vendor/icone/favicon.png",
    "vendor/icone/icona-192.png",
    "vendor/icone/icona-512.png",
    "vendor/icone/icona-maskable.png",
    "maps/banco.webp",
    "maps/monte-baldo.webp",
    "maps/monte-cusna.webp",
    "maps/sentieri-baldo.json",
    "maps/sentieri-cusna.json"
];

self.addEventListener('install', e => {
    // la nuova versione si scarica tutta; diventa attiva quando l'utente preme "Ricarica"
    e.waitUntil(caches.open(CACHE).then(c => c.addAll(FILE.map(f => new Request(f, { cache: 'reload' })))));
});
self.addEventListener('message', e => { if (e.data === 'attiva') self.skipWaiting(); });
self.addEventListener('activate', e => {
    e.waitUntil(caches.keys().then(ks => Promise.all(ks.filter(k => k.startsWith('bussola-') && k !== CACHE).map(k => caches.delete(k))))
        .then(() => self.clients.claim()));
});
self.addEventListener('fetch', e => {
    const req = e.request;
    if (req.method !== 'GET') return;
    const url = new URL(req.url);
    if (url.origin !== location.origin) return;                // carte, sentieri e ricerca vanno sempre in rete
    if (req.mode === 'navigate') {
        // la pagina dell'app (anche con ?zona=…) viene dalla copia salvata
        e.respondWith(caches.match('./', { cacheName: CACHE }).then(r => r || fetch(req)));
        return;
    }
    e.respondWith(caches.match(req, { cacheName: CACHE, ignoreSearch: true }).then(r => r || fetch(req)));
});
