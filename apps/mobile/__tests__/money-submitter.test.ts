import { describe, expect, it } from '@jest/globals';

import { ApiError } from '@/api/errors';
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

    expect(await submitMoney(db, lost.api, payment('op-1'))).toEqual({ status: 'unconfirmed' });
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

    expect(await submitMoney(db, api, payment('op-1'))).toEqual({ status: 'unconfirmed' });
    expect(await listPendingMoney(db, 5)).toHaveLength(1);
  });

  it('forgets a refused payment (a 409 conflict too), so the corrected one gets a new operation_id', async () => {
    const db = await memoryDb();
    const conflict = new ApiError({ status: 409, code: 'operation_conflict', message: 'تعارض.' });
    const { api } = fakeApi(() => {
      throw conflict;
    });

    expect(await submitMoney(db, api, payment('op-1'))).toEqual({ status: 'refused', error: conflict });
    expect(await listPendingMoney(db, 5)).toEqual([]);
  });

  it('can be discarded after checking today’s payments', async () => {
    const db = await memoryDb();
    await submitMoney(db, fakeApi(() => Promise.reject(ApiError.network())).api, payment('op-1'));

    await forgetPendingMoney(db, 'op-1');

    expect(await listPendingMoney(db, 5)).toEqual([]);
  });
});
