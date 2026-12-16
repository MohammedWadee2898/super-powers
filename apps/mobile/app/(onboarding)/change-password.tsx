import { router } from 'expo-router';
import { useEffect, useState } from 'react';

import { ApiError } from '@/api/errors';
import { changeTemporaryPassword, hasPendingPasswordChange } from '@/auth/session';
import { ar } from '@/i18n/ar';
import { useTenantStore } from '@/store/tenant';
import { BodyText, CompanyBadge, Notice, PrimaryKey, QuietKey, Screen, TextInputField } from '@/ui';

/**
 * «غيّر كلمة المرور»: opened by the sign-in when the password is temporary (a
 * new company's first Super Admin). POST /password with the sign-in's ticket,
 * then home. Without a ticket (a reload, or one that ran out) back to sign-in.
 */
export default function ChangePasswordScreen() {
  const tenant = useTenantStore((state) => state.tenant);
  const [password, setPassword] = useState('');
  const [confirmation, setConfirmation] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [expired, setExpired] = useState(false);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    if (!hasPendingPasswordChange()) {
      router.replace('/login');
    }
  }, []);

  async function submit() {
    if (password === '' || confirmation === '') {
      setError(ar.changePassword.missing);
      return;
    }
    if (password !== confirmation) {
      setError(ar.changePassword.mismatch);
      return;
    }
    setBusy(true);
    setError(null);
    try {
      await changeTemporaryPassword({ password, confirmation });
      router.replace('/home');
    } catch (caught) {
      setExpired(caught instanceof ApiError && caught.status === 401);
      setError(caught instanceof ApiError ? caught.message : ar.common.offline);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen scroll>
      <CompanyBadge name={tenant?.name ?? ''} logoUrl={tenant?.logoUrl} />
      <BodyText>{ar.changePassword.title}</BodyText>
      <Notice tone="warn" title={ar.changePassword.intro} />
      <TextInputField label={ar.changePassword.password} value={password} onChangeText={setPassword} secureTextEntry ltr />
      <TextInputField label={ar.changePassword.confirmation} value={confirmation} onChangeText={setConfirmation} secureTextEntry ltr onSubmitEditing={() => void submit()} />
      {error ? <Notice tone="bad" title={error} /> : null}
      <PrimaryKey onPress={() => void submit()} isDisabled={busy || expired}>
        {busy ? ar.changePassword.saving : ar.changePassword.submit}
      </PrimaryKey>
      <QuietKey onPress={() => router.replace('/login')}>{ar.changePassword.backToLogin}</QuietKey>
    </Screen>
  );
}
