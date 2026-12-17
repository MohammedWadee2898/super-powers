import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { fireEvent, screen, waitFor } from '@testing-library/react-native';
import { router, useLocalSearchParams } from 'expo-router';

import ReadingBoxScreen from '../app/(app)/readings/box/[box]';
import ReadingQueueScreen from '../app/(app)/readings/queue';
import SubscriberScreen from '../app/(app)/collections/[id]/index';
import PaymentScreen from '../app/(app)/collections/[id]/pay';
import CompanyCodeScreen from '../app/(onboarding)/company';
import type { PaymentInput, SubscriptionDetail } from '@/api/types';
import { resetClock } from '@/clock/trustedClock';
import { writeCache } from '@/db/cache';
import { openDatabase } from '@/db/database';
import { loadTenant } from '@/db/tenant';
import type { Db } from '@/db/types';
import { listQueue, saveReadings } from '@/readings/queue';
import type { Roster } from '@/readings/roster';
import { listPendingMoney } from '@/sync/moneySubmitter';
import { memoryDb } from './support/memoryDb';
import { API, mockServer, renderScreen, signedIn, typeOnKeypad } from './support/screens';

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

let db: Db;

beforeEach(async () => {
  db = await memoryDb();
  jest.mocked(openDatabase).mockResolvedValue(db);
  signedIn();
});
afterEach(resetClock);

function roster(open: boolean): Roster {
  const hour = 3_600_000;
  return {
    assignment_roster_version: 1,
    next_reading: null,
    week_start: '2026-12-10',
    week_end: '2026-12-16',
    reading_date: '2026-12-14',
    entry_starts_at: new Date(Date.now() - (open ? hour : -hour)).toISOString(),
    entry_ends_at: new Date(Date.now() + (open ? hour : 2 * hour)).toISOString(),
    can_record_readings_now: open,
    subscribers: [1, 2].map((id) => ({
      id,
      full_name: `مشترك ${id}`,
      account_number: `A${id}`,
      previous_reading: '100',
      current_reading: null,
      reading_status: null,
      recent_readings: [{ week_start: '2026-12-03', current_reading: '100', consumption: '10' }],
      meter_box_id: 7,
      meter_box_name: 'طبلون السوق',
      meter_box_number: 'B7',
      meter_box_location: null,
      sub_area_id: null,
      sub_area_name: 'السوق',
      assignment_id: 9,
      assignment_version: 1,
      authorization: 'payload.sig',
    })),
  };
}

describe('reading entry (F05), offline', () => {
  it('shows the verdict while typing and saves ready readings to the queue without the network', async () => {
    await writeCache(db, 'roster', roster(true));
    jest.mocked(useLocalSearchParams).mockReturnValue({ box: '7' });
    const server = mockServer({});

    await renderScreen(<ReadingBoxScreen />);
    await fireEvent.changeText(await screen.findByLabelText('القراءة الحالية — مشترك 1'), '95');
    expect(screen.getByText('أقل من السابقة (100)')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'حفظ القراءات الجاهزة (0)' })).toBeDisabled();

    await fireEvent.changeText(screen.getByLabelText('القراءة الحالية — مشترك 1'), '112');
    expect(screen.getByText('ضمن المعتاد')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ القراءات الجاهزة (1)' }));

    await waitFor(async () => expect(await listQueue(db, 5)).toHaveLength(1));
    expect((await listQueue(db, 5))[0]).toMatchObject({ subscription_id: 1, current_reading: '112', state: 'ready' });
    // Reading on the phone never touches the network, and nothing uploads on its own.
    expect(server.mock.calls.filter(([url]) => String(url).includes('sync'))).toEqual([]);
    expect(await screen.findByText(/حُفظت قراءة واحدة على الهاتف/)).toBeOnTheScreen();
  });

  it('skips subscribers already read when moving next or back, and keeps the card and its keys', async () => {
    const base = roster(true);
    const withThree = {
      ...base,
      subscribers: [1, 2, 3, 4].map((id) => ({ ...base.subscribers[0], id, full_name: `مشترك ${id}`, account_number: `A${id}`, reading_status: id === 2 || id === 3 ? ('approved' as const) : null })),
    };
    await writeCache(db, 'roster', withThree);
    jest.mocked(useLocalSearchParams).mockReturnValue({ box: '7' });
    mockServer({});

    await renderScreen(<ReadingBoxScreen />);
    await fireEvent.changeText(await screen.findByLabelText('القراءة الحالية — مشترك 1'), '112');
    expect(screen.getByRole('button', { name: 'السابق' })).toBeDisabled();
    await fireEvent.press(screen.getByRole('button', { name: 'التالي' }));

    // 2 and 3 were read before: the card moves on to 4 and still has its input and keys.
    expect(await screen.findByLabelText('القراءة الحالية — مشترك 4')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'التالي' })).toBeDisabled();
    await fireEvent.press(screen.getByRole('button', { name: 'السابق' }));
    expect(await screen.findByLabelText('القراءة الحالية — مشترك 1')).toBeOnTheScreen();
  });

  it('keeps the card on an open subscriber after the current one is saved', async () => {
    await writeCache(db, 'roster', roster(true));
    jest.mocked(useLocalSearchParams).mockReturnValue({ box: '7' });
    mockServer({});

    await renderScreen(<ReadingBoxScreen />);
    await fireEvent.changeText(await screen.findByLabelText('القراءة الحالية — مشترك 1'), '112');
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ القراءات الجاهزة (1)' }));

    expect(await screen.findByLabelText('القراءة الحالية — مشترك 2')).toBeOnTheScreen();
  });

  it('keeps entry closed outside the reading window', async () => {
    await writeCache(db, 'roster', roster(false));
    jest.mocked(useLocalSearchParams).mockReturnValue({ box: '7' });
    mockServer({});

    await renderScreen(<ReadingBoxScreen />);

    expect(await screen.findAllByText('الإدخال مغلق')).not.toHaveLength(0);
    expect(screen.queryByLabelText('القراءة الحالية — مشترك 1')).toBeNull();
  });
});

describe('reading queue (F06)', () => {
  it('sends only after the reader confirms, and shows a refused reading with its reason', async () => {
    await writeCache(db, 'roster', roster(true));
    await saveReadings(db, { userId: 5, weekStart: '2026-12-10', capturedAt: new Date(), readings: roster(true).subscribers.map((subscriber, index) => ({ subscriber, value: index === 0 ? '112' : '113' })) });
    const queued = await listQueue(db, 5);
    const server = mockServer({
      'POST reading-assignments/sync': (body) => ({
        body: {
          results: (body as { readings: { operation_id: string; subscription_id: number }[] }).readings.map((reading) =>
            reading.subscription_id === 1 ? { operation_id: reading.operation_id, status: 'accepted' } : { operation_id: reading.operation_id, status: 'rejected', issue: 'assignment_changed', message: 'نُقل الطبلون إلى قارئ آخر.' },
          ),
        },
      }),
    });

    await renderScreen(<ReadingQueueScreen />);
    await fireEvent.press(await screen.findByRole('button', { name: 'إرسال المحدد (2)' }));
    const uploads = () => server.mock.calls.filter(([url]) => String(url).endsWith('reading-assignments/sync'));
    expect(uploads()).toEqual([]);
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد الإرسال' }));

    expect(await screen.findByText('نُقل الطبلون إلى قارئ آخر.')).toBeOnTheScreen();
    const sent = JSON.parse(String(uploads()[0][1]?.body)) as { readings: { operation_id: string }[] };
    expect(sent.readings.map((reading) => reading.operation_id)).toEqual(queued.map((reading) => reading.operation_id));
    expect(await listQueue(db, 5)).toMatchObject([{ subscription_id: 2, state: 'error' }]);
    expect(screen.getByText('مرفوضة')).toBeOnTheScreen();
  });
});

const detail: SubscriptionDetail = {
  subscription: { id: 1, full_name: 'محمد سالم', account_number: 'A-100', meter_box_number: 'B7', balance: '150.00', status: 'active', status_label: 'فعّال' },
  last_reading: null,
  last_payment: null,
  transactions: [{ id: 3, date: '2026-12-07', type: 'consumption', type_label: 'استهلاك أسبوعي', amount: '40.00', is_credit: false, is_cancelled: false, balance_after: '150.00' }],
  permissions: { record_payment: true, record_split_payment: false, payment_methods: ['cash', 'bank_transfer'] },
};

describe('subscriber page (F10)', () => {
  it('shows the balance and the statement summary, with the payment key from its permissions', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ id: '1' });
    mockServer({ 'GET subscriptions/1': () => ({ body: detail }) });

    await renderScreen(<SubscriberScreen />);

    expect(await screen.findByText('استهلاك أسبوعي')).toBeOnTheScreen();
    expect(screen.getByLabelText('الرصيد المستحق: 150.00 ₪')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'تسجيل دفعة' })).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'حوالة موزّعة' })).toBeNull();
  });

  it('shows the last copy offline, read only (D4)', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ id: '1' });
    await writeCache(db, 'subscriber:1', detail);
    mockServer({});

    await renderScreen(<SubscriberScreen />);

    expect(await screen.findByText('عرض دون اتصال')).toBeOnTheScreen();
    expect(screen.getByText('استهلاك أسبوعي')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'تسجيل دفعة' })).toBeNull();
  });
});

describe('payment (F11)', () => {
  it('keeps an unanswered payment, resends it with the same operation_id and shows the receipt', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ id: '1' });
    let online = false;
    const server = mockServer({
      'GET subscriptions/1': () => ({ body: detail }),
      'POST subscriptions/1/payments': (body) => {
        if (!online) {
          return { status: 503, body: { message: 'الخادم مشغول.', code: 'server_error' } };
        }
        const request = body as PaymentInput;
        return { status: 201, body: { id: 77, subscription: 'محمد سالم', amount: request.amount, currency: 'ILS', amount_in_shekels: '50.00', payment_method: 'cash', recorded_at: '2026-12-14T10:00:00+02:00', voucher_number: 'V-9', balance_after: '100.00' } };
      },
    });

    await renderScreen(<PaymentScreen />);
    await fireEvent.press(await screen.findByRole('radio', { name: 'نقد' }));
    await typeOnKeypad('50');
    expect(screen.getByRole('button', { name: 'تسجيل الدفعة' })).toBeDisabled();
    await fireEvent.press(screen.getByRole('checkbox', { name: 'استلمت المبلغ وتأكدت من البيانات' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تسجيل الدفعة' }));

    expect(await screen.findByText('لم يُؤكَّد التسجيل')).toBeOnTheScreen();
    const [kept] = await listPendingMoney(db, 5);
    expect(kept.request).toMatchObject({ amount: '50', payment_method: 'cash', collector_confirmed: true });

    online = true;
    await fireEvent.press(screen.getByRole('button', { name: 'أعد الإرسال بنفس البيانات' }));

    expect(await screen.findByText('وصل دفعة')).toBeOnTheScreen();
    const posts = server.mock.calls.filter(([, init]) => init?.method === 'POST').map(([, init]) => JSON.parse(String(init?.body)) as PaymentInput);
    expect(posts).toHaveLength(2);
    expect(posts[1]).toEqual(posts[0]);
    expect(posts[1].operation_id).toBe(kept.operation_id);
    expect(screen.getByLabelText('الرصيد بعد الدفعة: 100.00 ₪')).toBeOnTheScreen();
    expect(await listPendingMoney(db, 5)).toEqual([]);
  });

  it('asks for the overpayment confirmation the server wants, then sends a new operation_id', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ id: '1' });
    const server = mockServer({
      'GET subscriptions/1': () => ({ body: detail }),
      'POST subscriptions/1/payments': (body) =>
        (body as PaymentInput).confirm_overpayment
          ? { status: 201, body: { id: 78, amount: '900', currency: 'ILS', amount_in_shekels: '900.00', payment_method: 'cash', recorded_at: '2026-12-14T10:00:00+02:00', balance_after: '-750.00' } }
          : { status: 422, body: { message: 'المبلغ أكبر بكثير من المستحق.', code: 'validation_failed', errors: { confirm_overpayment: ['المبلغ أكبر بكثير من المستحق.'] } } },
    });

    await renderScreen(<PaymentScreen />);
    await fireEvent.press(await screen.findByRole('radio', { name: 'نقد' }));
    await typeOnKeypad('900');
    await fireEvent.press(screen.getByRole('checkbox', { name: 'استلمت المبلغ وتأكدت من البيانات' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تسجيل الدفعة' }));

    await fireEvent.press(await screen.findByRole('checkbox', { name: 'المبلغ أكبر من المستحق، وأؤكد تسجيله' }));
    await fireEvent.press(screen.getByRole('checkbox', { name: 'استلمت المبلغ وتأكدت من البيانات' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تسجيل الدفعة' }));

    expect(await screen.findByText('وصل دفعة')).toBeOnTheScreen();
    const posts = server.mock.calls.filter(([, init]) => init?.method === 'POST').map(([, init]) => JSON.parse(String(init?.body)) as PaymentInput);
    expect(posts[1].confirm_overpayment).toBe(true);
    expect(posts[1].operation_id).not.toBe(posts[0].operation_id);
  });
});

describe('company code (F01)', () => {
  it('resolves the code on the platform, keeps the company and opens sign-in', async () => {
    const platformFetch = jest.fn(async (url: string) =>
      url.includes('tenants/resolve')
        ? new Response(JSON.stringify({ code: 'ma', name: 'شركة الكهرباء', status: 'active', api_base_url: API, brand_url: `${API}/brand` }), { status: 200 })
        : new Response(JSON.stringify({ logos: { icon: 'https://ma.example.test/storage/logo.png' } }), { status: 200 }),
    );
    globalThis.fetch = platformFetch as unknown as typeof fetch;

    await renderScreen(<CompanyCodeScreen />);
    await fireEvent.changeText(screen.getByLabelText('رمز الشركة'), ' MA ');
    await fireEvent.press(screen.getByRole('button', { name: 'متابعة' }));

    await waitFor(() => expect(router.replace).toHaveBeenCalledWith('/login'));
    expect(String(platformFetch.mock.calls[0][0])).toContain('tenants/resolve?code=ma');
    expect(await loadTenant(db)).toEqual({ code: 'ma', name: 'شركة الكهرباء', apiBaseUrl: API, logoUrl: 'https://ma.example.test/storage/logo.png' });
  });
});
