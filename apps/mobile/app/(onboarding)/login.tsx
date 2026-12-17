import { router } from 'expo-router';
import { useEffect, useState } from 'react';

import { ApiError } from '@/api/errors';
import { forgetCompany, hasPendingPasswordChange, restoreSession, signIn } from '@/auth/session';
import { ar } from '@/i18n/ar';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';
import { pageCompany } from '@/tenant/webCompany';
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

  useEffect(() => {
    if (useTenantStore.getState().tenant) {
      return;
    }
    // Opened straight at /app/login in a browser (the page painted before the app started): the page's
    // company, and a remembered session goes home. A phone always comes here with its company set.
    void (async () => {
      const company = await pageCompany();
      if (!company) {
        router.replace('/');
        return;
      }
      useTenantStore.getState().setTenant(company);
      if (await restoreSession()) {
        router.replace('/home');
      }
    })();
  }, []);

  async function submit() {
    // The company's server is resolved first (the page's company is fetched on a direct visit).
    if (!useTenantStore.getState().tenant) {
      return;
    }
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
      // A temporary password: replaced on the next screen, which then goes home.
      if (caught instanceof ApiError && caught.code === 'password_change_required' && hasPendingPasswordChange()) {
        setPassword('');
        router.push('/change-password');
        return;
      }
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
      <CompanyBadge name={tenant?.name ?? ''} logoUrl={tenant?.logoUrl} />
      <BodyText muted>{ar.login.title}</BodyText>
      {endedMessage ? <Notice tone="warn" title={ar.login.sessionEnded} description={endedMessage} /> : null}
      <TextInputField label={ar.login.username} value={username} onChangeText={setUsername} autoCapitalize="none" ltr />
      <TextInputField label={ar.login.password} value={password} onChangeText={setPassword} secureTextEntry ltr onSubmitEditing={() => void submit()} />
      <CheckBox label={ar.login.remember} checked={remember} onChange={setRemember} />
      {error ? <Notice tone="bad" title={error} /> : null}
      <PrimaryKey onPress={() => void submit()} isDisabled={busy || !tenant}>
        {busy ? ar.login.signingIn : ar.login.submit}
      </PrimaryKey>
      <QuietKey onPress={() => void changeCompany()}>{ar.login.changeCompany}</QuietKey>
      <BodyText muted small>
        {ar.companyCode.poweredBy}
      </BodyText>
    </Screen>
  );
}
