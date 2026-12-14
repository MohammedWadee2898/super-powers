import { router } from 'expo-router';
import { useState } from 'react';

import { ApiError } from '@/api/errors';
import { signOut, switchWorkBranch } from '@/auth/session';
import { useOneAtATime } from '@/hooks/useOneAtATime';
import { ar } from '@/i18n/ar';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';
import { BodyText, ChoiceGroup, DangerKey, Notice, Screen, Section } from '@/ui';

/** F20, the account: who is signed in, where, and sign-out (refused while readings wait). */
export default function AccountScreen() {
  const me = useSessionStore((state) => state.me);
  const busy = useSessionStore((state) => state.busy);
  const tenant = useTenantStore((state) => state.tenant);
  const [error, setError] = useState<string | null>(null);
  const [branchMessage, setBranchMessage] = useState<string | null>(null);
  const branchSwitch = useOneAtATime();
  const branch = me?.work_branch;

  async function changeBranch(value: string) {
    await branchSwitch.run(async () => {
      setError(null);
      try {
        const updated = await switchWorkBranch(value === 'all' ? null : Number(value));
        setBranchMessage(ar.workBranch.changed(updated.work_branch.current?.name ?? ar.workBranch.all));
      } catch (caught) {
        setError(caught instanceof ApiError ? caught.message : ar.common.offline);
      }
    });
  }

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
      {branch?.can_switch && (branch.options ?? []).length > 0 ? (
        <Section title={ar.workBranch.title}>
          <ChoiceGroup
            label={ar.workBranch.title}
            options={[{ value: 'all', label: ar.workBranch.all }, ...(branch.options ?? []).map((option) => ({ value: String(option.id), label: option.name }))]}
            value={branch.current ? String(branch.current.id) : 'all'}
            onChange={(value) => void changeBranch(value)}
            isDisabled={busy}
          />
          {branchMessage ? <Notice tone="good" title={branchMessage} /> : null}
        </Section>
      ) : null}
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
