import { describe, expect, it, jest } from '@jest/globals';

import { ApiError, createApiClient, parseApiError, type FetchLike } from '@/api';
import { clockOffsetMs, resetClock } from '@/clock/trustedClock';

function headers(values: Record<string, string>) {
  return { get: (name: string) => values[name] ?? null };
}

describe('parseApiError reads the v2 error shape', () => {
  it('shows the first field error of a 422 and keeps every field', () => {
    const error = parseApiError(422, {
      message: 'البيانات المدخلة غير صحيحة.',
      code: 'validation_failed',
      errors: { amount: ['المبلغ يجب أن يكون أكبر من صفر.'], reference: ['المرجع مستخدم من قبل.'] },
      request_id: 'req-1',
    });

    expect(error).toBeInstanceOf(ApiError);
    expect(error.code).toBe('validation_failed');
    expect(error.message).toBe('المبلغ يجب أن يكون أكبر من صفر.');
    expect(error.fieldErrors).toEqual({ amount: ['المبلغ يجب أن يكون أكبر من صفر.'], reference: ['المرجع مستخدم من قبل.'] });
    expect(error.requestId).toBe('req-1');
    expect(error.isUncertain).toBe(false);
  });

  it("keeps the server's Arabic message and stable code", () => {
    const error = parseApiError(401, {
      message: 'انتهت جلسة هذا الجهاز بعد تسجيل الدخول من جهاز آخر.',
      code: 'device_limit',
    });

    expect(error.code).toBe('device_limit');
    expect(error.message).toBe('انتهت جلسة هذا الجهاز بعد تسجيل الدخول من جهاز آخر.');
  });

  it('reads retry_after from the body, else from the Retry-After header', () => {
    expect(parseApiError(429, { message: 'طلبات كثيرة.', code: 'rate_limited', retry_after: 30 }).retryAfter).toBe(30);
    expect(parseApiError(429, { message: 'طلبات كثيرة.', code: 'rate_limited' }, headers({ 'Retry-After': '12' })).retryAfter).toBe(12);
  });

  it('carries the update details of a 426', () => {
    const error = parseApiError(426, {
      message: 'يجب تحديث التطبيق.',
      code: 'upgrade_required',
      update: { min_build: 11, latest_build: 12, store_url: null },
    });

    expect(error.code).toBe('upgrade_required');
    expect(error.update).toEqual({ min_build: 11, latest_build: 12, store_url: null });
  });

  it('falls back to a code from the status and an Arabic message when the body is not the v2 shape', () => {
    const unknownCode = parseApiError(404, { message: 'غير موجود.', code: 'something_new' });
    expect(unknownCode.code).toBe('not_found');
    expect(unknownCode.message).toBe('غير موجود.');

    const htmlPage = parseApiError(502, undefined, headers({ 'X-Request-Id': 'req-9' }));
    expect(htmlPage.code).toBe('server_error');
    expect(htmlPage.message).toBe('حدث خطأ في الخادم. أعد المحاولة بعد قليل.');
    expect(htmlPage.requestId).toBe('req-9');
    expect(htmlPage.isUncertain).toBe(true);
  });
});

describe('createApiClient', () => {
  it('sends the build headers and the token, and throws ApiError for an error response', async () => {
    const fetchImpl = jest.fn<FetchLike>(async () => new Response(JSON.stringify({ message: 'ليست لديك صلاحية.', code: 'forbidden' }), { status: 403 }));
    const client = createApiClient({ baseUrl: 'https://ma.example.test/api/v2/', getToken: () => 'token-1', fetchImpl });

    await expect(client.request('me', { query: { page: 2 } })).rejects.toMatchObject({ status: 403, code: 'forbidden', message: 'ليست لديك صلاحية.' });

    const [url, init] = fetchImpl.mock.calls[0];
    expect(url).toBe('https://ma.example.test/api/v2/me?page=2');
    expect(init?.headers).toMatchObject({ Authorization: 'Bearer token-1', 'X-App-Build': '10', 'X-App-Platform': 'android', 'Accept-Language': 'ar' });
  });

  it('turns a failed connection into an uncertain network error', async () => {
    const fetchImpl = jest.fn<FetchLike>(async () => {
      throw new TypeError('Network request failed');
    });
    const client = createApiClient({ baseUrl: 'https://ma.example.test/api/v2', fetchImpl });

    const error = await client.request('me').catch((caught: unknown) => caught);
    expect(error).toBeInstanceOf(ApiError);
    expect((error as ApiError).status).toBe(0);
    expect((error as ApiError).isUncertain).toBe(true);
  });
});

describe('the client around the session', () => {
  it('reports a 401 with the token it was sent with, a 426 for the update screen, and reads the server clock', async () => {
    const onUnauthorized = jest.fn();
    const onUpgradeRequired = jest.fn();
    const serverDate = new Date(Date.now() + 3 * 3_600_000).toUTCString();
    let status = 401;
    const fetchImpl = jest.fn<FetchLike>(async () => new Response(JSON.stringify({ message: 'انتهت الجلسة.', code: status === 401 ? 'unauthenticated' : 'upgrade_required' }), { status, headers: { Date: serverDate } }));
    const client = createApiClient({ baseUrl: 'https://ma.example.test/api/v2', getToken: () => 'token-1', getDeviceId: () => 'device-1', onUnauthorized, onUpgradeRequired, fetchImpl });

    await expect(client.request('me')).rejects.toMatchObject({ code: 'unauthenticated' });
    expect(onUnauthorized).toHaveBeenCalledWith('token-1', expect.any(ApiError));
    expect(fetchImpl.mock.calls[0][1]?.headers).toMatchObject({ 'X-Device-Id': 'device-1' });
    expect(Math.round(clockOffsetMs() / 3_600_000)).toBe(3);

    status = 426;
    await expect(client.request('me')).rejects.toMatchObject({ code: 'upgrade_required' });
    expect(onUpgradeRequired).toHaveBeenCalledTimes(1);
    resetClock();
  });

  it('reports a 423 tenant_suspended for the suspended screen, and not a read-only 423', async () => {
    const onSuspended = jest.fn();
    let code = 'tenant_suspended';
    const fetchImpl = jest.fn<FetchLike>(async () => new Response(JSON.stringify({ message: 'حساب الشركة موقوف. تواصل مع إدارة المنصة.', code, company: 'شركة النور', reason: 'انتهى اشتراك الشركة.', contact: { phone: '', whatsapp: '970590000001', email: null } }), { status: 423 }));
    const client = createApiClient({ baseUrl: 'https://ma.example.test/api/v2', getToken: () => 'token-1', getDeviceId: () => 'device-1', onSuspended, fetchImpl });

    await expect(client.request('me')).rejects.toMatchObject({ status: 423, code: 'tenant_suspended' });
    expect(onSuspended).toHaveBeenCalledTimes(1);
    expect(onSuspended.mock.calls[0][0]).toMatchObject({ message: 'حساب الشركة موقوف. تواصل مع إدارة المنصة.' });
    expect((onSuspended.mock.calls[0][0] as ApiError).suspension).toEqual({ company: 'شركة النور', reason: 'انتهى اشتراك الشركة.', contact: { phone: null, whatsapp: '970590000001', email: null } });

    code = 'tenant_read_only';
    await expect(client.request('me')).rejects.toMatchObject({ code: 'tenant_read_only' });
    expect(onSuspended).toHaveBeenCalledTimes(1);
  });

  it('on the web, where the cookie carries the token, reports a 401 with the session the request belonged to', async () => {
    const onUnauthorized = jest.fn();
    let session = 'cookie-session:first';
    const fetchImpl = jest.fn<FetchLike>(async () => {
      // The user signs out and in again while the request is on its way.
      session = 'cookie-session:second';
      return new Response(JSON.stringify({ message: 'انتهت الجلسة.', code: 'unauthenticated' }), { status: 401 });
    });
    const client = createApiClient({ baseUrl: 'https://ma.example.test/api/v2', getToken: () => null, getSession: () => session, onUnauthorized, fetchImpl });

    await expect(client.request('me')).rejects.toMatchObject({ code: 'unauthenticated' });
    expect(fetchImpl.mock.calls[0][1]?.headers).not.toHaveProperty('Authorization');
    expect(onUnauthorized).toHaveBeenCalledWith('cookie-session:first', expect.any(ApiError));
  });

  it('treats a success it cannot read as uncertain', async () => {
    const fetchImpl = jest.fn<FetchLike>(async () => new Response('<html>', { status: 201 }));
    const client = createApiClient({ baseUrl: 'https://ma.example.test/api/v2', fetchImpl });

    const error = (await client.request('subscriptions/1/payments', { method: 'POST', body: {} }).catch((caught: unknown) => caught)) as ApiError;
    expect(error.isUncertain).toBe(true);
  });
});

describe('redirects', () => {
  const redirectedResponse = (status: number, url: string) =>
    ({ status, ok: false, redirected: false, url, headers: new Headers(), text: async () => JSON.stringify({ message: 'غير مصرّح.', code: 'unauthenticated' }) }) as unknown as Response;

  it('asks for none, and a 3xx is an error that does not end the session', async () => {
    const onUnauthorized = jest.fn();
    const fetchImpl = jest.fn<FetchLike>(async () => new Response(JSON.stringify({ branch_id: 1 }), { status: 303 }));
    const client = createApiClient({ baseUrl: 'https://ma.example.test/api/v2', getToken: () => 'token-1', onUnauthorized, fetchImpl });

    await expect(client.request('branch-performance')).rejects.toMatchObject({ status: 303 });
    expect(fetchImpl.mock.calls[0][1]).toMatchObject({ redirect: 'manual' });
    expect(onUnauthorized).not.toHaveBeenCalled();
  });

  it('does not end the session for a 401 from the address a redirect led to', async () => {
    const onUnauthorized = jest.fn();
    const client = createApiClient({
      baseUrl: 'https://ma.example.test/api/v2',
      getToken: () => 'token-1',
      onUnauthorized,
      fetchImpl: async () => redirectedResponse(401, 'http://internal:8080/api/v2/branch-performance/1'),
    });

    await expect(client.request('branch-performance')).rejects.toMatchObject({ status: 401 });
    expect(onUnauthorized).not.toHaveBeenCalled();
  });

  it('still ends it for a 401 from the address asked', async () => {
    const onUnauthorized = jest.fn();
    const client = createApiClient({
      baseUrl: 'https://ma.example.test/api/v2',
      getToken: () => 'token-1',
      onUnauthorized,
      fetchImpl: async () => redirectedResponse(401, 'https://ma.example.test/api/v2/me'),
    });

    await expect(client.request('me', { query: { page: 1 } })).rejects.toMatchObject({ status: 401 });
    expect(onUnauthorized).toHaveBeenCalledWith('token-1', expect.any(ApiError));
  });
});
