/*
 * The web app's service worker: the app opens without a network (its page and
 * its own files), and nothing else is kept. API answers, which carry personal
 * data, are never stored here: the app's own offline store keeps what it needs.
 *
 * - Pages under /app: the network first (a new build is picked up at once),
 *   the last page kept when offline. The screens rendered at build time
 *   (sign-in, company code) are kept under their own address; any other
 *   address shares the app's page, which the app renders afresh.
 * - The app's hashed files (_expo/static, assets): kept once fetched, never
 *   fetched again (a new build has new names); the oldest are dropped past
 *   MAX_FILES. Its unhashed files (fonts, icons, manifest): the kept copy at
 *   once, and a fresh one fetched behind it for next time, so a change
 *   reaches an installed app.
 * - Anything else (the API, other sites): not touched.
 * - The page names the files its first visit loaded before this worker was
 *   there (a `keep` message); the app's own among them are kept too. Then
 *   the rest of this build's hashed files (precache.json) are fetched, a few
 *   at a time, so the whole app opens offline, and older builds' files go.
 *   Not when the phone asks to save data.
 */
const SHELL = 'sp-app-shell-v2';
const FILES = 'sp-app-files-v1';
const PAGE = '/app/';
const PRERENDERED = ['/app/login', '/app/company'];

/** Where a page is kept: its own address for a prerendered screen, else the app's page. */
function pageKey(url) {
  const path = url.pathname.replace(/\/$/, '');
  return PRERENDERED.includes(path) ? path : PAGE;
}
const MAX_FILES = 200;
const FILE_PATTERN = /^\/app\/(?:_expo\/static\/|assets\/|fonts\/|icons\/|manifest\.webmanifest$)/;
const HASHED = /^\/app\/(?:_expo\/static|assets)\//;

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
  } else if (HASHED.test(url.pathname)) {
    event.respondWith(file(request));
  } else if (FILE_PATTERN.test(url.pathname)) {
    event.respondWith(fresh(request, event));
  }
});

self.addEventListener('message', (event) => {
  const urls = Array.isArray(event.data?.keep) ? event.data.keep : [];
  event.waitUntil(keep(urls).then(() => (event.data?.saveData ? undefined : precache())));
});

async function precache() {
  const listed = await fetch('/app/precache.json', { cache: 'no-cache' }).then((response) => (response.ok ? response.json() : null)).catch(() => null);
  if (!Array.isArray(listed)) {
    return;
  }
  const cache = await caches.open(FILES);
  const current = new Set(listed.map((file) => new URL(file, self.location.origin).href));
  // Another build's hashed files are of no use any more.
  await Promise.all((await cache.keys()).filter((request) => /^\/app\/(?:_expo\/static|assets)\//.test(new URL(request.url).pathname) && !current.has(request.url)).map((request) => cache.delete(request)));
  const missing = [];
  for (const url of current) {
    if (!(await cache.match(url))) {
      missing.push(url);
    }
  }
  const next = async () => {
    for (let url = missing.shift(); url; url = missing.shift()) {
      const response = await fetch(url).catch(() => null);
      if (response?.ok) {
        await cache.put(url, response);
      }
    }
  };
  await Promise.all([next(), next(), next(), next()]);
}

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
  const key = pageKey(new URL(request.url));
  try {
    const response = await fetch(request);
    if (response.ok) {
      await cache.put(key, response.clone());
    }
    return response;
  } catch (error) {
    return (await cache.match(key)) ?? (await cache.match(PAGE)) ?? Promise.reject(error);
  }
}

/** The kept copy at once (else the network), and a fresh copy kept behind it for next time. */
async function fresh(request, event) {
  const cache = await caches.open(FILES);
  const kept = await cache.match(request);
  const update = fetch(request).then(async (response) => {
    if (response.ok) {
      await cache.put(request, response.clone());
    }
    return response;
  });
  if (kept) {
    event.waitUntil(update.catch(() => undefined));
    return kept;
  }
  return update;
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
