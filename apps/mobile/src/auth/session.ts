import { Platform } from 'react-native';

import { admin } from '@/api/adminEndpoints';
import { appApi, endSession } from '@/api/appClient';
import { endpoints } from '@/api/endpoints';
import { ApiError } from '@/api/errors';
import type { LoginResponse, Me } from '@/api/types';
import { queryClient } from '@/api/queryClient';
import { clearCaches, clearSavedDashboards, readCache, writeCache } from '@/db/cache';
import { openDatabase } from '@/db/database';
import { forgetTenant } from '@/db/tenant';
import type { Db } from '@/db/types';
import { clearDrafts, queuedReadingCount } from '@/readings/queue';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';
import { pendingMoneyCount } from '@/sync/moneySubmitter';
import { pendingWriteCount } from '@/sync/pendingWrites';

import { createApiClient } from '@/api/client';

import { addPendingRevoke, deleteStoredSession, readDeviceId, readPendingRevokes, readStoredSession, removePendingRevokes, writeStoredSession } from './secureStorage';
import { loginClient } from './webSession';

/**
 * The users whose readings still wait on the phone. Unconfirmed money does not
 * block another user: it stays for its owner (field_store.dart:311-315).
 */
async function ownersOfQueuedReadings(db: Db): Promise<number[]> {
  const rows = await db.getAllAsync<{ user_id: number }>('SELECT DISTINCT user_id FROM reading_queue');
  return rows.map((row) => row.user_id);
}

export const OTHER_ACCOUNT_HAS_WORK = 'على هذا الهاتف قراءات لم تُرسل لحساب آخر. سجّل الدخول بذلك الحساب وأرسلها أولًا.';

/** The server's own words for a change ticket that ran out (PasswordChangeTicket). */
export const PASSWORD_CHANGE_EXPIRED = 'انتهت مهلة تغيير كلمة المرور. سجّل الدخول من جديد.';
/** Signing out needs the server to end the session there too. */
export const SIGN_OUT_OFFLINE = 'تعذّر تسجيل الخروج دون اتصال، حاول عند عودة الاتصال.';
export const SIGN_OUT_BLOCKED = 'لا يمكن الخروج وعلى الهاتف قراءات لم تُرسل. أرسلها أو احذف المرفوض منها أولًا.';

export const SIGN_OUT_OFFLINE_BLOCKED = 'لا يمكن الخروج دون اتصال وعلى الهاتف دفعات أو عمليات لم يُؤكَّد إرسالها. اتصل بالإنترنت أولًا لتأكيدها ثم اخرج.';

/** Unconfirmed money and online writes of one user (both are kept per user, pending_money.user_id and pending_writes.user_id). */
async function ownPendingWorkCount(db: Db, userId: number): Promise<number> {
  const money = await db.getFirstAsync<{ count: number }>('SELECT COUNT(*) AS count FROM pending_money WHERE user_id = ?', userId);
  const writes = await db.getFirstAsync<{ count: number }>('SELECT COUNT(*) AS count FROM pending_writes WHERE user_id = ?', userId);
  return (money?.count ?? 0) + (writes?.count ?? 0);
}

/** The name «أجهزتي» shows: the phone's brand and model, or the browser's platform on the web. */
function deviceName(): string {
  if (Platform.OS === 'web') {
    const agent = globalThis.navigator?.userAgent ?? '';
    const device = /iPhone|iPad|Android|Windows|Mac/.exec(agent)?.[0] ?? 'Web';
    return `${device} (متصفح)`;
  }
  const constants = (Platform.constants ?? {}) as { Brand?: string; Model?: string };
  return [constants.Brand, constants.Model].filter(Boolean).join(' ').slice(0, 100) || Platform.OS;
}

/**
 * On start: the device id, and the last session if «تذكرني» was ticked,
 * with the last /me so field screens open offline.
 */
export async function restoreSession(): Promise<boolean> {
  const store = useSessionStore.getState();
  store.setDeviceId(await readDeviceId());
  void revokePendingSessions().catch(() => undefined);
  const stored = await readStoredSession();
  if (!stored?.remember) {
    return false;
  }
  const cachedMe = await readCache<Me>(await openDatabase(), 'me');
  store.signIn(stored.token, cachedMe?.value ?? null);
  return true;
}

/**
 * A sign-in refused for a temporary password: its change ticket, and what the
 * user typed, kept in memory only until the new password is set
 * (changeTemporaryPassword) or the ticket runs out.
 */
let pendingPasswordChange: { ticket: string; password: string; remember: boolean } | null = null;

/** Whether a sign-in waits for its temporary password to be replaced. */
export function hasPendingPasswordChange(): boolean {
  return pendingPasswordChange !== null;
}

/**
 * POST /auth/login. The token already on the phone is sent so the server
 * extends it instead of using up another device. Another user may not sign in
 * while the last user's readings wait to be sent: the new token is given back.
 * A temporary password is refused with `password_change_required` and a ticket,
 * kept for the «غيّر كلمة المرور» screen.
 */
export async function signIn({ username, password, remember }: { username: string; password: string; remember: boolean }): Promise<Me> {
  const stored = await readStoredSession();
  pendingPasswordChange = null;
  try {
    const response = await endpoints.login(appApi({ token: stored?.token ?? null }), { username: username.trim(), password, remember, device_name: deviceName(), ...loginClient });

    return await startSession(response, remember);
  } catch (caught) {
    if (caught instanceof ApiError && caught.code === 'password_change_required' && caught.changeTicket) {
      pendingPasswordChange = { ticket: caught.changeTicket, password, remember };
    }
    throw caught;
  }
}

/**
 * POST /password: the temporary password typed at sign-in replaced with a new
 * one, then signed in as the sign-in would have. A ticket that ran out (401)
 * is forgotten: the user signs in again.
 */
export async function changeTemporaryPassword({ password, confirmation }: { password: string; confirmation: string }): Promise<Me> {
  const pending = pendingPasswordChange;
  if (!pending) {
    throw new ApiError({ status: 401, code: 'unauthenticated', message: PASSWORD_CHANGE_EXPIRED });
  }
  try {
    const response = await endpoints.changePassword(appApi({ token: null }), {
      change_ticket: pending.ticket,
      current_password: pending.password,
      password,
      password_confirmation: confirmation,
      remember: pending.remember,
      device_name: deviceName(),
      ...loginClient,
    });
    pendingPasswordChange = null;

    return await startSession(response, pending.remember);
  } catch (caught) {
    if (caught instanceof ApiError && caught.status === 401) {
      pendingPasswordChange = null;
    }
    throw caught;
  }
}

/** The session a sign-in (or a password change) gave this phone. */
async function startSession(response: LoginResponse, remember: boolean): Promise<Me> {
  const db = await openDatabase();
  // The web app's token stays in its HttpOnly cookie: the session holds only a marker.
  const token = response.token ?? newCookieSessionMarker();

  const owners = await ownersOfQueuedReadings(db);
  if (owners.some((owner) => owner !== response.me.user.id)) {
    await endpoints.logout(appApi({ token: response.token })).catch(() => undefined);
    throw new ApiError({ status: 403, code: 'forbidden', message: OTHER_ACCOUNT_HAS_WORK });
  }

  await writeStoredSession({ token, remember, userId: response.me.user.id });
  await writeCache(db, 'me', response.me);
  queryClient.clear();
  useSessionStore.getState().signIn(token, response.me);
  void revokePendingSessions().catch(() => undefined);
  return response.me;
}

/** GET /me: the screens, permissions and payment settings, kept for offline use. */
export async function refreshMe(): Promise<Me> {
  const me = await endpoints.me(appApi());
  useSessionStore.getState().setMe(me);
  await writeCache(await openDatabase(), 'me', me);
  return me;
}

/**
 * Signs out, unless readings still wait on the phone. Unconfirmed money
 * stays for its owner. The server must end the session too (a 401 says it
 * already has): if it cannot be reached the session stays, so it is never
 * left alive on the server, for up to 30 days, behind a signed-out phone.
 */
export async function signOut(): Promise<void> {
  const db = await openDatabase();
  const queued = await db.getFirstAsync<{ count: number }>('SELECT COUNT(*) AS count FROM reading_queue');
  if ((queued?.count ?? 0) > 0) {
    throw new ApiError({ status: 409, code: 'forbidden', message: SIGN_OUT_BLOCKED });
  }
  const userId = useSessionStore.getState().me?.user.id ?? null;
  try {
    await endpoints.logout(appApi());
  } catch (caught) {
    if (!(caught instanceof ApiError && caught.status === 401)) {
      if (caught instanceof ApiError && caught.status !== 0) {
        throw caught;
      }
      // No answer. A phone signs out here and ends the session on the server later;
      // the web app cannot (its cookie is not the page's to clear), so it stays signed in.
      const token = useSessionStore.getState().token;
      const apiBaseUrl = useTenantStore.getState().tenant?.apiBaseUrl;
      if (Platform.OS === 'web' || !token || !apiBaseUrl) {
        throw new ApiError({ status: 0, code: 'server_error', message: SIGN_OUT_OFFLINE });
      }
      // Unconfirmed money and writes of this user wait for a connection too: nothing is left behind a signed-out phone.
      if (userId !== null && (await ownPendingWorkCount(db, userId)) > 0) {
        throw new ApiError({ status: 409, code: 'forbidden', message: SIGN_OUT_OFFLINE_BLOCKED });
      }
      await addPendingRevoke({ token, apiBaseUrl });
    }
  }
  if (userId !== null) {
    await clearDrafts(db, userId);
  }
  await endSession(null);
}

/**
 * Ends on the server the sessions signed out while offline. Each is tried once
 * per call; one the server answers for (ended, or already unknown: 401) is
 * forgotten, one it could not be asked about stays for the next time.
 */
export function revokePendingSessions(): Promise<void> {
  // One at a time: a second call while one runs shares it.
  revokingNow ??= revokeOnce().finally(() => {
    revokingNow = null;
  });
  return revokingNow;
}

let revokingNow: Promise<void> | null = null;

async function revokeOnce(): Promise<void> {
  const pending = await readPendingRevokes();
  const ended: string[] = [];
  for (const revoke of pending) {
    const api = createApiClient({ baseUrl: revoke.apiBaseUrl, getToken: () => revoke.token, getSession: () => revoke.token, getDeviceId: () => useSessionStore.getState().deviceId });
    try {
      await endpoints.logout(api);
      ended.push(revoke.token);
    } catch (caught) {
      // 401: the server already does not know the token. Anything else (no answer, 403, 404, 426, 429, 5xx) leaves it for later.
      if (caught instanceof ApiError && caught.status === 401) {
        ended.push(revoke.token);
      }
    }
  }
  // Only these go from the list as it is now: a sign-out meanwhile has added its own.
  await removePendingRevokes(ended);
}

/**
 * «تغيير الشركة»: refused while readings or money wait on the phone; otherwise
 * everything of the old company goes (caches, drafts, the token, the memory
 * cache) before the new code is asked for.
 */
export async function forgetCompany(): Promise<boolean> {
  const db = await openDatabase();
  if ((await queuedReadingCount(db)) > 0 || (await pendingMoneyCount(db)) > 0 || (await pendingWriteCount(db)) > 0) {
    return false;
  }
  await deleteStoredSession();
  await clearCaches(db);
  await clearDrafts(db, null);
  await forgetTenant(db);
  queryClient.clear();
  useSessionStore.getState().end(null);
  useTenantStore.getState().clearTenant();
  return true;
}

/**
 * PUT /me/work-branch (the super admin's branch chip; no operation_id, as the
 * API exempts it). What the screens showed belonged to the old branch, so the
 * memory cache is emptied.
 */
export async function switchWorkBranch(branchId: number | null): Promise<Me> {
  const me = await admin.setWorkBranch(appApi(), branchId);
  const db = await openDatabase();
  await writeCache(db, 'me', me);
  await clearSavedDashboards(db);
  queryClient.clear();
  useSessionStore.getState().setMe(me);
  return me;
}

/**
 * What the session store holds when the web app's cookie carries the session
 * (the page never sees the token): a new one per sign-in, so a late 401 for an
 * earlier session is told apart, as a phone tells its tokens apart. Never sent.
 */
function newCookieSessionMarker(): string {
  return `cookie-session:${Date.now().toString(36)}${Math.random().toString(36).slice(2)}`;
}
