import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import { fireEvent, screen, waitFor } from '@testing-library/react-native';
import { router, useLocalSearchParams } from 'expo-router';

import AccountScreen from '../app/(app)/account';
import DisconnectionListScreen from '../app/(app)/disconnections/[list]';
import HomeScreen from '../app/(app)/home';
import DashboardScreen from '../app/(app)/manage/dashboard';
import BranchPerformanceScreen from '../app/(app)/manage/branches/index';
import FinancialReportScreen from '../app/(app)/manage/report';
import NotificationsScreen from '../app/(app)/notifications';
import type { DisconnectionItem } from '@/api/adminTypes';
import { queryClient, scopedQueryHash } from '@/api/queryClient';
import { switchWorkBranch } from '@/auth/session';
import { writeCache } from '@/db/cache';
import { openDatabase } from '@/db/database';
import type { Db } from '@/db/types';
import { canActOn, disconnectionFees } from '@/disconnections/fees';
import { ACTION_MESSAGES } from '@/i18n/actionMessages';
import { notificationText } from '@/i18n/notificationText';
import { validPeriod } from '@/lib/period';
import { useSessionStore } from '@/store/session';
import { memoryDb } from './support/memoryDb';
import { me, mockServer, renderScreen, signedIn, testQueryClient } from './support/screens';

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

let db: Db;
beforeEach(async () => {
  db = await memoryDb();
  jest.mocked(openDatabase).mockResolvedValue(db);
  signedIn();
});

const page = { meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 } };

describe('rules', () => {
  it('reads a period of two dates in order', () => {
    expect(validPeriod('2026-12-01', '2026-12-14')).toBe(true);
    expect(validPeriod('2026-12-14', '2026-12-01')).toBe(false);
    expect(validPeriod('2026-12', '2026-12-14')).toBe(false);
  });

  it('charges each ticked scheduled item its fee, the typed one when the user may change it', () => {
    const item = (id: number, overrides: Partial<DisconnectionItem> = {}) =>
      ({ id, subscription_id: id, name: `م${id}`, account_number: null, phone: null, meter_box_number: null, reason_label: '', scheduled_for: '2026-12-17', status: 'scheduled', status_label: '', is_overdue: false, balance: '0.00', is_paid: false, fee: null, warnings_count: 0, ...overrides }) as DisconnectionItem;
    const items = [item(1, { fee: '25.00' }), item(2), item(3, { status: 'disconnected' })];

    expect(canActOn(items[2])).toBe(false);
    expect(disconnectionFees(items, new Set([1, 2, 3]), null, '20.00')).toEqual({ fees: { 1: '25.00', 2: '20.00' }, total: '45.00' });
    expect(disconnectionFees(items, new Set([1, 2]), '10', '20.00')).toEqual({ fees: { 1: '10', 2: '10' }, total: '20.00' });
    expect(disconnectionFees(items, new Set([1]), 'abc', '20.00')).toBeNull();
  });

  it('words a notification as the website does, and keeps the same messages as the website', () => {
    expect(notificationText({ action: 'meter-readings-approved', subject: 'القراءات: 3' })).toEqual({ title: 'تم اعتماد القراءات بنجاح.', detail: 'القراءات: 3' });
    expect(notificationText({ action: 'something-new', subject: 'قائمة' })).toEqual({ title: 'قائمة', detail: null });
    // The server's wording first, then this build's copy.
    expect(notificationText({ action: 'something-new', label: 'تم شيء جديد.', subject: 'قائمة' })).toEqual({ title: 'تم شيء جديد.', detail: 'قائمة' });
    expect(notificationText({ action: 'meter-readings-approved', label: null, subject: null })).toEqual({ title: 'تم اعتماد القراءات بنجاح.', detail: null });
    // Node's own modules (no @types/node in this app); Jest runs from apps/mobile.
    // eslint-disable-next-line @typescript-eslint/no-require-imports
    const web = (require('fs') as { readFileSync: (path: string, encoding: string) => string }).readFileSync('../../resources/js/lib/actionMessages.js', 'utf8');
    for (const [key, text] of Object.entries(ACTION_MESSAGES)) {
      expect(web).toContain(`'${key}': '${text}'`);
    }
    expect(Object.keys(ACTION_MESSAGES)).toHaveLength((web.match(/^ {4}'[^']+': /gm) ?? []).length);
  });
});

describe('dashboard (M01)', () => {
  const dashboard = {
    scope: { company: false, label: 'فرع غزة' },
    filters: { days: 30 },
    periods: [7, 30, 90],
    sections: { collections: { total: '30.00', count: 1, cash: '30.00', transfers: '0.00', previous_total: '0.00', change: null, today: { total: '30.00', count: 1 } } },
    has_debts: true,
    has_latest_payments: false,
  };

  it('shows only the sections the server sent, and the debts when allowed', async () => {
    mockServer({
      'GET dashboard': () => ({ body: dashboard }),
      'GET dashboard/debts': () => ({ body: { total: '70.00', count: 1, older: '0.00', older_share: 0, top: [{ subscription_id: 1, name: 'محمد سالم', account_number: 'A-100', balance: '70.00', oldest_days: 40 }] } }),
    });

    await renderScreen(<DashboardScreen />);

    expect(await screen.findByLabelText('المحصّل في الفترة: 30.00 ₪')).toBeOnTheScreen();
    expect(await screen.findByText('محمد سالم')).toBeOnTheScreen();
    expect(screen.queryByText('المشتركون')).toBeNull();
    expect(screen.queryByText('آخر الدفعات')).toBeNull();
  });

  it('shows the last copy with its time when offline', async () => {
    await writeCache(db, 'dashboard:30', dashboard);
    mockServer({});

    await renderScreen(<DashboardScreen />);

    expect(await screen.findByText('عرض آخر نسخة محفوظة')).toBeOnTheScreen();
    expect(screen.getByLabelText('المحصّل في الفترة: 30.00 ₪')).toBeOnTheScreen();
  });
});

describe('financial report (M13)', () => {
  it('shows the flow and refuses dates in the wrong order', async () => {
    mockServer({
      'GET reports/summary': () => ({
        body: {
          filters: { from: '2026-12-14', to: '2026-12-14' },
          scope_label: 'فرع غزة',
          flow: { opening: '100.00', charges: [], charges_total: '0.00', credits: [{ type: 'payment', label: 'دفعة', count: 1, total: '30.00' }], credits_total: '30.00', closing: '70.00', change: '-30.00' },
          collections: { count: 1, total: '30.00', cash: '30.00', non_cash: '0.00', collectors: [] },
          comparison: { difference: '30.00', percentage: null },
        },
      }),
    });

    await renderScreen(<FinancialReportScreen />);
    expect(await screen.findByLabelText('الرصيد الختامي: 70.00')).toBeOnTheScreen();
    await fireEvent.changeText(screen.getByLabelText('من تاريخ (YYYY-MM-DD)'), '2027-01-01');

    expect(screen.getByRole('button', { name: 'عرض' })).toBeDisabled();
  });
});

describe('branch performance (M14)', () => {
  it('ranks the branches for the super admin', async () => {
    signedIn(me({ user: { id: 1, name: 'المدير', username: 'admin', role: 'super_admin', is_super_admin: true } }));
    mockServer({
      'GET branch-performance': () => ({
        body: { sort: 'revenue', summary: { branches: 2, charges_total: '0.00', collected_total: '30.00', owed: '70.00' }, branches: [{ id: 1, name: 'فرع غزة', rank: 1, charges_total: '100.00', collected_total: '30.00', owed: '70.00', subscriptions: 1, active_subscriptions: 1, week_entries: 1, today_entries: 1, staff: 3 }] },
      }),
    });

    await renderScreen(<BranchPerformanceScreen />);
    await fireEvent.press(await screen.findByRole('button', { name: '1. فرع غزة' }));

    expect(router.push).toHaveBeenCalledWith('/manage/branches/1');
  });

  it('asks for anyone else their own branch directly, never the redirecting list', async () => {
    const server = mockServer({
      'GET branch-performance/1': () => ({
        body: { branch: { id: 1, name: 'فرع غزة', rank: 1, charges_total: '100.00', collected_total: '30.00', owed: '70.00', subscriptions: 1, active_subscriptions: 1, week_entries: 1, today_entries: 1, staff: 3 }, team: [{ id: 2, name: 'أبو أحمد', role_label: 'محصّل', recorded_count: 4 }], daily_charges: [], daily_registrations: [], can_compare_branches: false },
      }),
    });

    await renderScreen(<BranchPerformanceScreen />);

    expect(await screen.findByText('أبو أحمد')).toBeOnTheScreen();
    expect(screen.queryByRole('radio', { name: 'الإيراد' })).toBeNull();
    expect(server.mock.calls.map(([url]) => String(url).split('?')[0])).toEqual(['https://ma.example.test/api/v2/branch-performance/1']);
  });
});

function listDetail(abilities: { warn?: boolean; execute?: boolean; change_fee?: boolean }, smsAvailable = true) {
  return {
    ...page,
    data: [{ id: 11, subscription_id: 1, name: 'محمد سالم', account_number: 'A-100', phone: '0599123456', meter_box_number: 'B1', reason_label: 'تأخر السداد', scheduled_for: '2026-12-17', status: 'scheduled', status_label: 'بانتظار القطع', is_overdue: true, balance: '70.00', is_paid: false, fee: null, warnings_count: 0 }],
    list: { id: 4, title: 'قائمة ديسمبر', branch_name: 'فرع غزة', is_closed: false },
    summary: {},
    abilities,
    usual_fee: '20.00',
    sms_available: smsAvailable,
    default_warning: 'عزيزنا المشترك {الاسم}',
  };
}

describe('disconnections (M16)', () => {
  beforeEach(() => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ list: '4' });
  });

  it('warns the ticked subscribers after confirmation', async () => {
    const posts: unknown[] = [];
    mockServer({
      'GET disconnection-lists/4': () => ({ body: listDetail({ warn: true, execute: true }) }),
      'POST disconnection-lists/4/items/warn': (body) => {
        posts.push(body);
        return { body: { batch_id: 1, channel: 'sms', succeeded: 1, failed: [] } };
      },
    });

    await renderScreen(<DisconnectionListScreen />);
    await fireEvent.press(await screen.findByRole('checkbox', { name: 'اختيار محمد سالم' }));
    expect(screen.getByText(/رسم القطع .*20\.00.* ₪ لكل مشترك\./)).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'إنذار المحدد (1)' }));
    expect(posts).toEqual([]);
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد' }));

    expect(await screen.findByText('تم لـ 1 مشترك.')).toBeOnTheScreen();
    expect(posts).toEqual([{ operation_id: expect.any(String), ids: [11], channel: 'sms', body: 'عزيزنا المشترك {الاسم}' }]);
  });

  it('confirms a disconnection with the typed fee when the user may change it', async () => {
    const posts: unknown[] = [];
    mockServer({
      'GET disconnection-lists/4': () => ({ body: listDetail({ execute: true, change_fee: true }) }),
      'POST disconnection-lists/4/items/confirm': (body) => {
        posts.push(body);
        return { body: { succeeded: 1, failed: [], fees_total: '15.00' } };
      },
    });

    await renderScreen(<DisconnectionListScreen />);
    await fireEvent.press(await screen.findByRole('checkbox', { name: 'اختيار محمد سالم' }));
    expect(screen.queryByRole('button', { name: 'إنذار المحدد (1)' })).toBeNull();
    await fireEvent.changeText(screen.getByLabelText('رسم القطع (₪)'), '15');
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد قطع المحدد (1)' }));
    expect(screen.getByText(/المجموع .*15\.00.* ₪/)).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد' }));

    await waitFor(() => expect(posts).toEqual([{ operation_id: expect.any(String), ids: [11], fees: { 11: '15' }, confirmed: true }]));
  });

  it('never sends a second warning after a lost answer, even after leaving the list', async () => {
    let online = false;
    const posts: { operation_id: string }[] = [];
    mockServer({
      'GET disconnection-lists/4': () => ({ body: listDetail({ warn: true }) }),
      'POST disconnection-lists/4/items/warn': (body) => {
        posts.push(body as { operation_id: string });
        return online ? { body: { batch_id: 1, channel: 'sms', succeeded: 1, failed: [] } } : { status: 504, body: { message: 'مهلة.', code: 'server_error' } };
      },
    });

    const first = await renderScreen(<DisconnectionListScreen />);
    await fireEvent.press(await screen.findByRole('checkbox', { name: 'اختيار محمد سالم' }));
    await fireEvent.press(screen.getByRole('button', { name: 'إنذار المحدد (1)' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد' }));
    expect(await screen.findByText('لم يُؤكَّد التنفيذ')).toBeOnTheScreen();
    await first.unmount();

    online = true;
    await renderScreen(<DisconnectionListScreen />);
    await fireEvent.press(await screen.findByRole('button', { name: 'أعد المحاولة بنفس البيانات' }));

    expect(await screen.findByText('تم لـ 1 مشترك.')).toBeOnTheScreen();
    expect(posts).toHaveLength(2);
    expect(posts[1]).toEqual(posts[0]);
  });

  it('is read only without warn or execute rights', async () => {
    mockServer({ 'GET disconnection-lists/4': () => ({ body: listDetail({}) }) });

    await renderScreen(<DisconnectionListScreen />);

    expect(await screen.findByText('يمكنك عرض القائمة فقط.')).toBeOnTheScreen();
    expect(screen.queryByRole('checkbox', { name: 'اختيار محمد سالم' })).toBeNull();
  });
});

describe('notifications and home', () => {
  it('marks all read with an operation_id', async () => {
    const posts: unknown[] = [];
    let unread = 1;
    mockServer({
      'GET notifications': () => ({ body: { ...page, unread_count: unread, data: [{ id: 'n1', action: 'meter-readings-approved', subject: 'القراءات: 3', read_at: null, created_at: '2026-12-14T10:00:00Z' }] } }),
      'POST notifications/read': (body) => {
        posts.push(body);
        unread = 0;
        return { status: 204 };
      },
    });

    const badge = testQueryClient();
    badge.setQueryData(['notifications', 1], { unread_count: 1 });
    await renderScreen(<NotificationsScreen />, badge);
    expect(await screen.findByText('تم اعتماد القراءات بنجاح.')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'تعليم الكل كمقروء' }));

    await waitFor(() => expect(posts).toEqual([{ operation_id: expect.any(String) }]));
    expect(badge.getQueryState(['notifications', 1])?.isInvalidated).toBe(true);
    await waitFor(() => expect(screen.queryByRole('button', { name: 'تعليم الكل كمقروء' })).toBeNull());
  });

  it('groups the home cards by area and shows the unread count', async () => {
    signedIn(me({ screens: ['readings.approval', 'collections.search', 'finance.ledger', 'dashboard', 'audit.approvals', 'cash_boxes.branch'].map((key) => ({ key, phase: '5b' as const })) }));
    mockServer({ 'GET notifications': () => ({ body: { ...page, unread_count: 2, data: [] } }) });

    await renderScreen(<HomeScreen />);

    expect(await screen.findByText('2 غير مقروء')).toBeOnTheScreen();
    for (const heading of ['العمل الميداني', 'التحصيل والمشتركون', 'الصناديق والمالية', 'التقارير']) {
      expect(screen.getByRole('header', { name: heading })).toBeOnTheScreen();
    }
    // Two keys to the same screen give one card.
    expect(screen.getAllByRole('button', { name: /صناديق الفرع|موافقات التدقيق/ })).toHaveLength(1);
  });
});

describe('work branch', () => {
  it('keys the cache by work branch and drops the saved dashboards on a switch', async () => {
    signedIn(me({ work_branch: { current: { id: 1, name: 'فرع غزة' } } }));
    const before = scopedQueryHash(['branch-boxes']);
    signedIn(me({ work_branch: { current: { id: 2, name: 'فرع خانيونس' } } }));
    expect(scopedQueryHash(['branch-boxes'])).not.toBe(before);

    await writeCache(db, 'dashboard:30', { sections: {} });
    mockServer({ 'PUT me/work-branch': () => ({ body: me() }) });
    await switchWorkBranch(1);
    expect(await db.getFirstAsync("SELECT key FROM cache WHERE key = 'dashboard:30'")).toBeNull();
  });

  it('switches the branch and empties the memory cache', async () => {
    signedIn(me({ work_branch: { current: null, can_switch: true, options: [{ id: 1, name: 'فرع غزة' }, { id: 2, name: 'فرع خانيونس' }] } }));
    const puts: unknown[] = [];
    mockServer({
      'PUT me/work-branch': (body) => {
        puts.push(body);
        return { body: me({ work_branch: { current: { id: 2, name: 'فرع خانيونس' }, can_switch: true, options: [{ id: 1, name: 'فرع غزة' }, { id: 2, name: 'فرع خانيونس' }] } }) };
      },
    });
    queryClient.setQueryData(['subscription', 12], { old: 'branch data' });

    await renderScreen(<AccountScreen />);
    await fireEvent.press(screen.getByRole('radio', { name: 'فرع خانيونس' }));

    expect(await screen.findByText('فرع العمل الآن: فرع خانيونس')).toBeOnTheScreen();
    expect(puts).toEqual([{ branch_id: 2 }]);
    expect(useSessionStore.getState().me?.work_branch.current?.id).toBe(2);
    expect(queryClient.getQueryCache().getAll()).toHaveLength(0);
  });

  it('offers no switch to a user bound to a branch', async () => {
    mockServer({});

    await renderScreen(<AccountScreen />);

    expect(screen.queryByRole('radiogroup', { name: 'فرع العمل' })).toBeNull();
  });
});
