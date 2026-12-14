import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import { fireEvent, screen, waitFor } from '@testing-library/react-native';
import { useLocalSearchParams } from 'expo-router';

import AdjustmentScreen from '../app/(app)/collections/[id]/adjust';
import SubscriberMessagesScreen from '../app/(app)/collections/[id]/messages';
import PhoneScreen from '../app/(app)/collections/[id]/phone';
import ReceiptScreen from '../app/(app)/collections/[id]/receipt/[tx]';
import StatementScreen from '../app/(app)/collections/[id]/statement';
import BrowseSubscribersScreen from '../app/(app)/collections/browse';
import CollectorSummaryScreen from '../app/(app)/collections/summary';
import { ApiError } from '@/api/errors';
import type { ChargeType, Screen, SubscriptionDetail } from '@/api/types';
import { openDatabase } from '@/db/database';
import type { Db } from '@/db/types';
import { adjustmentRequest, allowedAdjustKinds, type AdjustForm } from '@/money/adjustment';
import { subscriberLinks } from '@/screens/subscriberLinks';
import { isValidPhone } from '@/subscriptions/phone';
import { listPendingMoney, submitMoney } from '@/sync/moneySubmitter';
import { fakeApi } from './support/fakeApi';
import { memoryDb } from './support/memoryDb';
import { me, mockServer, renderScreen, signedIn } from './support/screens';

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

let db: Db;
beforeEach(async () => {
  db = await memoryDb();
  jest.mocked(openDatabase).mockResolvedValue(db);
  signedIn();
  jest.mocked(useLocalSearchParams).mockReturnValue({ id: '1' });
});

const chargeTypes: ChargeType[] = [
  { value: 'penalty', label: 'غرامة', usual_amount: null, needs_reason: true },
  { value: 'minimum_charge', label: 'حد أدنى', usual_amount: '15.00', needs_reason: false },
];

function detail(overrides: Partial<SubscriptionDetail['permissions']> = {}, messaging: SubscriptionDetail['messaging'] = { can_send: true, can_view_history: true, sms_available: true }): SubscriptionDetail {
  return {
    subscription: { id: 1, full_name: 'محمد سالم', account_number: 'A-100', balance: '150.00', status: 'active', phone: '0599123456' },
    transactions: [],
    last_payment: { id: 55, subscription: 'محمد سالم', amount: '30', currency: 'ILS', amount_in_shekels: '30.00', payment_method: 'cash', recorded_at: '2026-12-14T10:00:00Z' },
    permissions: { add_charge: true, add_discount: false, add_clearing: true, update_phone: true, view_statement: true, view_history: true, ...overrides },
    charge_types: chargeTypes,
    messaging,
  };
}

const form = (overrides: Partial<AdjustForm>): AdjustForm => ({ kind: 'charge', chargeType: 'penalty', amount: '20', notes: '', voucher: '', confirmOverBalance: false, ...overrides });

describe('adjustment, phone and link rules', () => {
  it('offers only the kinds the page allows', () => {
    expect(allowedAdjustKinds(detail().permissions)).toEqual(['charge', 'clearing']);
    expect(allowedAdjustKinds(detail({ add_charge: false, add_clearing: false }).permissions)).toEqual([]);
  });

  it('builds each request with its own rules', () => {
    expect(adjustmentRequest(form({}), chargeTypes)).toEqual({ problem: 'اكتب السبب.' });
    expect(adjustmentRequest(form({ notes: 'تأخير' }), chargeTypes)).toEqual({ path: 'charges', request: { type: 'penalty', amount: '20', notes: 'تأخير' } });
    // The minimum charge is the subscriber's own minimum payment, as the server requires.
    expect(adjustmentRequest(form({ chargeType: 'minimum_charge', amount: '1' }), chargeTypes, '25.00')).toEqual({ path: 'charges', request: { type: 'minimum_charge', amount: '25.00', notes: null } });
    expect(adjustmentRequest(form({ kind: 'discount', amount: '5.5' }), chargeTypes)).toEqual({ path: 'discounts', request: { method: 'shekel', value: '5.5', notes: null } });
    expect(adjustmentRequest(form({ kind: 'clearing', amount: '10' }), chargeTypes)).toEqual({ problem: 'اكتب السبب.' });
    expect(adjustmentRequest(form({ kind: 'clearing', amount: '10', notes: 'صيانة', confirmOverBalance: true }), chargeTypes)).toEqual({
      path: 'clearings',
      request: { amount: '10', notes: 'صيانة', manual_voucher_number: null, confirm_over_balance: true },
    });
    expect(adjustmentRequest(form({ kind: 'discount', amount: '0' }), chargeTypes)).toEqual({ problem: 'أدخل مبلغًا أكبر من صفر بخانتين عشريتين على الأكثر.' });
  });

  it('checks a mobile number as the server does', () => {
    expect(isValidPhone('0599123456')).toBe(true);
    expect(isValidPhone('0569123456')).toBe(true);
    expect(isValidPhone('0579123456')).toBe(false);
    expect(isValidPhone('059912345')).toBe(false);
  });

  it('links only to pages the screens and the page permissions both allow', () => {
    const all: Screen[] = ['subscriptions.statement', 'collections.history', 'collections.adjustment', 'subscriptions.browse', 'messages.send', 'messages.history', 'payments.receipt'].map((key) => ({ key, phase: '5b' }));
    expect(subscriberLinks(detail(), all).map((link) => link.label)).toEqual(['كشف الحساب', 'الحركات المالية', 'تحميل أو خصم أو مقاصة', 'تعديل رقم الجوال', 'الرسائل', 'وصل آخر دفعة']);
    expect(subscriberLinks(detail(), [])).toEqual([]);
    expect(subscriberLinks(detail({ view_statement: false, view_history: false, add_charge: false, add_clearing: false, update_phone: false }, { can_send: false, can_view_history: false }), all).map((link) => link.label)).toEqual(['وصل آخر دفعة']);
  });
});

describe('browse (M04)', () => {
  it('sends the filters with the search', async () => {
    const server = mockServer({ 'GET subscriptions': () => ({ body: { data: [{ id: 1, full_name: 'محمد سالم', account_number: 'A-100', balance: '150.00', status: 'active', status_label: 'نشط' }], meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 } } }) });

    await renderScreen(<BrowseSubscribersScreen />);
    expect(await screen.findByText('محمد سالم')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('radio', { name: 'عليه' }));

    await waitFor(() => expect(server.mock.calls.some(([url]) => String(url).includes('status=active') && String(url).includes('balance=owing'))).toBe(true));
  });
});

describe('statement and receipt (M02, M03)', () => {
  const statement = {
    subscription: { id: 1, full_name: 'محمد سالم', account_number: 'A-100' },
    summary: { balance: '70.00', charged: '100.00', paid: '30.00', payments_count: 1, discounted: '0.00', cleared: '0.00' },
    entries: [{ id: 55, date: '2026-12-14', type: 'payment', type_label: 'دفعة', amount: '30.00', is_credit: true, balance: '70.00', has_receipt: true, voucher_number: 'V-9' }],
    abilities: {},
  };

  it('shows the totals and links a receipt only with the receipt screen', async () => {
    mockServer({ 'GET subscriptions/1/statement': () => ({ body: statement }) });
    signedIn(me({ screens: [{ key: 'subscriptions.statement', phase: '5b' }, { key: 'payments.receipt', phase: '5b' }] }));

    const first = await renderScreen(<StatementScreen />);
    expect(await screen.findByLabelText('الرصيد: 70.00 ₪')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'الوصل: دفعة' })).toBeOnTheScreen();
    await first.unmount();

    signedIn(me({ screens: [{ key: 'subscriptions.statement', phase: '5b' }] }));
    await renderScreen(<StatementScreen />);
    expect(await screen.findByText('دفعة')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'الوصل: دفعة' })).toBeNull();
  });

  it('shows a receipt from the server', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ id: '1', tx: '55' });
    mockServer({
      'GET subscriptions/1/payments/55/receipt': () => ({
        body: { subscription: { id: 1, full_name: 'محمد سالم', account_number: 'A-100' }, receipt: { id: 55, voucher_number: 'V-9', date: '2026-12-14', amount: '30.00', currency: 'ILS', currency_label: 'شيكل', payment_method_label: 'نقد', balance_after: '70.00' }, printed_by: 'أبو أحمد' },
      }),
    });

    await renderScreen(<ReceiptScreen />);

    expect(await screen.findByLabelText('نقد: 30.00 شيكل')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'مشاركة نص الوصل' })).toBeOnTheScreen();
  });
});

describe('collector summary (M15)', () => {
  it("shows today's total and what waits for the collector", async () => {
    mockServer({
      'GET collections/summary': () => ({
        body: { today: { date: '2026-12-14', count: 1, total: '30.00', cash: '30.00', transfers: '0.00', payments: [] }, recent_days: [], started: true, current_boxes: [], needs_action: 1, pending_count: 0 },
      }),
    });

    await renderScreen(<CollectorSummaryScreen />);

    expect(await screen.findByLabelText('تحصيل اليوم: 30.00 ₪')).toBeOnTheScreen();
    expect(screen.getByText('1 صندوق بانتظار تأكيدك')).toBeOnTheScreen();
  });
});

describe('adjustment (F14)', () => {
  it('asks first, keeps an unanswered clearing and asks for the over-balance confirmation the server wants', async () => {
    let answer: 'refuse' | 'lose' = 'refuse';
    const posts: Record<string, unknown>[] = [];
    mockServer({
      'GET subscriptions/1': () => ({ body: detail() }),
      'POST subscriptions/1/clearings': (body) => {
        posts.push(body as Record<string, unknown>);
        return answer === 'refuse'
          ? { status: 422, body: { message: 'المقاصة أكبر من الرصيد.', code: 'validation_failed', errors: { confirm_over_balance: ['المقاصة أكبر من الرصيد.'] } } }
          : { status: 503, body: { message: 'مشغول.', code: 'server_error' } };
      },
    });

    await renderScreen(<AdjustmentScreen />);
    await fireEvent.press(await screen.findByRole('radio', { name: 'مقاصة' }));
    expect(screen.queryByRole('radio', { name: 'خصم' })).toBeNull();
    await fireEvent.changeText(screen.getByLabelText('المبلغ (₪)'), '200');
    await fireEvent.changeText(screen.getByLabelText('السبب أو الملاحظات'), 'صيانة الشبكة');
    await fireEvent.press(screen.getByRole('button', { name: 'متابعة' }));
    expect(posts).toEqual([]);
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد التسجيل' }));

    await fireEvent.press(await screen.findByRole('checkbox', { name: 'المقاصة أكبر من الرصيد المستحق، وأؤكدها' }));
    answer = 'lose';
    await fireEvent.press(screen.getByRole('button', { name: 'متابعة' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد التسجيل' }));

    expect(await screen.findByText('لم يُؤكَّد التنفيذ')).toBeOnTheScreen();
    expect(posts[1]).toMatchObject({ confirm_over_balance: true });
    expect(posts[1].operation_id).not.toBe(posts[0].operation_id);
    const [kept] = await listPendingMoney(db, 5);
    expect(kept).toMatchObject({ kind: 'adjustment', path: 'subscriptions/1/clearings', operation_id: posts[1].operation_id });
  });
});

describe('adjustment form details', () => {
  it("locks a minimum charge to the subscriber's minimum payment, and shows a refusal under its field", async () => {
    const posts: Record<string, unknown>[] = [];
    mockServer({
      'GET subscriptions/1': () => ({ body: { ...detail(), subscription: { ...detail().subscription, minimum_payment: '25.00' } } }),
      'POST subscriptions/1/charges': (body) => {
        posts.push(body as Record<string, unknown>);
        return { status: 422, body: { message: 'السبب مطلوب.', code: 'validation_failed', errors: { notes: ['اكتب سبب الحد الأدنى.'] } } };
      },
    });

    await renderScreen(<AdjustmentScreen />);
    await fireEvent.press(await screen.findByRole('radio', { name: 'حد أدنى' }));
    expect(screen.getByLabelText('المبلغ (₪)').props.value).toBe('25.00');
    expect(screen.getByText('مبلغ الحد الأدنى ثابت من إعدادات الشركة.')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'متابعة' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد التسجيل' }));

    // The reason shows under the notes field (and in the refusal notice).
    expect(await screen.findAllByText('اكتب سبب الحد الأدنى.')).toHaveLength(2);
    expect(posts[0]).toMatchObject({ type: 'minimum_charge', amount: '25.00' });
  });
});

describe('phone (M04)', () => {
  it('saves a valid number after confirmation', async () => {
    const patches: unknown[] = [];
    mockServer({
      'GET subscriptions/1': () => ({ body: detail() }),
      'PATCH subscriptions/1/phone': (body) => {
        patches.push(body);
        return { body: { id: 1, phone: '0569000000' } };
      },
    });

    await renderScreen(<PhoneScreen />);
    await fireEvent.changeText(await screen.findByLabelText('رقم الجوال'), '٠٥٦٩٠٠٠٠٠');
    expect(screen.getByRole('button', { name: 'حفظ الرقم' })).toBeDisabled();
    await fireEvent.changeText(screen.getByLabelText('رقم الجوال'), '0569000000');
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ الرقم' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد الحفظ' }));

    expect(await screen.findByText('حُفظ رقم الجوال.')).toBeOnTheScreen();
    expect(patches).toEqual([{ phone: '0569000000', operation_id: expect.any(String) }]);
  });
});

describe('messages (F17, F18)', () => {
  it('resends an unanswered message with the same operation_id, never a second one', async () => {
    let online = false;
    const posts: { operation_id: string; body: string }[] = [];
    mockServer({
      'GET subscriptions/1': () => ({ body: detail() }),
      'GET subscriptions/1/messages': () => ({ body: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } } }),
      'POST subscriptions/1/messages': (body) => {
        posts.push(body as { operation_id: string; body: string });
        return online ? { status: 201, body: { id: 9, status: 'sent' } } : { status: 502, body: { message: 'خطأ.', code: 'server_error' } };
      },
    });

    await renderScreen(<SubscriberMessagesScreen />);
    await fireEvent.changeText(await screen.findByLabelText('نص الرسالة'), 'تذكير بالدفع');
    await fireEvent.press(screen.getByRole('button', { name: 'إرسال الرسالة' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد الإرسال' }));
    online = true;
    await fireEvent.press(await screen.findByRole('button', { name: 'أعد المحاولة بنفس البيانات' }));

    expect(await screen.findByText('أُرسلت الرسالة (sent).')).toBeOnTheScreen();
    expect(posts).toHaveLength(2);
    expect(posts[1]).toEqual(posts[0]);
  });

  it('offers no sending when SMS is off or the user may not send', async () => {
    mockServer({
      'GET subscriptions/1': () => ({ body: detail({}, { can_send: true, can_view_history: true, sms_available: false }) }),
      'GET subscriptions/1/messages': () => ({ body: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } } }),
    });

    await renderScreen(<SubscriberMessagesScreen />);

    expect(await screen.findByText('الرسائل غير مفعّلة لشركتك.')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'إرسال الرسالة' })).toBeNull();
  });
});

describe('a kept adjustment after the app was closed', () => {
  it('comes back saying what it is, and is resent unchanged', async () => {
    const request = { operation_id: 'op-adj', type: 'penalty', amount: '20', notes: 'تأخير' };
    await submitMoney(db, fakeApi(() => Promise.reject(ApiError.network())).api, {
      operation_id: 'op-adj',
      user_id: 5,
      kind: 'adjustment',
      subscription_id: 1,
      path: 'subscriptions/1/charges',
      request,
      summary: 'تحميل 20 ₪ على محمد سالم',
      context: null,
      saved_at: '2026-12-14T08:00:00Z',
    });
    const posts: unknown[] = [];
    mockServer({
      'GET subscriptions/1': () => ({ body: detail() }),
      'POST subscriptions/1/charges': (body) => {
        posts.push(body);
        return { status: 201, body: { id: 3, type: 'penalty', amount: '20.00', voucher_number: null, balance_after: '170.00' } };
      },
    });

    await renderScreen(<AdjustmentScreen />);
    expect(await screen.findByText(/تحميل 20 ₪ على محمد سالم/)).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'أعد المحاولة بنفس البيانات' }));

    await waitFor(() => expect(posts).toEqual([request]));
    expect(await listPendingMoney(db, 5)).toEqual([]);
  });
});
