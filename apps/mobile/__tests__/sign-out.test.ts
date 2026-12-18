import { beforeEach, describe, expect, it, jest } from '@jest/globals';

import { addPendingRevoke, readPendingRevokes, removePendingRevokes } from '@/auth/secureStorage';
import { revokePendingSessions, SIGN_OUT_BLOCKED, SIGN_OUT_OFFLINE_BLOCKED, signOut } from '@/auth/session';
import { saveReadings } from '@/readings/queue';
import { saveWrite } from '@/sync/pendingWrites';
import type { RosterSubscriber } from '@/readings/roster';
import { openDatabase } from '@/db/database';
import { useSessionStore } from '@/store/session';

import { memoryDb } from './support/memoryDb';
import { API, mockServer, signedIn } from './support/screens';

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

beforeEach(async () => {
  await removePendingRevokes((await readPendingRevokes()).map((item) => item.token));
  jest.mocked(openDatabase).mockResolvedValue(await memoryDb());
  signedIn();
});

describe('signing out', () => {
  it('signs out locally when offline and ends the session on the server the next time it can', async () => {
    mockServer({});

    await signOut();
    expect(useSessionStore.getState().token).toBeNull();
    expect(await readPendingRevokes()).toEqual([{ token: 'token-1', apiBaseUrl: API }]);

    // Still offline: it waits.
    await revokePendingSessions();
    expect(await readPendingRevokes()).toHaveLength(1);

    const server = mockServer({ 'POST auth/logout': () => ({ status: 204 }) });
    await revokePendingSessions();
    expect(await readPendingRevokes()).toEqual([]);
    expect(server.mock.calls[0][1]?.headers).toMatchObject({ Authorization: 'Bearer token-1' });
  });

  it('refuses offline while this user has unconfirmed money or writes, and signs out when only another user has', async () => {
    const db = await memoryDb();
    jest.mocked(openDatabase).mockResolvedValue(db);
    mockServer({});
    await saveWrite(db, { operation_id: 'w-1', user_id: 9, scope: 'x', body: { operation_id: 'w-1' }, saved_at: '2026-12-14T08:00:00Z' });
    await signOut();
    expect(useSessionStore.getState().token).toBeNull();

    signedIn();
    await saveWrite(db, { operation_id: 'w-2', user_id: 5, scope: 'x', body: { operation_id: 'w-2' }, saved_at: '2026-12-14T08:00:00Z' });
    await expect(signOut()).rejects.toMatchObject({ message: SIGN_OUT_OFFLINE_BLOCKED });
    expect(useSessionStore.getState().token).toBe('token-1');

    await db.runAsync('DELETE FROM pending_writes');
    await db.runAsync(
      "INSERT INTO pending_money (operation_id, user_id, kind, subscription_id, path, request, summary, context, saved_at) VALUES ('m-1', 5, 'payment', 1, 'p', '{\"operation_id\":\"m-1\"}', 's', NULL, '2026-12-14T08:00:00Z')",
    );
    await expect(signOut()).rejects.toMatchObject({ message: SIGN_OUT_OFFLINE_BLOCKED });
  });

  it('keeps a session signed out while a revoke runs: it is not overwritten and is ended next time', async () => {
    await addPendingRevoke({ token: 'old-token', apiBaseUrl: API });
    let releaseOld: () => void = () => undefined;
    // The old token's revoke waits; the phone's own sign-out finds no connection.
    globalThis.fetch = jest.fn(async (_url: unknown, init?: RequestInit) => {
      if (String((init?.headers as Record<string, string>).Authorization) !== 'Bearer old-token') {
        throw new TypeError('Network request failed');
      }
      await new Promise<void>((resolve) => (releaseOld = resolve));
      return new Response(null, { status: 204 });
    }) as unknown as typeof fetch;
    const running = revokePendingSessions();
    const shared = revokePendingSessions();
    await new Promise((resolve) => setTimeout(resolve, 20));

    // Signs out offline in the middle of the revoke of the old token.
    const during = signOut();
    await new Promise((resolve) => setTimeout(resolve, 20));
    releaseOld();
    await Promise.all([running, shared]);
    await during;

    const tokens = (await readPendingRevokes()).map((item) => item.token);
    expect(tokens).not.toContain('old-token');
    expect(tokens).toContain('token-1');
  });

  it('keeps a token on 403, 404, 426 and no answer, and forgets it only on success or 401', async () => {
    for (const token of ['a', 'b', 'c', 'd', 'e']) {
      await addPendingRevoke({ token, apiBaseUrl: API });
    }
    const answers: Record<string, number> = { a: 403, b: 404, c: 426, d: 401, e: 204 };
    globalThis.fetch = jest.fn(async (_url: unknown, init?: RequestInit) => {
      const token = String((init?.headers as Record<string, string>).Authorization).replace('Bearer ', '');
      const status = answers[token];
      return new Response(status === 204 ? null : JSON.stringify({ message: 'x', code: 'forbidden' }), { status, headers: { 'Content-Type': 'application/json' } });
    }) as unknown as typeof fetch;

    await revokePendingSessions();

    expect((await readPendingRevokes()).map((item) => item.token)).toEqual(['a', 'b', 'c']);

    mockServer({});
    await revokePendingSessions();
    expect((await readPendingRevokes()).map((item) => item.token)).toEqual(['a', 'b', 'c']);
  });

  it('still refuses offline while readings wait on the phone, with the Arabic warning', async () => {
    const db = await memoryDb();
    jest.mocked(openDatabase).mockResolvedValue(db);
    await saveReadings(db, { userId: 5, weekStart: '2026-12-10', capturedAt: new Date(), readings: [{ subscriber: { id: 1, full_name: 'م', account_number: 'A1', previous_reading: '100', meter_box_id: 1, meter_box_number: 'B1', assignment_id: 9, authorization: 'sig' } as RosterSubscriber, value: '112' }] });
    mockServer({});

    await expect(signOut()).rejects.toMatchObject({ message: SIGN_OUT_BLOCKED });
    expect(useSessionStore.getState().token).toBe('token-1');
    expect(await readPendingRevokes()).toEqual([]);
  });

  it('keeps the session when the server fails, and says why', async () => {
    mockServer({ 'POST auth/logout': () => ({ status: 500, body: { message: 'خطأ في الخادم.', code: 'server_error' } }) });

    await expect(signOut()).rejects.toMatchObject({ status: 500 });
    expect(useSessionStore.getState().token).toBe('token-1');
  });

  it('ends the session once the server has ended it, or had already (401)', async () => {
    mockServer({ 'POST auth/logout': () => ({ status: 204 }) });
    await signOut();
    expect(useSessionStore.getState().token).toBeNull();

    signedIn();
    mockServer({ 'POST auth/logout': () => ({ status: 401, body: { message: 'انتهت الجلسة.', code: 'unauthenticated' } }) });
    await signOut();
    expect(useSessionStore.getState().token).toBeNull();
  });
});
