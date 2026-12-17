import { useQuery } from '@tanstack/react-query';
import { Redirect, router, Stack, usePathname } from 'expo-router';

import { refreshMe } from '@/auth/session';
import { usePendingTotal } from '@/hooks/field';
import { useConnectivity } from '@/hooks/useConnectivity';
import { ar } from '@/i18n/ar';
import { tabOf, tabsFor } from '@/screens/tabs';
import { useSessionStore } from '@/store/session';
import { AppFrame, StatusStrip, TabBar } from '@/ui';

/**
 * The signed-in screens. A 401 for this session sends the reader to sign in,
 * a 426 to the update screen; /me is fetched on entry and on return to the app.
 * The connection and pending pills are always on top; the four tabs show on
 * the tabs' own screens.
 */
export default function SignedInLayout() {
  const token = useSessionStore((state) => state.token);
  const upgrade = useSessionStore((state) => state.upgrade);
  const me = useSessionStore((state) => state.me);
  const online = useSessionStore((state) => state.online);
  const pending = usePendingTotal();
  useConnectivity(token !== null);
  const pathname = usePathname();
  const tabs = tabsFor(me);
  const current = tabOf(pathname, tabs);

  useQuery({ queryKey: ['me'], queryFn: refreshMe, enabled: token !== null, refetchOnWindowFocus: true, retry: false });

  if (upgrade) {
    return <Redirect href="/update-required" />;
  }
  if (!token) {
    return <Redirect href="/login" />;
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
