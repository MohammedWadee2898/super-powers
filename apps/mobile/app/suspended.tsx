import { router } from 'expo-router';

import { ar } from '@/i18n/ar';
import { useSessionStore } from '@/store/session';
import { BodyText, Notice, PrimaryKey, Screen } from '@/ui';

/**
 * A 423 `tenant_suspended` from any request: the company's subscription ended
 * or was stopped by the platform. The company's data and what is queued on the
 * phone stay as they are; a payment recorded by the platform opens the
 * account again, then «إعادة المحاولة» returns to the app.
 */
export default function SuspendedScreen() {
  const suspended = useSessionStore((state) => state.suspended);

  function retry() {
    useSessionStore.getState().clearSuspended();
    router.replace('/home');
  }

  return (
    <Screen title={ar.suspendedScreen.title} scroll>
      <Notice tone="warn" title={suspended?.message ?? ar.suspendedScreen.title} />
      <BodyText>{ar.suspendedScreen.intro}</BodyText>
      <BodyText muted>{ar.suspendedScreen.renew}</BodyText>
      <PrimaryKey onPress={retry}>{ar.suspendedScreen.retry}</PrimaryKey>
    </Screen>
  );
}
