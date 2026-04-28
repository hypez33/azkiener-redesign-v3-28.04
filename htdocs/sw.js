// Service Worker für Autozentrum Kiener
// Version: 1.0.0

const CACHE_VERSION = 'v2';
const CACHE_NAME = `azkiener-${CACHE_VERSION}`;

// Kritische Ressourcen die sofort gecacht werden sollen
const CRITICAL_ASSETS = [
  '/',
  '/index.html',
  '/fahrzeuge.html',
  '/kontakt.php',
  '/assets/css/tailwind.css',
  '/assets/css/style.css?v=11',
  '/assets/js/main.js?v=14',
  '/assets/js/vendor/gsap.min.js',
  '/assets/js/vendor/ScrollTrigger.min.js',
  '/assets/js/vendor/lenis.min.js',
  '/logoKLEINazkiener.png',
  '/favicon.ico'
];

// Installation - Kritische Assets cachen
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then((cache) => {
        return cache.addAll(CRITICAL_ASSETS);
      })
      .then(() => self.skipWaiting())
  );
});

// Aktivierung - Alte Caches löschen
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((cacheNames) => {
      return Promise.all(
        cacheNames.map((cacheName) => {
          if (cacheName !== CACHE_NAME) {
            return caches.delete(cacheName);
          }
        })
      );
    }).then(() => self.clients.claim())
  );
});

// Fetch - Verschiedene Strategien je nach Ressourcentyp
self.addEventListener('fetch', (event) => {
  const { request } = event;
  const url = new URL(request.url);

  // Nur GET-Requests cachen
  if (request.method !== 'GET') {
    return;
  }

  // Nur Same-Origin Requests behandeln.
  // Cross-Origin Requests (z.B. i.ibb.co, Google Maps) sollen direkt vom Browser geladen werden,
  // damit CSP-Regeln der Seite greifen und der SW keine Third-Party Requests blockiert.
  if (url.origin !== self.location.origin) {
    return;
  }

  // API-Anfragen: Network-First
  if (url.pathname === '/api/track.php' || url.pathname === '/api/pv.php') {
    event.respondWith(
      fetch(request).catch(() => {
        return new Response(JSON.stringify({ ok: false, error: 'blocked' }), {
          status: 204,
          headers: { 'Content-Type': 'application/json; charset=utf-8' }
        });
      })
    );
    return;
  }

  if (url.pathname.startsWith('/api/')) {
    event.respondWith(networkFirst(request));
    return;
  }

  // HTML-Seiten: Network-First (mit schnellem Fallback)
  if (request.headers.get('accept')?.includes('text/html')) {
    event.respondWith(networkFirst(request, 2000)); // 2s Timeout
    return;
  }

  // CSS, JS, Bilder: Cache-First
  if (
    request.url.endsWith('.css') ||
    request.url.endsWith('.js') ||
    request.url.match(/\.(jpg|jpeg|png|gif|svg|webp|ico)$/i)
  ) {
    event.respondWith(cacheFirst(request));
    return;
  }

  // Standard: Network-First
  event.respondWith(networkFirst(request));
});

// Cache-First Strategie
async function cacheFirst(request) {
  const cache = await caches.open(CACHE_NAME);
  const cached = await cache.match(request);

  if (cached) {
    return cached;
  }

  try {
    const response = await fetch(request);
    if (response.ok) {
      cache.put(request, response.clone());
    }
    return response;
  } catch (error) {
    console.error('[SW] Fetch failed:', error);
    throw error;
  }
}

// Network-First Strategie (mit optionalem Timeout)
async function networkFirst(request, timeout = 5000) {
  const cache = await caches.open(CACHE_NAME);

  try {
    const controller = new AbortController();
    const timeoutId = setTimeout(() => controller.abort(), timeout);

    const response = await fetch(request, {
      signal: controller.signal
    });

    clearTimeout(timeoutId);

    if (response.ok) {
      cache.put(request, response.clone());
    }
    return response;
  } catch (error) {
    const cached = await cache.match(request);

    if (cached) {
      return cached;
    }

    // Offline-Fallback für HTML-Seiten
    if (request.headers.get('accept')?.includes('text/html')) {
      return new Response(
        `<!DOCTYPE html>
        <html lang="de">
        <head>
          <meta charset="utf-8">
          <meta name="viewport" content="width=device-width, initial-scale=1">
          <title>Offline - Autozentrum Kiener</title>
          <style>
            body {
              font-family: system-ui, -apple-system, sans-serif;
              display: flex;
              align-items: center;
              justify-content: center;
              min-height: 100vh;
              margin: 0;
              background: linear-gradient(135deg, #1f2937 0%, #374151 100%);
              color: white;
              text-align: center;
              padding: 1rem;
            }
            .container {
              max-width: 500px;
            }
            h1 {
              font-size: 2rem;
              margin-bottom: 1rem;
              color: #ed804d;
            }
            p {
              font-size: 1.1rem;
              line-height: 1.6;
              margin-bottom: 1.5rem;
            }
            button {
              background: #ed804d;
              color: white;
              border: none;
              padding: 0.75rem 1.5rem;
              border-radius: 0.5rem;
              font-size: 1rem;
              cursor: pointer;
              transition: background 0.3s;
            }
            button:hover {
              background: #ff9d6d;
            }
          </style>
        </head>
        <body>
          <div class="container">
            <h1>🚗 Offline</h1>
            <p>Sie sind derzeit offline. Bitte überprüfen Sie Ihre Internetverbindung.</p>
            <button onclick="window.location.reload()">Erneut versuchen</button>
          </div>
        </body>
        </html>`,
        {
          headers: { 'Content-Type': 'text/html; charset=utf-8' }
        }
      );
    }

    throw error;
  }
}

// Background Sync für offline Formular-Submissions
self.addEventListener('sync', (event) => {
  if (event.tag === 'sync-contact-form') {
    event.waitUntil(syncContactForm());
  }
});

async function syncContactForm() {
  // Implementierung für Background-Sync von Kontaktformularen
}
