// NA Egypt Progressive Web App Service Worker v1.4.0
const CACHE_NAME = 'naegypt-v1.2-core';
// Renaming this one deletes the copies saved by earlier versions, which included signed-in pages
const RUNTIME_CACHE = 'naegypt-v1.4-runtime';
const OFFLINE_URL = '/offline.html';

const PRECACHE_ASSETS = [
  OFFLINE_URL,
  '/manifest.json',
  '/assets/images/icons/icon-192.png',
  '/assets/images/icons/icon-512.png',
  '/assets/images/icons/icon-maskable.png',
  '/assets/images/logo.png',
  '/assets/css/frontend.css',
  '/assets/css/rtl.css'
];

// Only what is listed here is ever saved for offline use. Everything else, above
// all signed-in pages and their data, must come from the server every time.
const PUBLIC_PAGES = new RegExp(
  '^(?:/(?:ar|en))?(?:/|' +
  '/(?:meetings|events|service-bodies/map|committees|contactus|app|literature|forpublic|questions|clean-time|speakers|privacy-policy|whatsapp-bot)|' +
  '/group/\\d+/meetings|/searches/city/\\d+/groups|' +
  '/events/\\d+(?:/\\d{4}-\\d{2}-\\d{2})?' +
  ')?$'
);

function isPublicData(url) {
  return url.pathname.endsWith('/web-calendar-events') ||
         url.pathname.endsWith('/api/service-bodies/map-data') ||
         url.pathname === '/api/v1/jft';
}

// A signed-in person's page shows their name and group contacts, and a login can end
// without a logout. So only pages the server marks as made for a visitor are kept.
// The daily reading comes from the API, which marks nothing and is the same for everyone.
function isVisitorCopy(response) {
  return response.status === 200 && !response.redirected &&
         (response.headers.get('X-Guest-Page') === '1' || new URL(response.url).pathname === '/api/v1/jft');
}

async function saveVisitorCopy(request, response) {
  if (!isVisitorCopy(response)) {
    // Signed in: fetch the same page as a visitor, without cookies, and keep that one
    response = await fetch(request.url, { credentials: 'omit' });
    if (!isVisitorCopy(response)) return;
  }
  const cache = await caches.open(RUNTIME_CACHE);
  await cache.put(request, response);
}

// Ask the server first and keep a copy; use the copy only when offline
function networkFirst(event) {
  return fetch(event.request)
    .then((networkResponse) => {
      if (networkResponse && networkResponse.status === 200) {
        event.waitUntil(saveVisitorCopy(event.request, networkResponse.clone()).catch(() => {}));
      }
      return networkResponse;
    });
}

// Install: Pre-cache static shell & offline page
self.addEventListener('install', (event) => {
  event.waitUntil(
    caches.open(CACHE_NAME).then((cache) => {
      return cache.addAll(PRECACHE_ASSETS).catch((err) => {
        console.warn('[SW] Pre-caching partial warning:', err);
      });
    })
  );
  self.skipWaiting();
});

// Activate: Purge obsolete caches
self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys().then((cacheNames) => {
      return Promise.all(
        cacheNames.map((name) => {
          if (name !== CACHE_NAME && name !== RUNTIME_CACHE) {
            return caches.delete(name);
          }
        })
      );
    }).then(() => self.clients.claim())
  );
});

// Fetch: Strategy dispatcher
self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);

  // Logging out clears every saved page too. The logout request itself is untouched.
  if (req.method === 'POST' && url.origin === self.location.origin && /^(?:\/(?:ar|en))?\/logout$/.test(url.pathname)) {
    event.waitUntil(caches.delete(RUNTIME_CACHE));
    return;
  }

  // Skip non-GET and cross-origin analytics/turnstile requests
  if (req.method !== 'GET') return;
  if (url.origin !== self.location.origin) return;

  // 1. Navigation requests (HTML pages) -> Network; only public pages are saved for offline
  if (req.mode === 'navigate') {
    event.respondWith(
      (PUBLIC_PAGES.test(url.pathname) ? networkFirst(event) : fetch(req))
        .catch(async () => {
          const cachedPage = await caches.match(req);
          if (cachedPage) return cachedPage;

          const offlinePage = await caches.match(OFFLINE_URL);
          return offlinePage || new Response('Offline', { status: 503, statusText: 'Offline' });
        })
    );
    return;
  }

  // 2. Static Assets (CSS, JS, Fonts, Images, Icons) -> Cache-First with Network Revalidation
  const isStatic = url.pathname.startsWith('/assets/') ||
                   url.pathname.startsWith('/fonts/') ||
                   url.pathname.startsWith('/build/') ||
                   url.pathname.endsWith('.png') ||
                   url.pathname.endsWith('.webp') ||
                   url.pathname.endsWith('.woff2') ||
                   url.pathname.endsWith('.css') ||
                   url.pathname.endsWith('.js');

  if (isStatic) {
    event.respondWith(
      caches.match(req).then((cachedResponse) => {
        if (cachedResponse) {
          // Revalidate in background
          fetch(req).then((networkResponse) => {
            if (networkResponse && networkResponse.status === 200) {
              caches.open(CACHE_NAME).then((cache) => cache.put(req, networkResponse));
            }
          }).catch(() => {});
          return cachedResponse;
        }

        return fetch(req).then((networkResponse) => {
          if (networkResponse && networkResponse.status === 200) {
            const clone = networkResponse.clone();
            caches.open(CACHE_NAME).then((cache) => cache.put(req, clone));
          }
          return networkResponse;
        });
      })
    );
    return;
  }

  // 3. Public data -> Network-First, so a list is never older than the last save.
  // Any other request is left to the browser and never saved.
  if (isPublicData(url)) {
    event.respondWith(
      networkFirst(event).catch(async () => (await caches.match(req)) || Response.error())
    );
  }
});
