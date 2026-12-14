import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import { QueryClientProvider } from '@tanstack/react-query';
import { act, renderHook as renderBareHook, waitFor } from '@testing-library/react-native';
import type { ReactNode } from 'react';

import { ApiError } from '@/api/errors';
import { forgetCompany } from '@/auth/session';
import { openDatabase } from '@/db/database';
import type { Db } from '@/db/types';
import { useOnlineWrite } from '@/hooks/useOnlineWrite';
import { sendIdempotent } from '@/sync/idempotent';
import { findWrite } from '@/sync/pendingWrites';

import { memoryDb } from './support/memoryDb';
import { signedIn, testQueryClient } from './support/screens';

/** The hooks need the query client the app's root layout gives them. */
function renderHook<Result>(hook: () => Result) {
  const client = testQueryClient();
  return renderBareHook(hook, { wrapper: ({ children }: { children: ReactNode }) => <QueryClientProvider client={client}>{children}</QueryClientProvider> });
}

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

let db: Db;
beforeEach(async () => {
  db = await memoryDb();
  jest.mocked(openDatabase).mockResolvedValue(db);
  signedIn();
});

type Body = { ids: number[] };

async function setup(answers: (() => unknown)[]) {
  const send = jest.fn(async (body: Body & { operation_id: string }) => {
    void body;
    const answer = answers.shift();
    return answer ? answer() : { ok: true };
  });
  const rendered = await renderHook(() => useOnlineWrite<Body, unknown>(send));
  return { send, ...rendered };
}

describe('an online admin write', () => {
  it('sends nothing until it is confirmed', async () => {
    const { send, result } = await setup([]);

    await act(async () => result.current.ask({ ids: [1] }));

    expect(result.current.phase).toBe('confirming');
    expect(send).not.toHaveBeenCalled();
    await act(async () => result.current.cancel());
    expect(result.current.phase).toBe('idle');
    expect(result.current.pending).toBeNull();
  });

  it('keeps the operation_id and body after an answer that proves nothing, and resends them as they are', async () => {
    const { send, result } = await setup([
      () => {
        throw ApiError.network();
      },
      () => ({ approved: 2 }),
    ]);

    await act(async () => result.current.ask({ ids: [1, 2] }));
    await act(async () => result.current.confirm());
    expect(result.current.phase).toBe('uncertain');
    // Another action cannot start over an uncertain one.
    await act(async () => result.current.ask({ ids: [3] }));
    await act(async () => result.current.confirm());

    expect(send.mock.calls[1][0]).toEqual(send.mock.calls[0][0]);
    expect(send.mock.calls[1][0].ids).toEqual([1, 2]);
    expect(result.current.phase).toBe('idle');
    expect(result.current.result).toEqual({ approved: 2 });
  });

  it('drops the operation_id after a definitive refusal, so the next try gets a new one', async () => {
    const { send, result } = await setup([
      () => {
        throw new ApiError({ status: 422, code: 'validation_failed', message: 'لا توجد قراءات للاعتماد.' });
      },
    ]);

    await act(async () => result.current.ask({ ids: [1] }));
    await act(async () => result.current.confirm());
    expect(result.current.error).toBe('لا توجد قراءات للاعتماد.');
    expect(result.current.phase).toBe('idle');

    await act(async () => result.current.ask({ ids: [1] }));
    await act(async () => result.current.confirm());
    expect(send.mock.calls[1][0].operation_id).not.toBe(send.mock.calls[0][0].operation_id);
  });

  it('keeps it uncertain on a 403 or 423 from before the ledger', async () => {
    const { result } = await setup([
      () => {
        throw new ApiError({ status: 423, code: 'tenant_read_only', message: 'الشركة للقراءة فقط.' });
      },
    ]);

    await act(async () => result.current.ask({ ids: [1] }));
    await act(async () => result.current.confirm());

    expect(result.current.phase).toBe('uncertain');
    expect(result.current.error).toContain('الشركة للقراءة فقط.');
    await act(async () => result.current.dismiss());
    expect(result.current.pending).toBeNull();
  });

  it('sends once when confirm is tapped twice', async () => {
    let finish: () => void = () => undefined;
    const send = jest.fn(() => new Promise<unknown>((resolve) => (finish = () => resolve({ ok: true }))));
    const { result } = await renderHook(() => useOnlineWrite<Body, unknown>(send));

    await act(async () => result.current.ask({ ids: [1] }));
    let first: Promise<void> = Promise.resolve();
    await act(async () => {
      first = result.current.confirm();
      void result.current.confirm();
    });
    await act(async () => {
      finish();
      await first;
    });

    expect(send).toHaveBeenCalledTimes(1);
  });
});

describe('the shared idempotent send', () => {
  it('waits while the first send is still running', async () => {
    const inProgress = new ApiError({ status: 409, code: 'operation_in_progress', message: 'قيد التنفيذ.', retryAfter: 9 });
    let calls = 0;
    const sleep = jest.fn(async (seconds: number) => {
      void seconds;
    });

    const outcome = await sendIdempotent(async () => {
      calls++;
      if (calls === 1) {
        throw inProgress;
      }
      return 'done';
    }, sleep);

    expect(outcome).toEqual({ status: 'done', result: 'done' });
    expect(sleep).toHaveBeenCalledWith(5);
  });
});

describe('an uncertain admin write kept on the phone', () => {
  it('comes back on the next visit to the screen with the same operation_id and body', async () => {
    const lost = jest.fn(async (body: Body & { operation_id: string }) => {
      void body;
      throw ApiError.network();
    });
    const first = await renderHook(() => useOnlineWrite<Body, unknown>(lost, { scope: 'disconnection:4' }));
    await act(async () => first.result.current.ask({ ids: [11] }));
    await act(async () => first.result.current.confirm());
    expect(first.result.current.phase).toBe('uncertain');
    await first.unmount();

    const answered = jest.fn(async (body: Body & { operation_id: string }) => ({ sent: body.ids.length }));
    const second = await renderHook(() => useOnlineWrite<Body, unknown>(answered, { scope: 'disconnection:4' }));
    await waitFor(() => expect(second.result.current.phase).toBe('uncertain'));
    // A new action cannot start over it.
    await act(async () => second.result.current.ask({ ids: [99] }));
    await act(async () => second.result.current.confirm());

    expect(answered.mock.calls[0][0]).toEqual(lost.mock.calls[0][0]);
    expect(await findWrite(db, 5, 'disconnection:4')).toBeNull();
  });

  it('is kept for its own screen only, forgotten when dismissed, and blocks changing company', async () => {
    const lost = jest.fn(async () => {
      throw ApiError.network();
    });
    const { result } = await renderHook(() => useOnlineWrite<Body, unknown>(lost, { scope: 'my-boxes' }));
    await act(async () => result.current.ask({ ids: [1] }));
    await act(async () => result.current.confirm());

    expect(await findWrite(db, 5, 'my-boxes')).not.toBeNull();
    expect(await findWrite(db, 5, 'disconnection:4')).toBeNull();
    expect(await forgetCompany()).toBe(false);

    await act(async () => result.current.dismiss());
    await waitFor(async () => expect(await findWrite(db, 5, 'my-boxes')).toBeNull());
  });

  it('is forgotten after a definitive refusal', async () => {
    const refuse = jest.fn(async () => {
      throw new ApiError({ status: 422, code: 'validation_failed', message: 'لا.' });
    });
    const { result } = await renderHook(() => useOnlineWrite<Body, unknown>(refuse, { scope: 'readings-approval' }));
    await act(async () => result.current.ask({ ids: [1] }));
    await act(async () => result.current.confirm());

    expect(await findWrite(db, 5, 'readings-approval')).toBeNull();
  });
});
