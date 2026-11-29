const CACHE_NAME = 'edupro-pwa-v6';
const CORE_ASSETS = [
  './index.html',
  './curso.html',
  './herramientas.html',
  './estudiante/dashboard.html',
  './offline.html',
  './manifest.webmanifest',
  './css/styles.css',
  './css/homepage-refresh.css',
  './css/course-experience.css',
  './css/preloader.css',
  './css/features.css',
  './css/chem-tools.css',
  './css/student-engagement.css',
  './css/commerce.css',
  './css/app-extras.css',
  './css/student-features.css',
  './js/auth-api.js',
  './js/supabase-config.js',
  './js/courses-catalog.js',
  './js/student-engagement.js',
  './js/analytics.js',
  './js/wishlist.js',
  './js/forum.js',
  './js/affiliate-tracking.js',
  './js/cart-recovery.js',
  './js/coupon-promotions.js',
  './js/push-subscriptions.js',
  './js/site-features.js',
  './js/preloader.js',
  './js/main.js',
  './js/home-banner.js',
  './js/homepage-showcase.js',
  './js/chem-tools.js',
  './js/commerce.js',
  './js/app-extras.js',
  './js/pwa.js',
  './assets/data/chem-glossary.json',
  './assets/data/chem-learning.json',
  './assets/img/pwa-icon.svg',
  './assets/img/course-1.webp',
  './assets/img/course-2.webp',
  './assets/img/course-3.webp',
  './assets/img/course-4.webp',
  './assets/img/course-5.webp',
  './assets/img/course-6.webp'
];

const APP_SCOPE = self.registration.scope;

self.addEventListener('install', event => {
  event.waitUntil(
    caches.open(CACHE_NAME)
      .then(async cache => {
        await Promise.all(CORE_ASSETS.map(async path => {
          const url = new URL(path, APP_SCOPE);
          const response = await fetch(new Request(url, { cache: 'reload' }));
          if (!response.ok) throw new Error(`No se pudo precargar ${path}: HTTP ${response.status}`);
          await cache.put(url, response);
        }));
      })
      .then(() => self.skipWaiting())
  );
});

self.addEventListener('activate', event => {
  event.waitUntil(
    caches.keys()
      .then(keys => Promise.all(keys
        .filter(key => key.startsWith('edupro-pwa-') && key !== CACHE_NAME)
        .map(key => caches.delete(key))))
      .then(() => self.clients.claim())
  );
});

function isPrivateOrDynamic(url) {
  const path = url.pathname.toLowerCase();
  return path.includes('/api/')
    || path.includes('/admin/')
    || /\/(checkout|login|registro|forgot-password|reset-password)\.html$/.test(path);
}

self.addEventListener('fetch', event => {
  const request = event.request;
  if (request.method !== 'GET') return;

  const url = new URL(request.url);
  if (url.origin !== self.location.origin || isPrivateOrDynamic(url)) return;

  if (request.mode === 'navigate') {
    event.respondWith((async () => {
      const pageKey = new URL(url.pathname, APP_SCOPE);
      try {
        const response = await fetch(request);
        if (response.ok && response.headers.get('content-type')?.includes('text/html')) {
          const cache = await caches.open(CACHE_NAME);
          await cache.put(pageKey, response.clone());
        }
        return response;
      } catch (error) {
        const cached = await caches.match(pageKey);
        if (cached) return cached;
        const offlinePage = await caches.match(new URL('offline.html', APP_SCOPE));
        if (offlinePage) return offlinePage;
        throw error;
      }
    })());
    return;
  }

  event.respondWith((async () => {
    const cached = await caches.match(request);
    if (cached) return cached;
    const response = await fetch(request);
    if (response.ok && response.type === 'basic') {
      const cache = await caches.open(CACHE_NAME);
      await cache.put(request, response.clone());
    }
    return response;
  })());
});

self.addEventListener('notificationclick', event => {
  event.notification.close();
  const targetUrl = (event.notification.data && event.notification.data.url) || './estudiante/dashboard.html';
  event.waitUntil(
    self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(clientsList => {
      for (const client of clientsList) {
        if ('focus' in client) {
          client.navigate(targetUrl);
          return client.focus();
        }
      }
      if (self.clients.openWindow) return self.clients.openWindow(targetUrl);
    })
  );
});

self.addEventListener('push', event => {
  let payload = {};
  try {
    payload = event.data ? event.data.json() : {};
  } catch (error) {
    payload = { body: event.data ? event.data.text() : '' };
  }
  const title = typeof payload.title === 'string' ? payload.title.slice(0, 100) : 'EduPro Química';
  const body = typeof payload.body === 'string' ? payload.body.slice(0, 240) : 'Tienes una novedad de tus cursos.';
  const requestedUrl = typeof payload.url === 'string' ? payload.url : './estudiante/dashboard.html';
  const target = new URL(requestedUrl, APP_SCOPE);
  if (target.origin !== self.location.origin) target.href = new URL('./estudiante/dashboard.html', APP_SCOPE).href;
  event.waitUntil(self.registration.showNotification(title, {
    body,
    icon: new URL('./assets/img/pwa-icon.svg', APP_SCOPE).href,
    data: { url: target.href },
  }));
});
