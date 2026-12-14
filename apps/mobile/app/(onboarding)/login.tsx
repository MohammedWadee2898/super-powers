import { router } from 'expo-router';
import { useState } from 'react';

import { ApiError } from '@/api/errors';
import { forgetCompany, signIn } from '@/auth/session';
import { ar } from '@/i18n/ar';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';
import { BodyText, CheckBox, CompanyBadge, Notice, PrimaryKey, QuietKey, Screen, TextInputField } from '@/ui';

/** F02, sign in: POST /auth/login on the company's server. */
export default function LoginScreen() {
  const tenant = useTenantStore((state) => state.tenant);
  const endedMessage = useSessionStore((state) => state.endedMessage);
  const [username, setUsername] = useState('');
  const [password, setPassword] = useState('');
  const [remember, setRemember] = useState(true);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit() {
    if (username.trim() === '' || password === '') {
      setError(ar.login.missing);
      return;
    }
    setBusy(true);
    setError(null);
    try {
      await signIn({ username, password, remember });
      router.replace('/home');
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : ar.common.offline);
    } finally {
      setBusy(false);
    }
  }

  /** «تغيير الشركة», refused while readings or money wait on the phone. */
  async function changeCompany() {
    if (await forgetCompany()) {
      router.replace('/company');
    } else {
      setError(ar.login.changeCompanyBlocked);
    }
  }

  return (
    <Screen scroll>
      {tenant ? <CompanyBadge name={tenant.name} logoUrl={tenant.logoUrl} /> : null}
      <BodyText muted>{ar.login.title}</BodyText>
      {endedMessage ? <Notice tone="warn" title={ar.login.sessionEnded} description={endedMessage} /> : null}
      <TextInputField label={ar.login.username} value={username} onChangeText={setUsername} autoCapitalize="none" ltr />
      <TextInputField label={ar.login.password} value={password} onChangeText={setPassword} secureTextEntry ltr onSubmitEditing={() => void submit()} />
      <CheckBox label={ar.login.remember} checked={remember} onChange={setRemember} />
      {error ? <Notice tone="bad" title={error} /> : null}
      <PrimaryKey onPress={() => void submit()} isDisabled={busy}>
        {busy ? ar.login.signingIn : ar.login.submit}
      </PrimaryKey>
      <QuietKey onPress={() => void changeCompany()}>{ar.login.changeCompany}</QuietKey>
      <BodyText muted small>
        {ar.companyCode.poweredBy}
      </BodyText>
    </Screen>
  );
}
