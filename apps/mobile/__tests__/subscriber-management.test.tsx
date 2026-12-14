import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import { fireEvent, screen, waitFor } from '@testing-library/react-native';
import { useLocalSearchParams } from 'expo-router';

import BrowseSubscribersScreen from '../app/(app)/collections/browse';
import MoreScreen from '../app/(app)/more';
import SegmentsScreen from '../app/(app)/segments';
import EditSubscriberScreen from '../app/(app)/subscribers/[id]/edit';
import NewSubscriberScreen from '../app/(app)/subscribers/new';
import type { SubscriptionFields, SubscriptionFormOptions, TariffSegments } from '@/api/adminTypes';
import type { SubscriptionDetail } from '@/api/types';
import { openDatabase } from '@/db/database';
import type { Db } from '@/db/types';
import { subscriberLinks } from '@/screens/subscriberLinks';
import { saveWrite } from '@/sync/pendingWrites';
import type { SubscriberWrite } from '@/hooks/useSubscriberForm';
import { draftFrom, draftProblems, fieldOf, inputFrom, newDraft, statusOptions } from '@/subscriptions/form';
import { memoryDb } from './support/memoryDb';
import { me, mockServer, renderScreen, signedIn } from './support/screens';

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

let db: Db;
beforeEach(async () => {
  db = await memoryDb();
  jest.mocked(openDatabase).mockResolvedValue(db);
  jest.mocked(useLocalSearchParams).mockReturnValue({ id: '7' });
});

const screens = (...keys: string[]) => keys.map((key) => ({ key, phase: '5c' as const }));

const options = (overrides: Partial<SubscriptionFormOptions> = {}): SubscriptionFormOptions => ({
  branches: [],
  tariffs: [
    { id: 1, label: 'منزلي', rate: '2.50' },
    { id: 2, label: 'تجاري', rate: '3.00' },
  ],
  segments: [{ id: 4, name: 'مساجد' }],
  circuit_breakers: [{ id: 9, ampere: 10, minimum_payment: '30.00' }],
  sub_areas: [],
  statuses: [
    { value: 'active', label: 'فعّال' },
    { value: 'suspended', label: 'قيد الانتظار' },
    { value: 'disconnected', label: 'مفصول' },
  ],
  accounting_types: [
    { value: 'weekly', label: 'أسبوعي' },
    { value: 'monthly', label: 'شهري' },
  ],
  can_choose_branch: false,
  can_edit_minimum_charge: false,
  can_edit_kilowatt_price: false,
  ...overrides,
});

const fields = (overrides: Partial<SubscriptionFields> = {}): SubscriptionFields => ({
  id: 7,
  account_number: 'A-7',
  full_name: 'سامي محمود',
  subscription_name: null,
  display_name: 'سامي محمود',
  national_id: '012345678',
  phone: '0599000111',
  subscription_phone: '0599000222',
  contact_phone: '0599000222',
  address: null,
  meter_box_id: 3,
  meter_box: { id: 3, label: 'B-03' },
  tariff_id: 1,
  tariff_segment_id: null,
  branch_id: 2,
  status: 'active',
  accounting_type: 'weekly',
  circuit_breaker_id: null,
  minimum_charge: '20.00',
  kilowatt_price: null,
  initial_reading: 120,
  subscription_fee: '50.00',
  has_been_active: true,
  subscription_fee_charged: true,
  subscription_date: '2026-01-01',
  reconnected_at: null,
  notes: null,
  ...overrides,
});

describe('the subscriber form rules', () => {
  it('checks what is plainly missing before asking the server', () => {
    const draft = { ...newDraft(options({ can_choose_branch: true })), national_id: '١٢٣', phone: '0512', charge_subscription_fee: true };
    expect(draftProblems(draft, options({ can_choose_branch: true }), null)).toEqual({
      full_name: 'أدخل اسم المشترك.',
      branch_id: 'اختر الفرع.',
      national_id: 'رقم الهوية 9 أرقام.',
      phone: 'رقم الجوال يبدأ بـ 059 أو 056 ويتكوّن من 10 أرقام.',
      initial_reading: 'أدخل القراءة السابقة قبل تفعيل المشترك؛ منها يبدأ حساب استهلاكه.',
      subscription_fee: 'أدخل مبلغ رسوم الاشتراك عند تفعيل تحميل الرسوم.',
    });
  });

  it('sends the person’s number on a new subscriber and the subscription’s own on an edit, and only the fields the user may set', () => {
    const fresh = { ...newDraft(options()), full_name: ' أحمد ', phone: '٠٥٩٩١٢٣٤٥٦', initial_reading: '120', minimum_charge: '99', kilowatt_price: '4' };
    expect(inputFrom(fresh, options(), null)).toEqual(expect.objectContaining({ full_name: 'أحمد', phone: '0599123456', minimum_charge: '0', initial_reading: '120', charge_subscription_fee: false }));
    expect(inputFrom(fresh, options(), null)).not.toHaveProperty('kilowatt_price');
    expect(inputFrom(fresh, options({ can_edit_minimum_charge: true, can_edit_kilowatt_price: true }), null)).toEqual(expect.objectContaining({ minimum_charge: '99', kilowatt_price: '4' }));

    const existing = fields();
    const edited = inputFrom({ ...draftFrom(existing), phone: '0569000000', subscription_fee: '80' }, options(), existing);
    expect(edited).toEqual(expect.objectContaining({ subscription_phone: '0569000000', minimum_charge: '20.00', subscription_fee: '50.00', subscription_date: '2026-01-01' }));
    expect(edited).not.toHaveProperty('phone');
    expect(edited).not.toHaveProperty('charge_subscription_fee');
  });

  it('never offers waiting again to a subscriber who has been active, and maps server fields to the form', () => {
    expect(statusOptions(options(), fields()).map((status) => status.value)).toEqual(['active', 'disconnected']);
    expect(statusOptions(options(), null)).toHaveLength(3);
    expect([fieldOf('meter_box_id'), fieldOf('subscription_phone'), fieldOf('plan_limit'), fieldOf('full_name')]).toEqual(['meter_box', 'phone', 'form', 'full_name']);
    // A reason about a field the form does not show goes above the form, never to nothing.
    expect([fieldOf('subscription_date'), fieldOf('operation_id'), fieldOf('source_subscription_id'), fieldOf('meter_box')]).toEqual(['form', 'form', 'form', 'meter_box']);
  });
});

describe('registering a subscriber (M17)', () => {
  it('registers once, with the box found by search, and shows the server’s reasons under their fields', async () => {
    signedIn(me({ screens: screens('subscriptions.create') }));
    const posts: Record<string, unknown>[] = [];
    let refuse = true;
    mockServer({
      'GET subscriptions/new': () => ({ body: { form: options() } }),
      'GET meter-boxes/options': (_body, url) => ({ body: { data: url.includes('B-0') ? [{ id: 3, label: 'B-03', hint: 'فرع غزة', branch_id: 2, sub_area_id: null }] : [], has_more: false } }),
      'POST subscriptions': (body) => {
        posts.push(body as Record<string, unknown>);
        return refuse
          ? { status: 422, body: { message: 'رقم الهوية مسجل بالفعل.', code: 'validation_failed', errors: { national_id: ['رقم الهوية مسجل بالفعل.'] } } }
          : { status: 201, body: { subscription: fields({ id: 31, full_name: 'أحمد سالم' }) } };
      },
    });

    await renderScreen(<NewSubscriberScreen />);
    await fireEvent.press(await screen.findByRole('button', { name: 'حفظ المشترك' }));
    expect(screen.getByText('أدخل اسم المشترك.')).toBeOnTheScreen();
    expect(posts).toHaveLength(0);

    await fireEvent.changeText(screen.getByLabelText('اسم المشترك'), 'أحمد سالم');
    await fireEvent.changeText(screen.getByLabelText('رقم الهوية'), '012345678');
    await fireEvent.changeText(screen.getByLabelText('القراءة السابقة (عند التوصيل)'), '120');
    await fireEvent.changeText(screen.getByLabelText('ابحث برقم الطبلون أو اسمه'), 'B-0');
    await fireEvent.press(await screen.findByRole('button', { name: 'B-03' }));
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ المشترك' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد الحفظ' }));
    expect(await screen.findByText('رقم الهوية مسجل بالفعل.')).toBeOnTheScreen();
    expect(posts[0]).toEqual(expect.objectContaining({ full_name: 'أحمد سالم', meter_box_id: 3, national_id: '012345678', status: 'active', tariff_id: 1, operation_id: expect.any(String) }));

    refuse = false;
    await fireEvent.changeText(screen.getByLabelText('رقم الهوية'), '087654321');
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ المشترك' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد الحفظ' }));
    expect(await screen.findByText('سُجّل المشترك.')).toBeOnTheScreen();
    // A refused save needs a new operation; the second is its own.
    expect(posts[1]?.operation_id).not.toBe(posts[0]?.operation_id);
  });

  it('keeps an unanswered registration and sends it again as it was', async () => {
    signedIn(me({ screens: screens('subscriptions.create') }));
    const posts: { operation_id: string }[] = [];
    let online = false;
    mockServer({
      'GET subscriptions/new': () => ({ body: { form: options() } }),
      'POST subscriptions': (body) => {
        posts.push(body as { operation_id: string });
        if (!online) {
          throw new TypeError('Network request failed');
        }
        return { status: 201, body: { subscription: fields({ id: 31 }) } };
      },
    });

    await renderScreen(<NewSubscriberScreen />);
    await fireEvent.changeText(await screen.findByLabelText('اسم المشترك'), 'أحمد سالم');
    await fireEvent.changeText(screen.getByLabelText('القراءة السابقة (عند التوصيل)'), '120');
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ المشترك' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد الحفظ' }));
    expect(await screen.findByRole('button', { name: 'أعد المحاولة بنفس البيانات' })).toBeOnTheScreen();

    online = true;
    await fireEvent.press(screen.getByRole('button', { name: 'أعد المحاولة بنفس البيانات' }));
    expect(await screen.findByText('سُجّل المشترك.')).toBeOnTheScreen();
    expect(new Set(posts.map((post) => post.operation_id)).size).toBe(1);
  });
});

describe('editing a subscriber (M18)', () => {
  it('loads the subscriber and saves the change with the subscription’s own number', async () => {
    signedIn(me({ screens: screens('subscriptions.edit') }));
    const puts: Record<string, unknown>[] = [];
    mockServer({
      'GET subscriptions/7/edit': () => ({ body: { subscription: fields(), form: options() } }),
      'PUT subscriptions/7': (body) => {
        puts.push(body as Record<string, unknown>);
        return { body: { subscription: fields({ full_name: 'سامي أحمد' }) } };
      },
    });

    await renderScreen(<EditSubscriberScreen />);
    expect(await screen.findByDisplayValue('سامي محمود')).toBeOnTheScreen();
    expect(screen.queryByRole('radio', { name: 'قيد الانتظار' })).toBeNull();
    expect(screen.getByText('رسوم الاشتراك محمّلة على الحساب. ⁦50.00⁩')).toBeOnTheScreen();
    await fireEvent.changeText(screen.getByLabelText('اسم المشترك'), 'سامي أحمد');
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ المشترك' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد الحفظ' }));

    expect(await screen.findByText('حُفظ التعديل.')).toBeOnTheScreen();
    expect(puts[0]).toEqual(expect.objectContaining({ full_name: 'سامي أحمد', subscription_phone: '0599000222', meter_box_id: 3, minimum_charge: '20.00', subscription_fee: '50.00' }));
    expect(puts[0]).not.toHaveProperty('phone');
  });
});

describe('a kept save (B1)', () => {
  it('is sent again to the route it was asked for, even before the edit screen has loaded', async () => {
    signedIn(me({ screens: screens('subscriptions.edit') }));
    const operationId = '11111111-2222-4333-8444-555555555555';
    const kept: SubscriberWrite & { operation_id: string } = {
      target: { method: 'PUT', path: 'subscriptions/7' },
      input: { full_name: 'سامي أحمد', tariff_id: 1, status: 'active', minimum_charge: '20.00' },
      operation_id: operationId,
    };
    await saveWrite(db, {
      operation_id: operationId,
      user_id: 5,
      scope: 'subscriber-edit:7',
      body: kept,
      saved_at: new Date().toISOString(),
    });
    const sent: { route: string; body: Record<string, unknown> }[] = [];
    mockServer({
      // The edit form never loads: the resend must not depend on it.
      'GET subscriptions/7/edit': () => new Promise<never>(() => undefined),
      'PUT subscriptions/7': (body) => {
        sent.push({ route: 'PUT subscriptions/7', body: body as Record<string, unknown> });
        return { body: { subscription: fields({ full_name: 'سامي أحمد' }) } };
      },
      'POST subscriptions': (body) => {
        sent.push({ route: 'POST subscriptions', body: body as Record<string, unknown> });
        return { status: 201, body: { subscription: fields({ id: 99 }) } };
      },
    });

    await renderScreen(<EditSubscriberScreen />);
    await fireEvent.press(await screen.findByRole('button', { name: 'أعد المحاولة بنفس البيانات' }));

    expect(await screen.findByText('حُفظ التعديل.')).toBeOnTheScreen();
    expect(sent).toEqual([{ route: 'PUT subscriptions/7', body: { full_name: 'سامي أحمد', tariff_id: 1, status: 'active', minimum_charge: '20.00', operation_id: operationId } }]);
  });
});

describe('who sees what', () => {
  const detail = (updatePhone: boolean): SubscriptionDetail => ({
    subscription: { id: 7, full_name: 'سامي', account_number: 'A-7', balance: '0.00', status: 'active' },
    transactions: [],
    permissions: { update_phone: updatePhone },
  });

  it('links the edit from the subscriber page only with the screen and the right', () => {
    const edit = (screenKeys: string[], right: boolean) => subscriberLinks(detail(right), screens(...screenKeys)).some((link) => link.path === '/subscribers/7/edit');
    expect(edit(['subscriptions.edit'], true)).toBe(true);
    expect(edit(['subscriptions.edit'], false)).toBe(false);
    expect(edit([], true)).toBe(false);
  });

  const browse = { 'GET subscriptions': () => ({ body: { data: [], meta: { current_page: 1, last_page: 1, per_page: 25, total: 0 } } }) };

  it('offers «مشترك جديد» on the subscriber list to whoever may register', async () => {
    signedIn(me({ screens: screens('subscriptions.browse', 'subscriptions.create') }));
    mockServer(browse);
    await renderScreen(<BrowseSubscribersScreen />);
    expect(screen.getByRole('button', { name: 'مشترك جديد' })).toBeOnTheScreen();
  });

  it('leaves it off the list for anyone else', async () => {
    signedIn(me({ screens: screens('subscriptions.browse') }));
    mockServer(browse);
    await renderScreen(<BrowseSubscribersScreen />);
    expect(screen.queryByRole('button', { name: 'مشترك جديد' })).toBeNull();
  });

  it('lists «مشترك جديد» and the segments in «المزيد» by their screens', async () => {
    signedIn(me({ screens: screens('subscriptions.create', 'segments.manage') }));
    mockServer({});
    await renderScreen(<MoreScreen />);
    expect(screen.getByRole('button', { name: 'مشترك جديد' })).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'تصنيف الزبائن' })).toBeOnTheScreen();
  });

  it('leaves them out of «المزيد» without their screens', async () => {
    signedIn(me({ screens: screens('subscriptions.browse') }));
    mockServer({});
    await renderScreen(<MoreScreen />);
    expect(screen.queryByRole('button', { name: 'مشترك جديد' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'تصنيف الزبائن' })).toBeNull();
  });
});

describe('customer segments (M19)', () => {
  const segments = (canCreate: boolean, canUpdate: boolean): TariffSegments => ({
    data: [{ id: 4, name: 'مساجد', subscriptions_count: 3, can_update: canUpdate }],
    can_create: canCreate,
  });

  it('adds and renames once each, with the server’s reason under the name', async () => {
    signedIn(me({ screens: screens('segments.manage') }));
    const writes: { method: string; body: Record<string, unknown> }[] = [];
    mockServer({
      'GET tariff-segments': () => ({ body: segments(true, true) }),
      'POST tariff-segments': (body) => {
        writes.push({ method: 'POST', body: body as Record<string, unknown> });
        return (body as { name: string }).name === 'مساجد'
          ? { status: 422, body: { message: 'الاسم مستخدم.', code: 'validation_failed', errors: { name: ['الاسم مستخدم.'] } } }
          : { status: 201, body: { id: 5, name: 'مدارس', subscriptions_count: 0 } };
      },
      'PUT tariff-segments/4': (body) => {
        writes.push({ method: 'PUT', body: body as Record<string, unknown> });
        return { body: { id: 4, name: 'مساجد ومراكز', subscriptions_count: 3 } };
      },
    });

    await renderScreen(<SegmentsScreen />);
    expect(await screen.findByText('مساجد')).toBeOnTheScreen();
    await fireEvent.changeText(screen.getByLabelText('اسم التصنيف'), 'مساجد');
    await fireEvent.press(screen.getByRole('button', { name: 'إضافة تصنيف' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد' }));
    expect(await screen.findByText('الاسم مستخدم.')).toBeOnTheScreen();
    await fireEvent.changeText(screen.getByLabelText('اسم التصنيف'), 'مدارس');
    await fireEvent.press(screen.getByRole('button', { name: 'إضافة تصنيف' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد' }));
    expect(await screen.findByText('أُضيف التصنيف.')).toBeOnTheScreen();

    await fireEvent.press(screen.getByRole('button', { name: 'تعديل الاسم' }));
    await fireEvent.changeText(screen.getAllByLabelText('اسم التصنيف')[1], 'مساجد ومراكز');
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ الاسم' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد' }));
    expect(await screen.findByText('حُفظ الاسم.')).toBeOnTheScreen();
    expect(writes.map((write) => [write.method, write.body.name])).toEqual([
      ['POST', 'مساجد'],
      ['POST', 'مدارس'],
      ['PUT', 'مساجد ومراكز'],
    ]);
    expect(writes[2]?.body).not.toHaveProperty('id');
  });

  it('hides adding and renaming from whoever may only see the segments', async () => {
    signedIn(me({ screens: screens('segments.manage') }));
    mockServer({ 'GET tariff-segments': () => ({ body: segments(false, false) }) });

    await renderScreen(<SegmentsScreen />);
    expect(await screen.findByText('مساجد')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'إضافة تصنيف' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'تعديل الاسم' })).toBeNull();
    await waitFor(() => expect(screen.getByText('\u200F⁦3⁩ مشترك')).toBeOnTheScreen());
  });
});
