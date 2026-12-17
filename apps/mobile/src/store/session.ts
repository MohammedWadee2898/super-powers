import { create } from 'zustand';

import type { AppVersion, Me, Suspension } from '@/api/types';

interface SessionState {
  /** The bearer token in memory; its durable copy is in secure storage. */
  token: string | null;
  deviceId: string | null;
  me: Me | null;
  /** Why the session ended on its own (401, device limit), shown on the sign-in screen. */
  endedMessage: string | null;
  /** Set by a 426: the update screen takes over. */
  upgrade: { message: string; update: AppVersion | null } | null;
  /** Set by a 423 `tenant_suspended`: the suspended screen takes over (the company's data and the phone's queue are untouched). */
  suspended: { message: string; suspension: Suspension | null } | null;
  /** An upload or a payment is under way: nothing may sign out or reload under it. */
  busy: boolean;
  /** Whether the server answered the last request (the connection pill). */
  online: boolean;
  setDeviceId: (deviceId: string) => void;
  signIn: (token: string, me: Me | null) => void;
  setMe: (me: Me) => void;
  end: (message: string | null) => void;
  requireUpgrade: (message: string, update: AppVersion | null) => void;
  markSuspended: (message: string, suspension?: Suspension | null) => void;
  clearSuspended: () => void;
  setBusy: (busy: boolean) => void;
  setOnline: (online: boolean) => void;
}

/** Who is signed in on this phone (small UI state, MOBILE-APP.md section 2). */
export const useSessionStore = create<SessionState>()((set) => ({
  token: null,
  deviceId: null,
  me: null,
  endedMessage: null,
  upgrade: null,
  suspended: null,
  busy: false,
  online: true,
  setDeviceId: (deviceId) => set({ deviceId }),
  signIn: (token, me) => set({ token, me, endedMessage: null }),
  setMe: (me) => set({ me }),
  end: (message) => set({ token: null, me: null, endedMessage: message }),
  requireUpgrade: (message, update) => set({ upgrade: { message, update } }),
  markSuspended: (message, suspension = null) => set({ suspended: { message, suspension } }),
  clearSuspended: () => set({ suspended: null }),
  setBusy: (busy) => set({ busy }),
  setOnline: (online) => set((state) => (state.online === online ? state : { online })),
}));
