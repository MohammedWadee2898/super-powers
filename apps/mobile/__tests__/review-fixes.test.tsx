import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import { act, fireEvent, renderHook, screen, waitFor } from '@testing-library/react-native';
import { useLocalSearchParams } from 'expo-router';

import SplitPaymentScreen from '../app/(app)/collections/[id]/split';
import SubscriberScreen from '../app/(app)/collections/[id]/index';
import PaymentScreen from '../app/(app)/collections/[id]/pay';
import { endSession } from '@/api/appClient';
import { queryClient, scopedQueryHash } from '@/api/queryClient';
import type { PaymentInput, SplitPaymentInput, SubscriptionDetail } from '@/api/types';
import { openDatabase } from '@/db/database';
import type { Db } from '@/db/types';
import { useOneAtATime } from '@/hooks/useOneAtATime';
import { useTenantStore } from '@/store/tenant';
import { listPendingMoney, submitMoney } from '@/sync/moneySubmitter';
import { ApiError } from '@/api/errors';
import { fakeApi } from './support/fakeApi';
import { memoryDb } from './support/memoryDb';
import { me, mockServer, renderScreen, signedIn, testQueryClient } from './support/screens';

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

let db: Db;

beforeEach(async () => {
  db = await memoryDb();
  jest.mocked(openDatabase).mockResolvedValue(db);
  signedIn();
});

const detail: SubscriptionDetail = {
  subscription: { id: 1, full_name: 'محمد سالم', account_number: 'A-100', balance: '150.00', status: 'active' },
  transactions: [],
  permissions: { record_payment: true, record_split_payment: true, payment_methods: ['cash', 'bank_transfer'] },
};

const posts = (server: ReturnType<typeof mockServer>) => server.mock.calls.filter(([, init]) => init?.method === 'POST');

describe('a refused resend of an unconfirmed split (H2)', () => {
  it('leaves the unconfirmed mode, so the next send needs the confirmations again', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ id: '1' });
    const request: SplitPaymentInput = {
      operation_id: 'op-split',
      collector_confirmed: true,
      total_amount: '100',
      bank_name: 'بنك فلسطين',
      sender_name: 'أحمد',
      reference_number: 'TRX-1',
      parts: [
        { subscription_id: 1, amount: '60' },
        { subscription_id: 2, amount: '40' },
      ],
    };
    await submitMoney(db, fakeApi(() => Promise.reject(ApiError.network())).api, {
      operation_id: 'op-split',
      user_id: 5,
      kind: 'split',
      subscription_id: 1,
      path: 'split-payments',
      request,
      summary: 'حوالة موزّعة 100 ₪',
      context: { parts: [{ id: 1, full_name: 'محمد سالم', account_number: 'A-100' }, { id: 2, full_name: 'سالم', account_number: 'A-200' }] },
      saved_at: '2026-12-14T08:00:00Z',
    });
    const server = mockServer({
      'GET subscriptions/1': () => ({ body: detail }),
      'POST split-payments': () => ({ status: 422, body: { message: 'الرقم المرجعي مستخدم.', code: 'validation_failed', errors: { reference_number: ['الرقم المرجعي مستخدم.'] } } }),
    });

    await renderScreen(<SplitPaymentScreen />);
    await fireEvent.press(await screen.findByRole('button', { name: 'أعد الإرسال بنفس البيانات' }));

    expect(await screen.findByText('الرقم المرجعي مستخدم.')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'أعد الإرسال بنفس البيانات' })).toBeNull();
    expect(screen.getByRole('button', { name: 'تسجيل الحوالة' })).toBeDisabled();
    expect(screen.getByRole('checkbox', { name: 'استلمت المبلغ وتأكدت من البيانات' })).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'تسجيل الحوالة' }));
    expect(posts(server)).toHaveLength(1);
    expect(await listPendingMoney(db, 5)).toEqual([]);
  });
});

describe('a double tap (M1)', () => {
  it('runs one task at a time, and keeps the lock after a recorded payment until released', async () => {
    const { result } = await renderHook(() => useOneAtATime());
    let finish: () => void = () => undefined;
    const task = jest.fn(() => new Promise<boolean>((resolve) => (finish = () => resolve(true))));

    let first: Promise<void> = Promise.resolve();
    await act(async () => {
      // Two taps before any redraw: the second does nothing.
      first = result.current.run(task);
      void result.current.run(task);
    });
    expect(task).toHaveBeenCalledTimes(1);
    await act(async () => {
      finish();
      await first;
    });

    // Recorded: a late tap on the old form still does nothing.
    await act(async () => {
      await result.current.run(task);
    });
    expect(task).toHaveBeenCalledTimes(1);

    result.current.release();
    const next = jest.fn(async () => false);
    await act(async () => {
      await result.current.run(next);
      await result.current.run(next);
    });
    expect(next).toHaveBeenCalledTimes(2);
  });

  it('sends one payment while the first is still on its way', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ id: '1' });
    let release: () => void = () => undefined;
    const server = mockServer({
      'GET subscriptions/1': () => ({ body: detail }),
      'POST subscriptions/1/payments': (body) =>
        new Promise((resolve) => {
          release = () => resolve({ status: 201, body: { id: 77, amount: (body as PaymentInput).amount, currency: 'ILS', amount_in_shekels: '50.00', payment_method: 'cash', recorded_at: '2026-12-14T10:00:00Z', balance_after: '100.00' } });
        }),
    });

    await renderScreen(<PaymentScreen />);
    await fireEvent.press(await screen.findByRole('radio', { name: 'نقد' }));
    await fireEvent.changeText(screen.getByLabelText('المبلغ'), '50');
    await fireEvent.press(screen.getByRole('checkbox', { name: 'استلمت المبلغ وتأكدت من البيانات' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تسجيل الدفعة' }));
    await waitFor(() => expect(posts(server)).toHaveLength(1));
    await fireEvent.press(screen.getByRole('button', { name: 'جارٍ التسجيل…' }));
    release();

    expect(await screen.findByText('وصل دفعة')).toBeOnTheScreen();
    expect(posts(server)).toHaveLength(1);
  });
});

describe('the memory cache across users and companies (M2)', () => {
  it('keys every query by company and user', () => {
    const first = scopedQueryHash(['subscription', 12]);
    useTenantStore.getState().setTenant({ code: 'other', name: 'شركة أخرى', apiBaseUrl: 'https://other.example.test/api/v2', logoUrl: null });
    expect(scopedQueryHash(['subscription', 12])).not.toBe(first);
    signedIn(me({ user: { id: 6, name: 'قارئ', username: 'reader', role: 'collector' } }));
    expect(scopedQueryHash(['subscription', 12])).not.toBe(first);
  });

  it('empties it when the session ends', async () => {
    queryClient.setQueryData(['assignments'], { secret: 'roster of user A' });
    expect(queryClient.getQueryCache().getAll()).toHaveLength(1);

    await endSession(null);

    expect(queryClient.getQueryCache().getAll()).toHaveLength(0);
  });
});

describe('a subscriber page whose refresh failed (LOW)', () => {
  it('says it shows an older copy and offers no payment', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ id: '1' });
    const client = testQueryClient();
    client.setQueryData(['subscription', 1], detail, { updatedAt: Date.now() - 60_000 });
    mockServer({});

    await renderScreen(<SubscriberScreen />, client);

    expect(await screen.findByText('عرض دون اتصال')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'تسجيل دفعة' })).toBeNull();
  });
});
