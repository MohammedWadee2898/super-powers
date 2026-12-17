import { useEffect } from 'react';
import { AppState, Platform } from 'react-native';

import { appApi } from '@/api/appClient';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';

/** How often the server is asked while the app is open, so a cut connection shows within seconds. */
export const PROBE_EVERY_MS = 8000;

/** A tiny public request: its success or failure feeds the connection pill (the client's onReachability). */
export async function probeConnection(): Promise<void> {
  if (!useTenantStore.getState().tenant) {
    return;
  }
  try {
    await appApi().request('app/version');
  } catch {
    // The client already told the store whether the server answered.
  }
}

/**
 * Keeps the connection pill honest: the browser's offline/online events and the
 * app coming back to the front act at once; a light probe every few seconds
 * catches a link that is up but leads nowhere; a failed request flips it too.
 */
export function useConnectivity(enabled: boolean): void {
  useEffect(() => {
    if (!enabled) {
      return;
    }
    const cleanups: (() => void)[] = [];
    if (Platform.OS === 'web' && typeof window !== 'undefined') {
      const goOffline = () => useSessionStore.getState().setOnline(false);
      const goOnline = () => void probeConnection();
      window.addEventListener('offline', goOffline);
      window.addEventListener('online', goOnline);
      cleanups.push(() => window.removeEventListener('offline', goOffline), () => window.removeEventListener('online', goOnline));
      if (typeof navigator !== 'undefined' && navigator.onLine === false) {
        goOffline();
      }
    }
    const subscription = AppState.addEventListener('change', (state) => {
      if (state === 'active') {
        void probeConnection();
      }
    });
    cleanups.push(() => subscription.remove());
    const timer = setInterval(() => {
      if (AppState.currentState !== 'background') {
        void probeConnection();
      }
    }, PROBE_EVERY_MS);
    cleanups.push(() => clearInterval(timer));
    return () => cleanups.forEach((cleanup) => cleanup());
  }, [enabled]);
}
