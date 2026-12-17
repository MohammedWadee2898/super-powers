import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import { act, fireEvent, screen, waitFor } from '@testing-library/react-native';
import { router } from 'expo-router';

import HomeScreen from '../app/(app)/home';
import AccountScreen from '../app/(app)/account';
import ChangePasswordScreen from '../app/(onboarding)/change-password';
import LoginScreen from '../app/(onboarding)/login';
import SuspendedScreen from '../app/suspended';
import { readStoredSession } from '@/auth/secureStorage';
import { readCache } from '@/db/cache';
import { openDatabase } from '@/db/database';
import type { Db } from '@/db/types';
import { saveReadings } from '@/readings/queue';
import type { RosterSubscriber } from '@/readings/roster';
import { useSessionStore } from '@/store/session';
import { useTenantStore, type CurrentTenant } from '@/store/tenant';
import { pageCompany } from '@/tenant/webCompany';
import { submitMoney } from '@/sync/moneySubmitter';
import { fakeApi } from './support/fakeApi';
import { memoryDb } from './support/memoryDb';
import { API, me, mockServer, renderScreen, signedIn } from './support/screens';
import { ApiError } from '@/api/errors';

jest.mock('@/tenant/webCompany', () => ({ pageCompany: jest.fn(async () => null), openCompanyApp: jest.fn(() => false) }));
jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

let db: Db;

beforeEach(async () => {
  db = await memoryDb();
  jest.mocked(openDatabase).mockResolvedValue(db);
  jest.mocked(router.push).mockClear();
  jest.mocked(router.replace).mockClear();
  jest.mocked(router.push).mockClear();
});

const subscriber = { id: 1, full_name: 'مشترك 1', account_number: 'A1', previous_reading: '100', meter_box_id: 1, meter_box_number: 'B1', assignment_id: 9, authorization: 'sig' } as RosterSubscriber;

describe('sign in (F02)', () => {
  it('signs in, keeps the token in secure storage only and opens home', async () => {
    useSessionStore.setState({ token: null, me: null, deviceId: 'device-1' });
    signedIn();
    useSessionStore.setState({ token: null, me: null });
    const server = mockServer({ 'POST auth/login': () => ({ body: { token: 'new-token', expires_at: '2027-01-13T00:00:00Z', me: me() } }) });

    await renderScreen(<LoginScreen />);
    await fireEvent.changeText(screen.getByLabelText('اسم المستخدم'), 'collector');
    await fireEvent.changeText(screen.getByLabelText('كلمة المرور'), 'secret');
    await fireEvent.press(screen.getByRole('button', { name: 'دخول' }));

    await waitFor(() => expect(router.replace).toHaveBeenCalledWith('/home'));
    const [url, init] = server.mock.calls[0];
    expect(url).toBe(`${API}/auth/login`);
    expect(JSON.parse(String(init?.body))).toMatchObject({ username: 'collector', password: 'secret', remember: true });
    expect(init?.headers).toMatchObject({ 'X-Device-Id': 'device-1' });
    expect(await readStoredSession()).toEqual({ token: 'new-token', remember: true, userId: 5 });
    expect((await readCache(db, 'me'))?.value).toMatchObject({ user: { id: 5 } });
    expect(JSON.stringify(await db.getAllAsync('SELECT * FROM cache'))).not.toContain('new-token');
  });

  it('does not post before the company is known: «دخول» waits for the page company', async () => {
    let resolveCompany: (company: CurrentTenant | null) => void = () => undefined;
    jest.mocked(pageCompany).mockReturnValue(new Promise((resolve) => (resolveCompany = resolve)));
    signedIn();
    useSessionStore.setState({ token: null, me: null });
    useTenantStore.setState({ tenant: null });
    const server = mockServer({ 'POST auth/login': () => ({ body: { token: 'new-token', expires_at: '2027-01-13T00:00:00Z', me: me() } }) });

    await renderScreen(<LoginScreen />);
    await fireEvent.changeText(screen.getByLabelText('اسم المستخدم'), 'collector');
    await fireEvent.changeText(screen.getByLabelText('كلمة المرور'), 'secret');
    expect(screen.getByRole('button', { name: 'دخول' })).toBeDisabled();
    await fireEvent.press(screen.getByRole('button', { name: 'دخول' }));
    expect(server.mock.calls).toEqual([]);

    await act(async () => resolveCompany({ code: 'ma', name: 'شركة الكهرباء', apiBaseUrl: API, logoUrl: null }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'دخول' })).toBeEnabled());
    await fireEvent.press(screen.getByRole('button', { name: 'دخول' }));

    await waitFor(() => expect(router.replace).toHaveBeenCalledWith('/home'));
    expect(server.mock.calls[0][0]).toBe(`${API}/auth/login`);
  });

  it("shows the server's Arabic message for wrong credentials", async () => {
    signedIn();
    useSessionStore.setState({ token: null, me: null });
    mockServer({ 'POST auth/login': () => ({ status: 422, body: { message: 'بيانات الدخول غير صحيحة.', code: 'invalid_credentials' } }) });

    await renderScreen(<LoginScreen />);
    await fireEvent.changeText(screen.getByLabelText('اسم المستخدم'), 'collector');
    await fireEvent.changeText(screen.getByLabelText('كلمة المرور'), 'wrong');
    await fireEvent.press(screen.getByRole('button', { name: 'دخول' }));

    expect(await screen.findByText('بيانات الدخول غير صحيحة.')).toBeOnTheScreen();
    expect(router.replace).not.toHaveBeenCalled();
  });

  it('shows a friendly suspended screen for a suspended company and returns home on retry', async () => {
    signedIn();
    useSessionStore.getState().markSuspended('حساب الشركة موقوف. تواصل مع إدارة المنصة.', { company: 'شركة النور', reason: 'انتهى اشتراك الشركة بتاريخ 2026-12-01.', contact: { phone: null, whatsapp: '970590000001', email: 'billing@example.test' } });

    await renderScreen(<SuspendedScreen />);
    expect(screen.getByText('حساب الشركة موقوف. تواصل مع إدارة المنصة.')).toBeOnTheScreen();
    expect(screen.getByText(/للتجديد: تواصل مع إدارة المنصة/)).toBeOnTheScreen();
    expect(screen.getByText('شركة النور')).toBeOnTheScreen();
    expect(screen.getByText('انتهى اشتراك الشركة بتاريخ 2026-12-01.')).toBeOnTheScreen();
    expect(screen.getByText(/billing@example\.test/)).toBeOnTheScreen();

    await fireEvent.press(screen.getByRole('button', { name: 'إعادة المحاولة' }));
    expect(useSessionStore.getState().suspended).toBeNull();
    expect(router.replace).toHaveBeenCalledWith('/home');
  });

  it('replaces a temporary password with the sign-in ticket, then goes home', async () => {
    signedIn();
    useSessionStore.setState({ token: null, me: null });
    const server = mockServer({
      'POST auth/login': () => ({ status: 403, body: { message: 'اختر كلمة مرور جديدة بدل المؤقتة لتكمل الدخول.', code: 'password_change_required', change_ticket: 'ticket-1' } }),
      'POST password': () => ({ body: { token: 'new-token', expires_at: '2027-01-13T00:00:00Z', me: me() } }),
    });

    await renderScreen(<LoginScreen />);
    await fireEvent.changeText(screen.getByLabelText('اسم المستخدم'), 'first-admin');
    await fireEvent.changeText(screen.getByLabelText('كلمة المرور'), 'temporary');
    await fireEvent.press(screen.getByRole('button', { name: 'دخول' }));
    await waitFor(() => expect(router.push).toHaveBeenCalledWith('/change-password'));
    expect(useSessionStore.getState().token).toBeNull();

    await renderScreen(<ChangePasswordScreen />);
    await fireEvent.changeText(screen.getByLabelText('كلمة المرور الجديدة'), 'new-password-2026');
    await fireEvent.changeText(screen.getByLabelText('تأكيد كلمة المرور الجديدة'), 'other');
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ ومتابعة' }));
    expect(await screen.findByText('كلمتا المرور غير متطابقتين.')).toBeOnTheScreen();

    await fireEvent.changeText(screen.getByLabelText('تأكيد كلمة المرور الجديدة'), 'new-password-2026');
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ ومتابعة' }));

    await waitFor(() => expect(router.replace).toHaveBeenCalledWith('/home'));
    const [url, init] = server.mock.calls[1];
    expect(url).toBe(`${API}/password`);
    expect(JSON.parse(String(init?.body))).toMatchObject({ change_ticket: 'ticket-1', current_password: 'temporary', password: 'new-password-2026', password_confirmation: 'new-password-2026', remember: true });
    expect(await readStoredSession()).toEqual({ token: 'new-token', remember: true, userId: 5 });
  });

  it('sends the user back to sign in when the change ticket ran out', async () => {
    signedIn();
    useSessionStore.setState({ token: null, me: null });
    mockServer({
      'POST auth/login': () => ({ status: 403, body: { message: 'اختر كلمة مرور جديدة.', code: 'password_change_required', change_ticket: 'ticket-1' } }),
      'POST password': () => ({ status: 401, body: { message: 'انتهت مهلة تغيير كلمة المرور. سجّل الدخول من جديد.', code: 'unauthenticated' } }),
    });
    await renderScreen(<LoginScreen />);
    await fireEvent.changeText(screen.getByLabelText('اسم المستخدم'), 'first-admin');
    await fireEvent.changeText(screen.getByLabelText('كلمة المرور'), 'temporary');
    await fireEvent.press(screen.getByRole('button', { name: 'دخول' }));
    await waitFor(() => expect(router.push).toHaveBeenCalledWith('/change-password'));

    await renderScreen(<ChangePasswordScreen />);
    await fireEvent.changeText(screen.getByLabelText('كلمة المرور الجديدة'), 'new-password-2026');
    await fireEvent.changeText(screen.getByLabelText('تأكيد كلمة المرور الجديدة'), 'new-password-2026');
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ ومتابعة' }));

    expect(await screen.findByText('انتهت مهلة تغيير كلمة المرور. سجّل الدخول من جديد.')).toBeOnTheScreen();
    expect(useSessionStore.getState().token).toBeNull();
    await fireEvent.press(screen.getByRole('button', { name: 'العودة إلى تسجيل الدخول' }));
    expect(router.replace).toHaveBeenCalledWith('/login');
  });

  it("refuses another user while the last user's readings wait, and gives the new token back", async () => {
    signedIn();
    useSessionStore.setState({ token: null, me: null });
    await saveReadings(db, { userId: 4, weekStart: '2026-12-10', capturedAt: new Date(), readings: [{ subscriber, value: '120' }] });
    const server = mockServer({
      'POST auth/login': () => ({ body: { token: 'new-token', expires_at: '2027-01-13T00:00:00Z', me: me() } }),
      'POST auth/logout': () => ({ status: 204 }),
    });

    await renderScreen(<LoginScreen />);
    await fireEvent.changeText(screen.getByLabelText('اسم المستخدم'), 'collector');
    await fireEvent.changeText(screen.getByLabelText('كلمة المرور'), 'secret');
    await fireEvent.press(screen.getByRole('button', { name: 'دخول' }));

    expect(await screen.findByText(/قراءات لم تُرسل لحساب آخر/)).toBeOnTheScreen();
    expect(server.mock.calls[1][0]).toBe(`${API}/auth/logout`);
    expect(server.mock.calls[1][1]?.headers).toMatchObject({ Authorization: 'Bearer new-token' });
    expect(useSessionStore.getState().token).toBeNull();
  });
});

describe('home (F04)', () => {
  it('shows only the screens the server lists, and what waits on the phone', async () => {
    signedIn();
    await saveReadings(db, { userId: 5, weekStart: '2026-12-10', capturedAt: new Date(), readings: [{ subscriber, value: '120' }] });
    await submitMoney(
      db,
      fakeApi(() => Promise.reject(ApiError.network())).api,
      { operation_id: 'op-1', user_id: 5, kind: 'payment', subscription_id: 1, path: 'subscriptions/1/payments', request: { operation_id: 'op-1' }, summary: 'دفعة 50 ILS من مشترك 1', context: null, saved_at: '2026-12-14T08:00:00Z' },
    );
    mockServer({});

    await renderScreen(<HomeScreen />);

    expect(await screen.findByRole('button', { name: 'إدخال القراءات' })).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'التحصيل' })).toBeOnTheScreen();
    // Not listed by the server: hidden. Readings waiting: «الإرسال» shows anyway.
    expect(screen.queryByRole('button', { name: 'القراءات الأسبوعية' })).toBeNull();
    expect(await screen.findByText('قراءة واحدة بانتظار الإرسال')).toBeOnTheScreen();
    expect(screen.getByRole('button', { name: 'مراجعة وإرسال القراءات' })).toBeOnTheScreen();
    expect(await screen.findByText('دفعة 50 ILS من مشترك 1')).toBeOnTheScreen();

    await fireEvent.press(screen.getByRole('button', { name: 'متابعة' }));
    expect(router.push).toHaveBeenCalledWith('/collections/1/pay');
  });
});

describe('home: the company subscription banner', () => {
  it('warns the Super Admin while the subscription ends soon', async () => {
    signedIn(me({ subscription: { ends_on: '2026-12-19', days_left: 3, state: 'ending_soon', on_trial: true, grace_ends_on: '2026-12-26' } }));
    mockServer({});

    await renderScreen(<HomeScreen />);

    expect(await screen.findByText('تنتهي الفترة التجريبية بعد 3 أيام')).toBeOnTheScreen();
    expect(screen.getByText(/آخر يوم 2026-12-19/)).toBeOnTheScreen();
  });

  it('says the subscription ended and the company works through its grace', async () => {
    signedIn(me({ subscription: { ends_on: '2026-12-14', days_left: -2, state: 'grace', on_trial: false, grace_ends_on: '2026-12-21' } }));
    mockServer({});

    await renderScreen(<HomeScreen />);

    expect(await screen.findByText('انتهى الاشتراك — فترة سماح')).toBeOnTheScreen();
    expect(screen.getByText(/تعمل الشركة حتى 2026-12-21/)).toBeOnTheScreen();
  });

  it('stays quiet without a subscription to warn about', async () => {
    signedIn(me({ subscription: null }));
    mockServer({});

    await renderScreen(<HomeScreen />);

    expect(await screen.findByRole('button', { name: 'إدخال القراءات' })).toBeOnTheScreen();
    expect(screen.queryByText(/فترة سماح|تنتهي الفترة/)).toBeNull();
  });
});

describe('account (F20)', () => {
  it('refuses to sign out while readings wait on the phone', async () => {
    signedIn();
    await saveReadings(db, { userId: 5, weekStart: '2026-12-10', capturedAt: new Date(), readings: [{ subscriber, value: '120' }] });
    const server = mockServer({});

    await renderScreen(<AccountScreen />);
    await fireEvent.press(screen.getByRole('button', { name: 'تسجيل الخروج' }));

    expect(await screen.findByText(/لا يمكن الخروج وعلى الهاتف قراءات/)).toBeOnTheScreen();
    expect(server).not.toHaveBeenCalled();
    expect(useSessionStore.getState().token).toBe('token-1');
  });

  it('signs out and clears the caches when nothing waits', async () => {
    signedIn();
    mockServer({ 'POST auth/logout': () => ({ status: 204 }) });

    await renderScreen(<AccountScreen />);
    await fireEvent.press(screen.getByRole('button', { name: 'تسجيل الخروج' }));

    await waitFor(() => expect(router.replace).toHaveBeenCalledWith('/login'));
    expect(useSessionStore.getState().token).toBeNull();
  });
});
