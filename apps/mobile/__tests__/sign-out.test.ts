import { beforeEach, describe, expect, it, jest } from '@jest/globals';

import { readPendingRevokes } from '@/auth/secureStorage';
import { revokePendingSessions, SIGN_OUT_BLOCKED, signOut } from '@/auth/session';
import { saveReadings } from '@/readings/queue';
import type { RosterSubscriber } from '@/readings/roster';
import { openDatabase } from '@/db/database';
import { useSessionStore } from '@/store/session';

import { memoryDb } from './support/memoryDb';
import { API, mockServer, signedIn } from './support/screens';

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

beforeEach(async () => {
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
