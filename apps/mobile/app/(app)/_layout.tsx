import { useQuery } from '@tanstack/react-query';
import { Redirect, Stack } from 'expo-router';

import { refreshMe } from '@/auth/session';
import { useSessionStore } from '@/store/session';

/**
 * The signed-in screens. A 401 for this session sends the reader to sign in,
 * a 426 to the update screen; /me is fetched on entry and on return to the app.
 */
export default function SignedInLayout() {
  const token = useSessionStore((state) => state.token);
  const upgrade = useSessionStore((state) => state.upgrade);

  useQuery({ queryKey: ['me'], queryFn: refreshMe, enabled: token !== null, refetchOnWindowFocus: true, retry: false });

  if (upgrade) {
    return <Redirect href="/update-required" />;
  }
  if (!token) {
    return <Redirect href="/login" />;
  }
  return <Stack screenOptions={{ headerShown: false }} />;
}
