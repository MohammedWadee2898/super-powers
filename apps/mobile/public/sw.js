/*
 * The web app's service worker: the app opens without a network (its page and
 * its own files), and nothing else is kept. API answers, which carry personal
 * data, are never stored here: the app's own offline store keeps what it needs.
 *
 * - Pages under /app: the network first (a new build is picked up at once),
 *   the last page kept when offline.
 * - The app's files (hashed names under _expo/static and assets, its fonts and
 *   icons): kept once fetched, never fetched again; the oldest are dropped
 *   past MAX_FILES.
 * - Anything else (the API, other sites): not touched.
 * - The page names the files its first visit loaded before this worker was
 *   there (a `keep` message); the app's own among them are kept too.
 */
const SHELL = 'sp-app-shell-v1';
const FILES = 'sp-app-files-v1';
const PAGE = '/app/';
const MAX_FILES = 150;
const FILE_PATTERN = /^\/app\/(?:_expo\/static\/|assets\/|fonts\/|icons\/|manifest\.webmanifest$)/;

self.addEventListener('install', (event) => {
  event.waitUntil(caches.open(SHELL).then((cache) => cache.add(PAGE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches.keys()
      .then((names) => Promise.all(names.filter((name) => name.startsWith('sp-app-') && name !== SHELL && name !== FILES).map((name) => caches.delete(name))))
      .then(() => self.clients.claim()),
  );
});

self.addEventListener('fetch', (event) => {
  const request = event.request;
  const url = new URL(request.url);
  if (request.method !== 'GET' || url.origin !== self.location.origin || url.pathname.startsWith('/api/')) {
    return;
  }
  if (request.mode === 'navigate' && url.pathname.startsWith('/app')) {
    event.respondWith(page(request));
  } else if (FILE_PATTERN.test(url.pathname)) {
    event.respondWith(file(request));
  }
});

self.addEventListener('message', (event) => {
  const urls = Array.isArray(event.data?.keep) ? event.data.keep : [];
  event.waitUntil(keep(urls));
});

async function keep(urls) {
  const cache = await caches.open(FILES);
  const own = urls.filter((value) => {
    try {
      const url = new URL(value);
      return url.origin === self.location.origin && FILE_PATTERN.test(url.pathname);
    } catch {
      return false;
    }
  });
  await Promise.all(own.map(async (url) => {
    if (!(await cache.match(url))) {
      const response = await fetch(url);
      if (response.ok) {
        await cache.put(url, response);
      }
    }
  }).map((pending) => pending.catch(() => undefined)));
}

async function page(request) {
  const cache = await caches.open(SHELL);
  try {
    const response = await fetch(request);
    if (response.ok) {
      await cache.put(PAGE, response.clone());
    }
    return response;
  } catch (error) {
    return (await cache.match(PAGE)) ?? Promise.reject(error);
  }
}

async function file(request) {
  const cache = await caches.open(FILES);
  const kept = await cache.match(request);
  if (kept) {
    return kept;
  }
  const response = await fetch(request);
  if (response.ok) {
    await cache.put(request, response.clone());
    const keys = await cache.keys();
    await Promise.all(keys.slice(0, Math.max(0, keys.length - MAX_FILES)).map((key) => cache.delete(key)));
  }
  return response;
}
