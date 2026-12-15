/**
 * The web app's service worker (public/sw.js): opening without a network.
 * Only in a built app served at /app, never in development.
 */
export function registerServiceWorker(): void {
  if (__DEV__ || !('serviceWorker' in navigator) || !window.location.pathname.startsWith('/app')) {
    return;
  }
  const register = () =>
    void navigator.serviceWorker
      .register('/app/sw.js', { scope: '/app/' })
      .then(() => navigator.serviceWorker.ready)
      // The files this first visit loaded before the worker was there: it keeps the app's own among them.
      .then((registration) =>
        registration.active?.postMessage({
          keep: performance.getEntriesByType('resource').map((entry) => entry.name),
          // The rest of the app is fetched for offline use, unless the phone asks to save data.
          saveData: Boolean((navigator as Navigator & { connection?: { saveData?: boolean } }).connection?.saveData),
        }),
      )
      .catch(() => undefined);
  // The app usually starts after the page has loaded, when a 'load' listener would never run.
  if (document.readyState === 'complete') {
    register();
  } else {
    window.addEventListener('load', register, { once: true });
  }
}
