/**
 * The web app's service worker (public/sw.js): opening without a network.
 * Only in a built app served at /app, never in development.
 */
export function registerServiceWorker(): void {
  if (__DEV__ || !('serviceWorker' in navigator) || !window.location.pathname.startsWith('/app')) {
    return;
  }
  window.addEventListener('load', () => {
    void navigator.serviceWorker.register('/app/sw.js', { scope: '/app/' }).catch(() => undefined);
  });
}
