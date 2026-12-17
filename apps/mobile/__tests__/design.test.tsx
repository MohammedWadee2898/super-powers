import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import { fireEvent, screen, waitFor } from '@testing-library/react-native';
import { router, useLocalSearchParams, usePathname } from 'expo-router';

import SignedInLayout from '../app/(app)/_layout';
import PaymentScreen from '../app/(app)/collections/[id]/pay';
import HomeScreen from '../app/(app)/home';
import MoreScreen from '../app/(app)/more';
import ReadingBoxScreen from '../app/(app)/readings/box/[box]';
import { appApi } from '@/api/appClient';
import type { Me, SubscriptionDetail } from '@/api/types';
import { writeCache } from '@/db/cache';
import { openDatabase } from '@/db/database';
import type { Db } from '@/db/types';
import { enterAmountKey } from '@/money/amounts';
import { quickAmounts } from '@/money/quickAmounts';
import type { Roster } from '@/readings/roster';
import { tabOf, tabsFor } from '@/screens/tabs';
import { useSessionStore } from '@/store/session';
import { ListRow, ReadingCard } from '@/ui';
import { phraseParts, rtlLine } from '@/ui/Phrase';
import { memoryDb } from './support/memoryDb';
import { me, mockServer, renderScreen, signedIn } from './support/screens';

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

let db: Db;
beforeEach(async () => {
  db = await memoryDb();
  jest.mocked(openDatabase).mockResolvedValue(db);
  signedIn();
  jest.mocked(router.replace).mockClear();
  jest.mocked(usePathname).mockReturnValue('/home');
});

const screensOf = (...keys: string[]) => keys.map((key) => ({ key, phase: '5a' as const }));
const withRole = (role: string, ...keys: string[]): Me => me({ user: { id: 5, name: 'س', username: 'u', role }, screens: screensOf(...keys) });

describe('the bottom tabs', () => {
  it('give a collector home, collections, readings and more', () => {
    expect(tabsFor(withRole('collector', 'collections.search', 'readings.entry')).map((tab) => tab.label)).toEqual(['الرئيسية', 'التحصيل', 'القراءات', 'المزيد']);
  });

  it('give an admin home, subscribers, boxes and more, falling back when a screen is missing', () => {
    expect(tabsFor(withRole('branch_admin', 'subscriptions.browse', 'cash_boxes.branch')).map((tab) => tab.href)).toEqual(['/home', '/collections/browse', '/cash-boxes/branch', '/more']);
    expect(tabsFor(withRole('accountant', 'collections.search', 'cash_boxes.mine')).map((tab) => tab.href)).toEqual(['/home', '/collections', '/cash-box', '/more']);
  });

  it('leave out a tab whose screen the server does not list', () => {
    expect(tabsFor(withRole('collector', 'readings.entry')).map((tab) => tab.key)).toEqual(['home', 'readings', 'more']);
    expect(tabOf('/readings', tabsFor(withRole('collector', 'readings.entry')))?.key).toBe('readings');
    expect(tabOf('/readings/queue', tabsFor(withRole('collector', 'readings.entry')))).toBeNull();
  });

  it('show on the tabs’ own screens, with the active one selected, and switch tabs', async () => {
    signedIn(withRole('collector', 'collections.search', 'readings.entry'));
    mockServer({});

    await renderScreen(<SignedInLayout />);

    expect(screen.getByRole('tab', { name: 'الرئيسية' }).props.accessibilityState.selected).toBe(true);
    await fireEvent.press(screen.getByRole('tab', { name: 'القراءات' }));
    expect(router.replace).toHaveBeenCalledWith('/readings');
  });

  it('hide on deeper screens', async () => {
    jest.mocked(usePathname).mockReturnValue('/collections/5/pay');
    mockServer({});

    await renderScreen(<SignedInLayout />);

    expect(screen.queryByRole('tab', { name: 'الرئيسية' })).toBeNull();
  });
});

describe('the status pills', () => {
  it('are always on top, with the connection the last request found and what waits on the phone', async () => {
    const answers = { 'GET me': () => ({ body: me() }) };
    mockServer(answers);
    useSessionStore.setState({ online: false });

    await renderScreen(<SignedInLayout />);
    expect(await screen.findByLabelText('متصل')).toBeOnTheScreen();
    expect(await screen.findByLabelText('0 بانتظار الإرسال')).toBeOnTheScreen();

    mockServer({});
    await appApi().request('me').catch(() => undefined);
    expect(await screen.findByLabelText('دون اتصال')).toBeOnTheScreen();
  });
});

describe('amounts', () => {
  it('offer half, one month and all of what is owed', () => {
    expect(quickAmounts('150.00', '40.00')).toEqual([
      { key: 'half', amount: '75.00' },
      { key: 'month', amount: '40.00' },
      { key: 'all', amount: '150.00' },
    ]);
    expect(quickAmounts('10.01', null)).toEqual([
      { key: 'half', amount: '5.01' },
      { key: 'all', amount: '10.01' },
    ]);
    expect(quickAmounts('-20.00', '40.00')).toEqual([]);
  });

  it('type 000 as three zeros, within the keypad limits', () => {
    expect(enterAmountKey('5', '000')).toBe('5000');
    expect(enterAmountKey('12.5', '000')).toBe('12.50');
    expect(enterAmountKey('', '000')).toBe('0');
  });

  it('fill the amount from a quick chip on the pay screen', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ id: '1' });
    const detail: SubscriptionDetail = {
      subscription: { id: 1, full_name: 'محمد سالم', account_number: 'A-100', balance: '150.00', status: 'active', minimum_payment: '40.00' },
      permissions: { record_payment: true, payment_methods: ['cash'] },
    };
    mockServer({ 'GET subscriptions/1': () => ({ body: detail }) });

    await renderScreen(<PaymentScreen />);
    await fireEvent.press(await screen.findByRole('button', { name: 'كل المستحق (150.00)' }));

    expect(screen.getByLabelText('المبلغ: 150.00 ₪')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'حذف رقم' }));
    expect(screen.getByLabelText('المبلغ: 150.0 ₪')).toBeOnTheScreen();
  });
});

describe('the amount keypad', () => {
  it('is laid out left to right like a phone keypad, whatever the page direction', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ id: '1' });
    const detail: SubscriptionDetail = {
      subscription: { id: 1, full_name: 'محمد سالم', account_number: 'A-100', balance: '150.00', status: 'active', minimum_payment: '40.00' },
      permissions: { record_payment: true, payment_methods: ['cash'] },
    };
    mockServer({ 'GET subscriptions/1': () => ({ body: detail }) });

    await renderScreen(<PaymentScreen />);
    const pad = await screen.findByTestId('amount-keypad');

    expect(pad.props.dir).toBe('ltr');
    expect(pad.props.style).toMatchObject({ direction: 'ltr' });
  });
});

describe('the home hero and more', () => {
  it("shows today's total in the hero", async () => {
    signedIn(withRole('collector', 'collections.search', 'collections.payment'));
    mockServer({ 'GET collections/today': () => ({ body: { total: '230.00', payment_methods: ['cash'], data: [] } }), 'GET notifications': () => ({ body: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 }, unread_count: 0 } }) });

    await renderScreen(<HomeScreen />);

    expect(await screen.findByLabelText('تحصيل اليوم: 230.00 ₪')).toBeOnTheScreen();
  });

  it("does not ask for today's collections of a role without the payment screen (it would be a 403)", async () => {
    signedIn(withRole('reader', 'collections.search', 'readings.entry'));
    const server = mockServer({ 'GET notifications': () => ({ body: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 }, unread_count: 0 } }) });

    await renderScreen(<HomeScreen />);
    await screen.findByText('أهلًا س');

    expect(server.mock.calls.filter(([url]) => String(url).includes('collections/today'))).toEqual([]);
  });

  it('lists in «المزيد» the screens without a tab of their own', async () => {
    signedIn(withRole('collector', 'collections.search', 'readings.entry', 'readings.weekly', 'cash_boxes.mine'));
    mockServer({});

    await renderScreen(<MoreScreen />);

    expect(screen.getByRole('button', { name: 'القراءات الأسبوعية' })).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'صندوقي' })).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'التحصيل' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'إدخال القراءات' })).toBeNull();
  });
});

describe('the reading card', () => {
  it('steps through the box with progress dots, starting on the first still to read', async () => {
    const hour = 3_600_000;
    const subscriber = (id: number, overrides: Partial<Roster['subscribers'][number]> = {}) => ({
      id,
      full_name: `مشترك ${id}`,
      account_number: `A${id}`,
      previous_reading: '100',
      current_reading: null,
      reading_status: null,
      recent_readings: [],
      meter_box_id: 7,
      meter_box_name: null,
      meter_box_number: 'B7',
      meter_box_location: null,
      sub_area_id: null,
      sub_area_name: null,
      assignment_id: 9,
      assignment_version: 1,
      authorization: 'sig',
      ...overrides,
    });
    await writeCache(db, 'roster', {
      assignment_roster_version: 1,
      next_reading: null,
      week_start: '2026-12-10',
      week_end: '2026-12-16',
      reading_date: '2026-12-14',
      entry_starts_at: new Date(Date.now() - hour).toISOString(),
      entry_ends_at: new Date(Date.now() + hour).toISOString(),
      can_record_readings_now: true,
      subscribers: [subscriber(1, { reading_status: 'approved', current_reading: '110' }), subscriber(2), subscriber(3)],
    } satisfies Roster);
    jest.mocked(useLocalSearchParams).mockReturnValue({ box: '7' });
    mockServer({});

    await renderScreen(<ReadingBoxScreen />);

    expect(await screen.findByLabelText('القراءة الحالية — مشترك 2')).toBeOnTheScreen();
    expect(screen.getByLabelText('قُرئ 1 من 3')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'التالي' }));
    await waitFor(() => expect(screen.getByLabelText('القراءة الحالية — مشترك 3')).toBeOnTheScreen());
    await fireEvent.press(screen.getByRole('button', { name: 'فتح مشترك 2' }));
    expect(screen.getByLabelText('القراءة الحالية — مشترك 2')).toBeOnTheScreen();
  });
});

describe('separated values', () => {
  it('lays out each value whole, followed by «،» except the last, and reads them as one phrase', async () => {
    expect(phraseParts('أ · ب\nج')).toEqual([['أ', 'ب'], ['ج']]);
    expect(rtlLine('⁦G-1⁩ · أ')).toBe('‏⁦G-1⁩ · أ');
    expect(rtlLine('أ')).toBe('أ');

    await renderScreen(<ListRow title="فاطمة" detail={'⁦G-1022⁩ · السابقة: ⁦920⁩ · ⁦951.5⁩'} />);
    expect(screen.getByText('‏⁦G-1022⁩،')).toBeOnTheScreen();
    expect(screen.getByText('السابقة: ⁦920⁩،')).toBeOnTheScreen();
    expect(screen.getByText('‏⁦951.5⁩')).toBeOnTheScreen();
    expect(screen.getByLabelText('⁦G-1022⁩، السابقة: ⁦920⁩، ⁦951.5⁩')).toBeOnTheScreen();
  });

  it('shows the previous reading apart from its label in the reading card', async () => {
    await renderScreen(<ReadingCard title="فاطمة" detail="⁦G-1022⁩" previous={{ label: 'القراءة السابقة', value: '⁦920⁩' }} inputLabel="القراءة الحالية" value="" onChangeText={() => undefined} verdict={null} />);
    expect(screen.getByLabelText('القراءة السابقة: ⁦920⁩')).toBeOnTheScreen();
    expect(screen.getByText('⁦920⁩')).toBeOnTheScreen();
  });
});
