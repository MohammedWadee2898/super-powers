import { deleteStoredSession } from '@/auth/secureStorage';
import { bearerFor } from '@/auth/webSession';
import { clearCaches } from '@/db/cache';
import { openDatabase } from '@/db/database';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';

import { ApiError } from './errors';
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
  if (!tenant) {
    // The company's server is not known yet: nothing may be sent to a relative path of the page.
    throw ApiError.noCompany();
  }
  const session = () => (options.token !== undefined ? options.token : useSessionStore.getState().token);
  return createApiClient({
    baseUrl: tenant.apiBaseUrl,
    // On the web the cookie carries the session: no bearer token (webSession.web.ts).
    getToken: () => bearerFor(session()),
    getDeviceId: () => useSessionStore.getState().deviceId,
    getSession: session,
    onUnauthorized: (requestSession, error) => {
      // Only the session in use ends, once: a late 401 for an earlier one (or after it ended) is ignored.
      if (requestSession && requestSession === useSessionStore.getState().token) {
        void endSession(error.message);
      }
    },
    onUpgradeRequired: (error) => useSessionStore.getState().requireUpgrade(error.message, error.update),
    onSuspended: (error) => useSessionStore.getState().markSuspended(error.message, error.suspension),
    onReachability: (online) => useSessionStore.getState().setOnline(online),
  });
}
