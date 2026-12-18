import { newOperationId } from '@/lib/ids';

import type { PendingRevoke, StoredSession } from './secureStorage';

export type { PendingRevoke, StoredSession } from './secureStorage';

/**
 * The web app keeps no secret in the page: its token is in an HttpOnly
 * cookie (the server's WebAppSession). What is kept here is only that a
 * session exists, for whom, and whether «تذكرني» was ticked (the session
 * marker, never a token), plus this browser's random device id. Both live
 * in localStorage, as the cookie outlives the tab (its token's 12 hours or
 * 30 days): a new tab or a reopened app still knows a session exists, and
 * without «تذكرني» the app asks for a sign-in, which revokes that token.
 */
const SESSION_KEY = 'sp.session.v1';
const DEVICE_KEY = 'sp.device_id.v1';

export async function readStoredSession(): Promise<StoredSession | null> {
  const value = window.localStorage.getItem(SESSION_KEY);
  if (!value) {
    return null;
  }
  try {
    return JSON.parse(value) as StoredSession;
  } catch {
    return null;
  }
}

export async function writeStoredSession(session: StoredSession): Promise<void> {
  await deleteStoredSession();
  window.localStorage.setItem(SESSION_KEY, JSON.stringify(session));
}

export async function deleteStoredSession(): Promise<void> {
  window.localStorage.removeItem(SESSION_KEY);
  // Where an earlier version kept a session without «تذكرني».
  window.sessionStorage.removeItem(SESSION_KEY);
}

export async function readDeviceId(): Promise<string> {
  const existing = window.localStorage.getItem(DEVICE_KEY);
  if (existing) {
    return existing;
  }
  const id = newOperationId();
  window.localStorage.setItem(DEVICE_KEY, id);
  return id;
}

/** The web app cannot sign out offline (its token is in a cookie the page cannot clear), so nothing is ever kept to revoke later. */
export async function readPendingRevokes(): Promise<PendingRevoke[]> {
  return [];
}

export async function addPendingRevoke(_revoke: PendingRevoke): Promise<void> {}

export async function removePendingRevokes(_tokens: string[]): Promise<void> {}
