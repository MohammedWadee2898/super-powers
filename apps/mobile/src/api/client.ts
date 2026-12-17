import { Platform } from 'react-native';

import { observeServerTime } from '@/clock/trustedClock';
import { APP_BUILD } from '@/config/app';
import { platformApiUrl } from '@/config/platformApi';

import { ApiError, parseApiError } from './errors';
import type { TenantResolution } from './types';

/** Long enough for a slow mobile network, short enough to tell the collector (Flutter: 12 s / 18 s). */
const READ_TIMEOUT_MS = 12_000;
const WRITE_TIMEOUT_MS = 18_000;

type Method = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

/** The part of fetch the client uses; tests pass their own. */
export type FetchLike = (url: string, init: RequestInit) => Promise<Response>;

export interface RequestOptions {
  method?: Method;
  query?: Record<string, string | number | undefined>;
  body?: unknown;
  signal?: AbortSignal;
}

export interface ApiClientOptions {
  /** The company's api_base_url from GET /tenants/resolve (ends in /api/v2). */
  baseUrl: string;
  /** The current bearer token, read from secure storage; null before login. */
  getToken?: () => string | null;
  /** The install's random id (X-Device-Id), sent with every request. */
  getDeviceId?: () => string | null;
  /**
   * The session a request belongs to, handed to onUnauthorized: the bearer
   * token unless given (the web app sends none; its cookie carries the token).
   */
  getSession?: () => string | null;
  /**
   * A 401 answered a request sent with `token`. The session compares it with
   * the token it holds now, so a late 401 for an old token is ignored
   * (Flutter api_client.dart:269-273).
   */
  onUnauthorized?: (token: string | null, error: ApiError) => void;
  /** A 426: this build is too old; the app shows the update screen (F03). */
  onUpgradeRequired?: (error: ApiError) => void;
  /** A 423 `tenant_suspended`: the company's subscription is closed; the app shows the suspended screen. */
  onSuspended?: (error: ApiError) => void;
  /** Whether the server answered at all (the connection pill). */
  onReachability?: (online: boolean) => void;
  fetchImpl?: FetchLike;
}

export interface ApiClient {
  request<T>(path: string, options?: RequestOptions): Promise<T>;
}

/** Headers every v2 request carries (openapi.yaml, "الرؤوس"). */
export function baseHeaders(): Record<string, string> {
  return {
    Accept: 'application/json',
    'Accept-Language': 'ar',
    'X-App-Build': String(APP_BUILD),
    'X-App-Platform': Platform.OS === 'web' ? 'web' : Platform.OS === 'ios' ? 'ios' : 'android',
    // The web app's writes ride on its session cookie; the server requires this header with them (WebAppSession).
    ...(Platform.OS === 'web' ? { 'X-Requested-With': 'XMLHttpRequest' } : {}),
  };
}

function buildUrl(baseUrl: string, path: string, query?: RequestOptions['query']): string {
  const url = `${baseUrl.replace(/\/+$/, '')}/${path.replace(/^\/+/, '')}`;
  const params = Object.entries(query ?? {})
    .filter((entry): entry is [string, string | number] => entry[1] !== undefined)
    .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(String(value))}`);
  return params.length > 0 ? `${url}?${params.join('&')}` : url;
}

/** An address without its query, to tell a redirect from a re-encoded query. */
function withoutQuery(address: string): string {
  return address.split('?')[0].replace(/\/+$/, '');
}

async function readJson(response: Response): Promise<unknown> {
  const text = await response.text();
  if (text.trim() === '') {
    return null;
  }
  try {
    return JSON.parse(text) as unknown;
  } catch {
    return undefined;
  }
}

/**
 * A small typed client for /api/v2. It adds the build, platform and device
 * headers and the bearer token, times requests out, sets the trusted clock
 * from every answer's `Date` header (errors too), reports 401 and 426, and
 * turns every failure into ApiError (MOBILE-APP.md sections 4.3 and 7).
 */
export function createApiClient({
  baseUrl,
  getToken,
  getDeviceId,
  getSession,
  onUnauthorized,
  onUpgradeRequired,
  onSuspended,
  onReachability,
  fetchImpl = fetch,
}: ApiClientOptions): ApiClient {
  return {
    async request<T>(path: string, { method = 'GET', query, body, signal }: RequestOptions = {}): Promise<T> {
      const headers = baseHeaders();
      const token = getToken?.();
      const session = getSession ? getSession() : token;
      if (token) {
        headers.Authorization = `Bearer ${token}`;
      }
      const deviceId = getDeviceId?.();
      if (deviceId) {
        headers['X-Device-Id'] = deviceId;
      }
      if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
      }

      const controller = new AbortController();
      const timeout = setTimeout(() => controller.abort(), method === 'GET' ? READ_TIMEOUT_MS : WRITE_TIMEOUT_MS);
      if (signal?.aborted) {
        controller.abort();
      }
      signal?.addEventListener('abort', () => controller.abort());

      let response: Response;
      const sentAt = Date.now();
      const url = buildUrl(baseUrl, path, query);
      try {
        response = await fetchImpl(url, {
          method,
          headers,
          body: body === undefined ? undefined : JSON.stringify(body),
          signal: controller.signal,
          // The API is never meant to be reached through a redirect: a followed
          // one can lose the token (another scheme, host or port) or leave
          // https. Where the platform follows anyway, see `redirected` below.
          redirect: 'manual',
        });
      } catch {
        onReachability?.(false);
        throw ApiError.network();
      } finally {
        clearTimeout(timeout);
      }

      // A 429 says nothing sure about the connection (a busy shared address): the pill stays as it was.
      if (response.status !== 429) {
        onReachability?.(true);
      }
      observeServerTime(response.headers.get('Date'), sentAt, Date.now());
      const payload = await readJson(response);
      // Android's networking follows redirects whatever `redirect` says; an
      // answer from another address is not this session's answer.
      const redirected = response.redirected || (Boolean(response.url) && withoutQuery(response.url) !== withoutQuery(url));
      if (response.status >= 300 && response.status < 400) {
        throw parseApiError(response.status, undefined, response.headers);
      }
      if (!response.ok) {
        const error = parseApiError(response.status, payload, response.headers);
        if (response.status === 401 && !redirected) {
          onUnauthorized?.(session ?? null, error);
        } else if (response.status === 426) {
          onUpgradeRequired?.(error);
        } else if (response.status === 423 && error.code === 'tenant_suspended') {
          onSuspended?.(error);
        }
        throw error;
      }
      if (payload === undefined) {
        throw parseApiError(response.status, undefined, response.headers);
      }
      return payload as T;
    },
  };
}

/** GET /tenants/resolve on the platform domain: a company code to its own API address. */
export function resolveTenant(code: string, options: { fetchImpl?: FetchLike; signal?: AbortSignal } = {}): Promise<TenantResolution> {
  return createApiClient({ baseUrl: platformApiUrl(), fetchImpl: options.fetchImpl }).request<TenantResolution>('tenants/resolve', {
    query: { code },
    signal: options.signal,
  });
}
