import { router } from 'expo-router';
import { useState } from 'react';

import { ApiError } from '@/api/errors';
import { deleteStoredSession } from '@/auth/secureStorage';
import { openDatabase } from '@/db/database';
import { saveTenant } from '@/db/tenant';
import { ar } from '@/i18n/ar';
import { isValidCompanyCode, normalizeCompanyCode } from '@/tenant/companyCode';
import { resolveCompany } from '@/tenant/resolve';
import { openCompanyApp } from '@/tenant/webCompany';
import { useTenantStore } from '@/store/tenant';
import { BodyText, PrimaryKey, Screen, TextInputField } from '@/ui';

/** F01, company code: GET /tenants/resolve on the platform, saved once on the phone. */
export default function CompanyCodeScreen() {
  const [code, setCode] = useState('');
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit() {
    const normalized = normalizeCompanyCode(code);
    if (!isValidCompanyCode(normalized)) {
      setError(ar.companyCode.invalid);
      return;
    }
    setBusy(true);
    try {
      const tenant = await resolveCompany(normalized, ar.companyCode.suspended);
      // On the web the app continues on the company's own address (same origin as its API).
      if (openCompanyApp(tenant.apiBaseUrl)) {
        return;
      }
      await saveTenant(await openDatabase(), tenant);
      // A token of another company's server means nothing here.
      await deleteStoredSession();
      useTenantStore.getState().setTenant(tenant);
      router.replace('/login');
    } catch (caught) {
      setError(caught instanceof ApiError ? caught.message : ar.common.offline);
    } finally {
      setBusy(false);
    }
  }

  return (
    <Screen title={ar.companyCode.title} scroll>
      <BodyText muted>{ar.companyCode.intro}</BodyText>
      <TextInputField
        label={ar.companyCode.label}
        value={code}
        onChangeText={(value) => {
          setCode(value);
          setError(null);
        }}
        placeholder={ar.companyCode.placeholder}
        error={error}
        ltr
        autoCapitalize="none"
        onSubmitEditing={() => void submit()}
      />
      <PrimaryKey onPress={() => void submit()} isDisabled={code.trim() === '' || busy}>
        {busy ? ar.companyCode.checking : ar.companyCode.submit}
      </PrimaryKey>
      <BodyText muted>{ar.companyCode.poweredBy}</BodyText>
    </Screen>
  );
}
