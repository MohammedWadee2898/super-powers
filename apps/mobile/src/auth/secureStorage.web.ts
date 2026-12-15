import { newOperationId } from '@/lib/ids';

import type { StoredSession } from './secureStorage';

export type { StoredSession } from './secureStorage';

/**
 * The web app keeps no secret in the page: its token is in an HttpOnly
 * cookie (the server's WebAppSession). What is kept here is only that a
 * session exists, for whom, and whether «تذكرني» was ticked (the session
 * marker, never a token), plus this browser's random device id.
 */
const SESSION_KEY = 'sp.session.v1';
const DEVICE_KEY = 'sp.device_id.v1';

function storage(remember: boolean): Storage {
  return remember ? window.localStorage : window.sessionStorage;
}

export async function readStoredSession(): Promise<StoredSession | null> {
  const value = window.localStorage.getItem(SESSION_KEY) ?? window.sessionStorage.getItem(SESSION_KEY);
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
  storage(session.remember).setItem(SESSION_KEY, JSON.stringify(session));
}

export async function deleteStoredSession(): Promise<void> {
  window.localStorage.removeItem(SESSION_KEY);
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
