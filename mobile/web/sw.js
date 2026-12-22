// Keeps the app's own files so the web till can be reloaded without a connection (ADR-035).
// Network first: an online browser always gets the current build; the copy is only used when the network fails.
// Only static files are kept, never API answers — the sales queue and catalog live in IndexedDB.
const CACHE = 'shopflow-app-v1';
const ASSET_HOSTS = ['www.gstatic.com', 'fonts.gstatic.com']; // CanvasKit and the default font
const SHELL = new URL('./', self.registration.scope).href;

function isAppFile(url) {
  if (ASSET_HOSTS.includes(url.hostname)) return true;
  if (url.origin !== self.location.origin) return false;
  // In case the API or Reverb is ever served from the same origin as the app.
  return !/^\/(api|app|apps|broadcasting|storage)(\/|$)/.test(url.pathname);
}

async function fromNetwork(request, key) {
  // 'no-cache' revalidates with the server, so long-lived HTTP caching cannot keep an old build alive.
  const response = await fetch(request, { cache: 'no-cache' });
  if (response.ok) {
    const cache = await caches.open(CACHE);
    await cache.put(key, response.clone());
  }
  return response;
}

self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', (event) => {
  event.waitUntil((async () => {
    const old = (await caches.keys()).filter((k) => k.startsWith('shopflow-app-') && k !== CACHE);
    await Promise.all(old.map((k) => caches.delete(k)));
    await self.clients.claim();
  })());
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  if (request.method !== 'GET' || !isAppFile(new URL(request.url))) return;
  const key = request.mode === 'navigate' ? SHELL : request.url;
  event.respondWith(fromNetwork(request, key).catch(async (error) => {
    const cached = await caches.match(key);
    if (cached) return cached;
    throw error;
  }));
});

// The first visit loads its files before this worker is in charge: the page sends their addresses to be kept.
self.addEventListener('message', (event) => {
  if (event.data?.type !== 'keep') return;
  event.waitUntil((async () => {
    const cache = await caches.open(CACHE);
    await Promise.all([SHELL, ...event.data.urls].map(async (address) => {
      const url = new URL(address);
      if (!isAppFile(url) || (await cache.match(address))) return;
      try {
        await fromNetwork(address, address);
      } catch (_) {
        // Offline or refused: it will be kept the next time it is loaded.
      }
    }));
  })());
});
