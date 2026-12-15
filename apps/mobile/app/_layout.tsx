import '../global.css';

import { focusManager, QueryClientProvider } from '@tanstack/react-query';
import { Stack } from 'expo-router';
import { useEffect } from 'react';
import { AppState } from 'react-native';

import { queryClient } from '@/api/queryClient';
import { forceRightToLeft } from '@/i18n/rtl';
import { registerServiceWorker } from '@/platform/serviceWorker';
import { AppProviders } from '@/ui';

forceRightToLeft();
registerServiceWorker();

export default function RootLayout() {
  // Coming back to the app refreshes what is on screen (/me, the roster when stale).
  useEffect(() => {
    const subscription = AppState.addEventListener('change', (state) => focusManager.setFocused(state === 'active'));
    return () => subscription.remove();
  }, []);

  return (
    <QueryClientProvider client={queryClient}>
      <AppProviders>
        <Stack screenOptions={{ headerShown: false }} />
      </AppProviders>
    </QueryClientProvider>
  );
}
