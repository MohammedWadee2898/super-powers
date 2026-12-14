import { Platform } from 'react-native';

import { APP_BUILD, PLATFORM_API_URL } from '@/config/app';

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
    'X-App-Platform': Platform.OS === 'ios' ? 'ios' : 'android',
  };
}

function buildUrl(baseUrl: string, path: string, query?: RequestOptions['query']): string {
  const url = `${baseUrl.replace(/\/+$/, '')}/${path.replace(/^\/+/, '')}`;
  const params = Object.entries(query ?? {})
    .filter((entry): entry is [string, string | number] => entry[1] !== undefined)
    .map(([key, value]) => `${encodeURIComponent(key)}=${encodeURIComponent(String(value))}`);
  return params.length > 0 ? `${url}?${params.join('&')}` : url;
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
 * A small typed client for /api/v2. It adds the build and platform headers and
 * the bearer token, times requests out, and turns every failure into ApiError.
 * The trusted clock, 401/426 handling and generated types come later
 * (MOBILE-APP.md sections 4.3, 7 and 10.1).
 */
export function createApiClient({ baseUrl, getToken, fetchImpl = fetch }: ApiClientOptions): ApiClient {
  return {
    async request<T>(path: string, { method = 'GET', query, body, signal }: RequestOptions = {}): Promise<T> {
      const headers = baseHeaders();
      const token = getToken?.();
      if (token) {
        headers.Authorization = `Bearer ${token}`;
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
      try {
        response = await fetchImpl(buildUrl(baseUrl, path, query), {
          method,
          headers,
          body: body === undefined ? undefined : JSON.stringify(body),
          signal: controller.signal,
        });
      } catch {
        throw ApiError.network();
      } finally {
        clearTimeout(timeout);
      }

      const payload = await readJson(response);
      if (!response.ok) {
        throw parseApiError(response.status, payload, response.headers);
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
  return createApiClient({ baseUrl: PLATFORM_API_URL, fetchImpl: options.fetchImpl }).request<TenantResolution>('tenants/resolve', {
    query: { code },
    signal: options.signal,
  });
}
