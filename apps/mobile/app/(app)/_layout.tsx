import { useQuery } from '@tanstack/react-query';
import { Redirect, router, Stack, usePathname } from 'expo-router';
import { useEffect, useState } from 'react';

import { refreshMe } from '@/auth/session';
import { resolveStart, type StartTarget } from '@/auth/start';
import { usePendingTotal } from '@/hooks/field';
import { useConnectivity } from '@/hooks/useConnectivity';
import { ar } from '@/i18n/ar';
import { tabOf, tabsFor } from '@/screens/tabs';
import { useSessionStore } from '@/store/session';
import { AppFrame, LoadingState, Screen, StatusStrip, TabBar } from '@/ui';

/**
 * The signed-in screens. A 401 for this session sends the reader to sign in,
 * a 426 to the update screen, a 423 `tenant_suspended` to the suspended screen; /me is fetched on entry and on return to the app.
 * The connection and pending pills are always on top; the four tabs show on
 * the tabs' own screens.
 */
export default function SignedInLayout() {
  const token = useSessionStore((state) => state.token);
  const upgrade = useSessionStore((state) => state.upgrade);
  const suspended = useSessionStore((state) => state.suspended);
  const me = useSessionStore((state) => state.me);
  const online = useSessionStore((state) => state.online);
  const pending = usePendingTotal();
  useConnectivity(token !== null);
  const pathname = usePathname();
  const tabs = tabsFor(me);
  const current = tabOf(pathname, tabs);
  // A refresh or a link to an inner screen arrives with no session in memory: the remembered one is restored first, so the reader stays on that screen.
  const [restoring, setRestoring] = useState(token === null);
  // Where the reader goes when nothing could be restored: the company code (no company yet) or the sign-in.
  const [fallback, setFallback] = useState<StartTarget>('/login');

  useEffect(() => {
    if (token === null) {
      void resolveStart()
        .then(setFallback)
        .finally(() => setRestoring(false));
    }
    // Once, on entry: signing out later goes to the sign-in, never back through a restore.
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  useQuery({ queryKey: ['me'], queryFn: refreshMe, enabled: token !== null, refetchOnWindowFocus: true, retry: false });

  if (upgrade) {
    return <Redirect href="/update-required" />;
  }
  if (suspended) {
    return <Redirect href="/suspended" />;
  }
  if (!token) {
    if (restoring) {
      return (
        <Screen>
          <LoadingState />
        </Screen>
      );
    }
    return <Redirect href={fallback === '/company' ? '/company' : '/login'} />;
  }
  return (
    <AppFrame
      top={<StatusStrip online={online} pending={pending} onlineLabel={ar.status.online} offlineLabel={ar.status.offline} pendingLabel={ar.status.pending} />}
      bottom={current ? <TabBar tabs={tabs.map((tab) => ({ key: tab.key, label: tab.label, icon: tab.icon, active: tab.key === current.key, onPress: () => router.replace(tab.href) }))} /> : null}
    >
      <Stack screenOptions={{ headerShown: false, animation: 'fade', animationDuration: 150 }} />
    </AppFrame>
  );
}
