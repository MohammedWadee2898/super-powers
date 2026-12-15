import { deleteStoredSession } from '@/auth/secureStorage';
import { bearerFor, COOKIE_SESSION } from '@/auth/webSession';
import { clearCaches } from '@/db/cache';
import { openDatabase } from '@/db/database';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';

import { createApiClient, type ApiClient } from './client';
import { queryClient } from './queryClient';

/**
 * Ends the session after a 401 for the token in use: the token leaves secure
 * storage (unlike Flutter, which kept it), the roster, the caches on the phone
 * and in memory are cleared, and the reading queue and unconfirmed money stay.
 */
export async function endSession(message: string | null): Promise<void> {
  useSessionStore.getState().end(message);
  queryClient.clear();
  await deleteStoredSession();
  await clearCaches(await openDatabase());
}

/** The client for the chosen company's api_base_url, with this phone's session. */
export function appApi(options: { token?: string | null } = {}): ApiClient {
  const tenant = useTenantStore.getState().tenant;
  return createApiClient({
    baseUrl: tenant?.apiBaseUrl ?? '',
    // On the web the cookie carries the session: no bearer token (webSession.web.ts).
    getToken: () => bearerFor(options.token !== undefined ? options.token : useSessionStore.getState().token),
    getDeviceId: () => useSessionStore.getState().deviceId,
    onUnauthorized: (token, error) => {
      // A late 401 for an older token is not this session's end; on the web the cookie is the session.
      const current = useSessionStore.getState().token;
      if (COOKIE_SESSION ? current !== null : token && token === current) {
        void endSession(error.message);
      }
    },
    onUpgradeRequired: (error) => useSessionStore.getState().requireUpgrade(error.message, error.update),
    onReachability: (online) => useSessionStore.getState().setOnline(online),
  });
}
