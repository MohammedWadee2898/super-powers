import * as SecureStore from 'expo-secure-store';

import { newOperationId } from '@/lib/ids';

/** The token lives in the Keystore only, never in SQLite (MOBILE-APP.md 4.3). */
const SESSION_KEY = 'session.v1';
const DEVICE_KEY = 'device_id.v1';
const REVOKE_KEY = 'pending_revokes.v1';

/** A token of a session signed out offline: the phone forgot it, the server is still to end it. */
export interface PendingRevoke {
  token: string;
  apiBaseUrl: string;
}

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

export async function readPendingRevokes(): Promise<PendingRevoke[]> {
  const value = await SecureStore.getItemAsync(REVOKE_KEY);
  try {
    return value ? (JSON.parse(value) as PendingRevoke[]) : [];
  } catch {
    return [];
  }
}

/** The most sessions kept to be ended later; beyond it the oldest go (and it is logged). */
const MAX_PENDING_REVOKES = 50;

/** Read-modify-write of the list one at a time, so a sign-out during a revoke is never overwritten. */
let revokeQueue: Promise<unknown> = Promise.resolve();

function changePendingRevokes(change: (current: PendingRevoke[]) => PendingRevoke[]): Promise<void> {
  const run = revokeQueue.then(async () => {
    let next = change(await readPendingRevokes());
    if (next.length > MAX_PENDING_REVOKES) {
      console.warn(`pending revokes: dropping the ${next.length - MAX_PENDING_REVOKES} oldest`);
      next = next.slice(-MAX_PENDING_REVOKES);
    }
    if (next.length === 0) {
      await SecureStore.deleteItemAsync(REVOKE_KEY);
    } else {
      await SecureStore.setItemAsync(REVOKE_KEY, JSON.stringify(next));
    }
  });
  revokeQueue = run.catch(() => undefined);
  return run;
}

/** Keeps a signed-out session's token to end on the server later. */
export function addPendingRevoke(revoke: PendingRevoke): Promise<void> {
  return changePendingRevokes((current) => [...current.filter((item) => item.token !== revoke.token), revoke]);
}

/** Forgets the sessions that were ended (and only those). */
export function removePendingRevokes(tokens: string[]): Promise<void> {
  return changePendingRevokes((current) => current.filter((item) => !tokens.includes(item.token)));
}
