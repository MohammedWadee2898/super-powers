import { describe, expect, it, jest } from '@jest/globals';
import { act, renderHook } from '@testing-library/react-native';

import { ApiError } from '@/api/errors';
import { useOnlineWrite } from '@/hooks/useOnlineWrite';
import { sendIdempotent } from '@/sync/idempotent';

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
