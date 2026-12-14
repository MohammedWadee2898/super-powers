import * as SecureStore from 'expo-secure-store';

import { newOperationId } from '@/lib/ids';

/** The token lives in the Keystore only, never in SQLite (MOBILE-APP.md 4.3). */
const SESSION_KEY = 'session.v1';
const DEVICE_KEY = 'device_id.v1';

export interface StoredSession {
  token: string;
  /** «تذكرني»: signed in again on the next start; without it the token is only kept to be extended. */
  remember: boolean;
  userId: number;
}

export async function readStoredSession(): Promise<StoredSession | null> {
  const value = await SecureStore.getItemAsync(SESSION_KEY);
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
  await SecureStore.setItemAsync(SESSION_KEY, JSON.stringify(session));
}

export async function deleteStoredSession(): Promise<void> {
  await SecureStore.deleteItemAsync(SESSION_KEY);
}

/** A random id for this install (X-Device-Id), made once; not the hardware id. */
export async function readDeviceId(): Promise<string> {
  const existing = await SecureStore.getItemAsync(DEVICE_KEY);
  if (existing) {
    return existing;
  }
  const id = newOperationId();
  await SecureStore.setItemAsync(DEVICE_KEY, id);
  return id;
}
