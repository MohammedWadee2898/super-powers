import { router } from 'expo-router';
import { useState } from 'react';

import { ApiError } from '@/api/errors';
import { signOut } from '@/auth/session';
import { ar } from '@/i18n/ar';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';
import { BodyText, DangerKey, Notice, Screen, Section } from '@/ui';

/** F20, the account: who is signed in, where, and sign-out (refused while readings wait). */
export default function AccountScreen() {
  const me = useSessionStore((state) => state.me);
  const busy = useSessionStore((state) => state.busy);
  const tenant = useTenantStore((state) => state.tenant);
  const [error, setError] = useState<string | null>(null);

  async function leave() {
    try {
      await signOut();
      router.replace('/login');
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : ar.common.offline);
    }
  }

  return (
    <Screen title={ar.account.title} onBack={() => router.back()} scroll footer={<DangerKey onPress={() => void leave()} isDisabled={busy}>{ar.account.signOut}</DangerKey>}>
      {error ? <Notice tone="bad" title={error} /> : null}
      <Section>
        <BodyText>{me?.user.name ?? ''}</BodyText>
        {me?.user.role_label ? <BodyText muted>{`${ar.account.role}: ${me.user.role_label}`}</BodyText> : null}
        {tenant ? <BodyText muted>{`${ar.account.company}: ${tenant.name}`}</BodyText> : null}
        {me?.work_branch.current ? <BodyText muted>{`${ar.account.branch}: ${me.work_branch.current.name}`}</BodyText> : null}
      </Section>
      {me && me.screens.length > 0 ? (
        <Section title={ar.account.permissions}>
          {me.screens.map((screen) => (
            <BodyText key={screen.key} small>
              {screen.title ?? screen.key}
            </BodyText>
          ))}
        </Section>
      ) : null}
      <BodyText muted small>
        {ar.account.poweredBy}
      </BodyText>
    </Screen>
  );
}
