import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { renderHook, waitFor } from '@testing-library/react-native';

import { PROBE_EVERY_MS, probeConnection, useConnectivity } from '@/hooks/useConnectivity';
import { useSessionStore } from '@/store/session';

import { mockServer, signedIn } from './support/screens';

beforeEach(() => signedIn());
afterEach(() => {
  jest.useRealTimers();
});

describe('the connection pill', () => {
  it('goes offline when a probe fails and back when the server answers', async () => {
    mockServer({});
    await probeConnection();
    expect(useSessionStore.getState().online).toBe(false);

    mockServer({ 'GET app/version': () => ({ body: { platform: 'android' } }) });
    await probeConnection();
    expect(useSessionStore.getState().online).toBe(true);
  });

  it('probes by itself every few seconds while signed in, and not while signed out', async () => {
    jest.useFakeTimers();
    const server = mockServer({});
    const signedOut = await renderHook(() => useConnectivity(false));
    jest.advanceTimersByTime(PROBE_EVERY_MS * 2);
    expect(server.mock.calls).toEqual([]);
    await signedOut.unmount();

    await renderHook(() => useConnectivity(true));
    expect(useSessionStore.getState().online).toBe(true);
    jest.advanceTimersByTime(PROBE_EVERY_MS + 100);

    await waitFor(() => expect(useSessionStore.getState().online).toBe(false));
    expect(server.mock.calls).toHaveLength(1);
  });
});
