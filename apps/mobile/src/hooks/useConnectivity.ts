import { useEffect } from 'react';
import { AppState, Platform } from 'react-native';

import { appApi } from '@/api/appClient';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';

/** While the server answers, it is asked this rarely (many phones share one address; it has its own limit). */
export const PROBE_ONLINE_MS = 45_000;
/** While it does not answer, the way back is looked for sooner. */
export const PROBE_OFFLINE_MS = 10_000;

/** A tiny public request: its success or failure feeds the connection pill (the client's onReachability; a 429 changes nothing). */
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

/** The app is in view: not in the background and not on the way to it (a call, the app switcher). */
function inView(): boolean {
  return AppState.currentState !== 'background' && AppState.currentState !== 'inactive';
}

/**
 * Keeps the connection pill honest: the browser's offline/online events and the
 * app coming back to the front act at once; a failed request flips it too and
 * then the way back is probed every few seconds; while all is well the probe is
 * rare, and never while the app is not in view.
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

    let timer: ReturnType<typeof setTimeout> | undefined;
    const schedule = () => {
      clearTimeout(timer);
      timer = setTimeout(
        () => {
          if (inView()) {
            void probeConnection();
          }
          schedule();
        },
        useSessionStore.getState().online ? PROBE_ONLINE_MS : PROBE_OFFLINE_MS,
      );
    };
    schedule();
    // A failed request (or the way back) changes the pace at once.
    const unsubscribe = useSessionStore.subscribe((state, previous) => {
      if (state.online !== previous.online) {
        schedule();
      }
    });
    cleanups.push(unsubscribe, () => clearTimeout(timer));
    return () => cleanups.forEach((cleanup) => cleanup());
  }, [enabled]);
}
