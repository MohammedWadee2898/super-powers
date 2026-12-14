import { describe, expect, it, jest } from '@jest/globals';

import { ApiError, parseApiError } from '@/api/errors';
import type { PaymentInput } from '@/api/types';
import { findPendingMoney, forgetPendingMoney, listPendingMoney, submitMoney, type PendingMoney } from '@/sync/moneySubmitter';

import { fakeApi } from './support/fakeApi';
import { memoryDb } from './support/memoryDb';

function payment(operationId: string): PendingMoney<PaymentInput> {
  return {
    operation_id: operationId,
    user_id: 5,
    kind: 'payment',
    subscription_id: 1,
    path: 'subscriptions/1/payments',
    request: { operation_id: operationId, collector_confirmed: true, amount: '50', currency: 'ILS', payment_method: 'cash' },
    summary: 'دفعة 50 ILS من مشترك 1',
    context: { full_name: 'مشترك 1' },
    saved_at: '2026-12-14T08:00:00.000Z',
  };
}

describe('unconfirmed money (MOBILE-APP.md 6.3)', () => {
  it('sends a recorded payment once and keeps nothing on the phone', async () => {
    const db = await memoryDb();
    const { api, request } = fakeApi(() => ({ id: 77, balance_after: '0.00' }));

    const outcome = await submitMoney(db, api, payment('op-1'));

    expect(outcome).toEqual({ status: 'recorded', result: { id: 77, balance_after: '0.00' } });
    expect(request).toHaveBeenCalledWith('subscriptions/1/payments', { method: 'POST', body: payment('op-1').request });
    expect(await listPendingMoney(db, 5)).toEqual([]);
  });

  it('keeps an unanswered payment and sends the very same body again', async () => {
    const db = await memoryDb();
    const lost = fakeApi(() => {
      throw new ApiError({ status: 502, code: 'server_error', message: 'خطأ.' });
    });

    expect(await submitMoney(db, lost.api, payment('op-1'))).toEqual({ status: 'unconfirmed', error: null });
    const kept = await findPendingMoney(db, 5, 'payment', 1);
    expect(kept).toEqual(payment('op-1'));
    expect(await listPendingMoney(db, 6)).toEqual([]);

    const online = fakeApi(() => ({ id: 77 }));
    expect((await submitMoney(db, online.api, kept!)).status).toBe('recorded');
    expect(online.request.mock.calls[0][1].body).toEqual(payment('op-1').request);
    expect(await listPendingMoney(db, 5)).toEqual([]);
  });

  it('takes a success it cannot read as unconfirmed', async () => {
    const db = await memoryDb();
    const { api } = fakeApi(() => {
      throw new ApiError({ status: 201, code: 'server_error', message: 'غير مفهوم.' });
    });

    expect(await submitMoney(db, api, payment('op-1'))).toEqual({ status: 'unconfirmed', error: null });
    expect(await listPendingMoney(db, 5)).toHaveLength(1);
  });

  it('forgets only a definitive refusal (422, 409 operation_conflict), so the corrected one gets a new operation_id', async () => {
    for (const refusal of [
      new ApiError({ status: 409, code: 'operation_conflict', message: 'تعارض.' }),
      new ApiError({ status: 422, code: 'validation_failed', message: 'المبلغ غير صالح.' }),
    ]) {
      const db = await memoryDb();
      const { api } = fakeApi(() => {
        throw refusal;
      });

      expect(await submitMoney(db, api, payment('op-1'))).toEqual({ status: 'refused', error: refusal });
      expect(await listPendingMoney(db, 5)).toEqual([]);
    }
  });

  it('keeps the payment on answers that prove nothing about the first send (401, 403, 423, 426, 429)', async () => {
    for (const [status, code] of [
      [401, 'unauthenticated'],
      [403, 'forbidden'],
      [423, 'tenant_read_only'],
      [426, 'upgrade_required'],
      [429, 'rate_limited'],
    ] as const) {
      const db = await memoryDb();
      const error = new ApiError({ status, code, message: 'لا.' });
      const { api } = fakeApi(() => {
        throw error;
      });

      expect(await submitMoney(db, api, payment('op-1'))).toEqual({ status: 'unconfirmed', error });
      expect(await listPendingMoney(db, 5)).toEqual([payment('op-1')]);
    }
  });

  it('waits while the first send is still running, then resends the same body', async () => {
    const db = await memoryDb();
    const inProgress = new ApiError({ status: 409, code: 'operation_in_progress', message: 'ما زالت قيد التنفيذ.', retryAfter: 2 });
    let calls = 0;
    const { api, request } = fakeApi(() => {
      calls++;
      if (calls < 3) {
        throw inProgress;
      }
      return { id: 77 };
    });
    const sleep = jest.fn(async (seconds: number) => {
      void seconds;
    });

    expect(await submitMoney(db, api, payment('op-1'), sleep)).toEqual({ status: 'recorded', result: { id: 77 } });
    expect(sleep.mock.calls).toEqual([[2], [2]]);
    expect(request.mock.calls.map(([, options]) => options.body)).toEqual([payment('op-1').request, payment('op-1').request, payment('op-1').request]);
  });

  it('keeps the payment unconfirmed when the first send is still running after the waits', async () => {
    const db = await memoryDb();
    const inProgress = new ApiError({ status: 409, code: 'operation_in_progress', message: 'ما زالت قيد التنفيذ.', retryAfter: 2 });
    const { api } = fakeApi(() => {
      throw inProgress;
    });

    expect(await submitMoney(db, api, payment('op-1'), async () => undefined)).toEqual({ status: 'unconfirmed', error: inProgress });
    expect(await listPendingMoney(db, 5)).toHaveLength(1);
  });

  it('reads 409 operation_in_progress as its own code, not as a conflict', () => {
    const error = parseApiError(409, { message: 'قيد التنفيذ.', code: 'operation_in_progress', retry_after: 2 });
    expect(error.code).toBe('operation_in_progress');
    expect(error.isDefinitiveRefusal).toBe(false);
  });

  it('can be discarded after checking today’s payments', async () => {
    const db = await memoryDb();
    await submitMoney(db, fakeApi(() => Promise.reject(ApiError.network())).api, payment('op-1'));

    await forgetPendingMoney(db, 'op-1');

    expect(await listPendingMoney(db, 5)).toEqual([]);
  });
});
