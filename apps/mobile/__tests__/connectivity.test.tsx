import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { renderHook, waitFor } from '@testing-library/react-native';
import { AppState } from 'react-native';

import { PROBE_OFFLINE_MS, PROBE_ONLINE_MS, probeConnection, useConnectivity } from '@/hooks/useConnectivity';
import { useSessionStore } from '@/store/session';

import { mockServer, signedIn } from './support/screens';

beforeEach(() => signedIn());
afterEach(() => {
  (AppState as { currentState: string }).currentState = 'active';
  jest.useRealTimers();
  jest.restoreAllMocks();
});

const versionCalls = (server: ReturnType<typeof mockServer>) => server.mock.calls.filter(([url]) => String(url).endsWith('app/version'));

describe('the connection pill', () => {
  it('goes offline when a probe fails and back when the server answers', async () => {
    mockServer({});
    await probeConnection();
    expect(useSessionStore.getState().online).toBe(false);

    mockServer({ 'GET app/version': () => ({ body: { platform: 'android' } }) });
    await probeConnection();
    expect(useSessionStore.getState().online).toBe(true);
  });

  it('a 429 proves nothing: the pill stays as it was', async () => {
    mockServer({ 'GET app/version': () => ({ status: 429, body: { message: 'كثير', code: 'rate_limited' } }) });
    useSessionStore.getState().setOnline(false);
    await probeConnection();
    expect(useSessionStore.getState().online).toBe(false);

    useSessionStore.getState().setOnline(true);
    await probeConnection();
    expect(useSessionStore.getState().online).toBe(true);
  });

  it('probes rarely while online, sooner once offline, and not while signed out', async () => {
    jest.useFakeTimers();
    const server = mockServer({ 'GET app/version': () => ({ body: {} }) });
    const signedOut = await renderHook(() => useConnectivity(false));
    jest.advanceTimersByTime(PROBE_ONLINE_MS * 2);
    expect(server.mock.calls).toEqual([]);
    await signedOut.unmount();

    await renderHook(() => useConnectivity(true));
    jest.advanceTimersByTime(PROBE_ONLINE_MS - 1000);
    expect(versionCalls(server)).toHaveLength(0);
    jest.advanceTimersByTime(1100);
    await waitFor(() => expect(versionCalls(server)).toHaveLength(1));

    // A failed request puts the pill offline: the next look comes within the short interval.
    useSessionStore.getState().setOnline(false);
    jest.advanceTimersByTime(PROBE_OFFLINE_MS + 100);
    await waitFor(() => expect(versionCalls(server)).toHaveLength(2));
    await waitFor(() => expect(useSessionStore.getState().online).toBe(true));
  });

  it('does not probe while the app is inactive or in the background', async () => {
    jest.useFakeTimers();
    const server = mockServer({ 'GET app/version': () => ({ body: {} }) });
    (AppState as { currentState: string }).currentState = 'inactive';
    await renderHook(() => useConnectivity(true));

    jest.advanceTimersByTime(PROBE_ONLINE_MS * 3);

    expect(server.mock.calls).toEqual([]);
  });
});
