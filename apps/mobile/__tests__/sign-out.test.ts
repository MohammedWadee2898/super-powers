import { beforeEach, describe, expect, it, jest } from '@jest/globals';

import { SIGN_OUT_OFFLINE, signOut } from '@/auth/session';
import { openDatabase } from '@/db/database';
import { useSessionStore } from '@/store/session';

import { memoryDb } from './support/memoryDb';
import { mockServer, signedIn } from './support/screens';

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

beforeEach(async () => {
  jest.mocked(openDatabase).mockResolvedValue(await memoryDb());
  signedIn();
});

describe('signing out', () => {
  it('keeps the session when the server cannot be reached, so it never stays alive there behind a signed-out phone', async () => {
    mockServer({});

    await expect(signOut()).rejects.toMatchObject({ message: SIGN_OUT_OFFLINE });
    expect(useSessionStore.getState().token).toBe('token-1');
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
