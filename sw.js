const CACHE_NAME = 'aquest-shell-v2';
const SHELL_ASSETS = [
  './assets/css/pico.min.css',
  './assets/css/app.css',
  './assets/js/qr-scanner.js',
  './assets/js/puzzle-engine.js',
  './assets/js/audio-player.js',
  './assets/js/selfie-studio.js',
  './assets/js/app.js',
  './assets/js/vendor/html5-qrcode.min.js',
  './assets/js/vendor/qrcode.min.js',
  './assets/overlays/quest-frame.png',
  './assets/icons/icon-192.png',
  './assets/icons/icon.svg',
  './manifest.json',
];

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => cache.addAll(SHELL_ASSETS))
      .then(() => self.skipWaiting())
      .catch(() => self.skipWaiting())
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((keys) =>
      Promise.all(keys.filter((k) => k !== CACHE_NAME).map((k) => caches.delete(k)))
    ).then(() => self.clients.claim())
  );
});

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;

  const url = new URL(req.url);
  // Never cache API calls or dynamic uploads
  if (url.pathname.includes('/api/') || url.pathname.includes('/uploads/') || url.pathname.includes('/admin/')) {
    return;
  }

  // Static app-shell assets: Cache-first with background refresh
  if (url.pathname.includes('/assets/') || url.pathname.endsWith('manifest.json')) {
    event.respondWith(
      caches.match(req).then((cached) => {
        const networkFetch = fetch(req).then((res) => {
          if (res && res.ok) {
            const copy = res.clone();
            caches.open(CACHE_NAME).then((c) => c.put(req, copy));
          }
          return res;
        }).catch(() => cached);
        return cached || networkFetch;
      })
    );
    return;
  }

  // Navigation / index.php: Network-first with cache fallback
  if (req.mode === 'navigate') {
    event.respondWith(
      fetch(req).catch(() => caches.match('./'))
    );
  }
});
