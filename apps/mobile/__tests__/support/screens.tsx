import { jest } from '@jest/globals';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen } from '@testing-library/react-native';
import type { ReactElement } from 'react';

import type { Me } from '@/api/types';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';
import { AppProviders } from '@/ui';

export const API = 'https://ma.example.test/api/v2';

export function testQueryClient() {
  return new QueryClient({ defaultOptions: { queries: { retry: false, gcTime: Infinity }, mutations: { retry: false } } });
}

/** A screen inside the providers the app's root layout gives it. */
export function renderScreen(ui: ReactElement, client: QueryClient = testQueryClient()) {
  return render(
    <QueryClientProvider client={client}>
      <AppProviders>{ui}</AppProviders>
    </QueryClientProvider>,
  );
}

export function me(overrides: Partial<Me> = {}): Me {
  return {
    user: { id: 5, name: 'أبو أحمد', username: 'collector', role: 'collector', role_label: 'محصّل' },
    work_branch: { current: { id: 1, name: 'فرع غزة' } },
    permissions: [],
    plan: { features: ['mobile_app', 'field_readings', 'field_collections'] },
    screens: [
      { key: 'readings.entry', phase: '5a' },
      { key: 'collections.search', phase: '5a' },
      { key: 'some.future_screen', phase: '5b' },
    ],
    payment: {
      methods: ['cash', 'bank_transfer'],
      transfer_banks: [{ name: 'بنك فلسطين' }],
      sender_banks: [],
      currencies: [{ code: 'USD', label: 'دولار', rate: '3.70' }],
    },
    server_time: '2026-12-14T08:00:00Z',
    business_date: '2026-12-14',
    ...overrides,
  };
}

/** A signed-in collector of company "ma". */
export function signedIn(profile: Me = me()) {
  useTenantStore.getState().setTenant({ code: 'ma', name: 'شركة الكهرباء', apiBaseUrl: API, logoUrl: null });
  useSessionStore.setState({ token: 'token-1', deviceId: 'device-1', me: profile, endedMessage: null, upgrade: null, busy: false });
}

type Route = (body: unknown, url: string) => { status?: number; body?: unknown } | Promise<{ status?: number; body?: unknown }>;

/**
 * Answers fetch by "METHOD path" (path relative to the API, without the query).
 * An unknown request fails like a lost connection.
 */
export function mockServer(routes: Record<string, Route>) {
  const fetchMock = jest.fn(async (url: string, init: RequestInit = {}) => {
    const path = url.replace(API, '').replace(/^\//, '').split('?')[0];
    const route = routes[`${init.method ?? 'GET'} ${path}`];
    if (!route) {
      throw new TypeError(`Network request failed: ${init.method} ${path}`);
    }
    const { status = 200, body = {} } = await route(init.body ? JSON.parse(String(init.body)) : undefined, url);
    // A 204 has no body (Response refuses one).
    return new Response(status === 204 ? null : JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });
  });
  globalThis.fetch = fetchMock as unknown as typeof fetch;
  return fetchMock;
}

/** Types an amount on the pay screen's own keypad, key by key. */
export async function typeOnKeypad(amount: string) {
  for (const key of amount) {
    await fireEvent.press(screen.getByRole('button', { name: key === '.' ? 'فاصلة عشرية' : key }));
  }
}
