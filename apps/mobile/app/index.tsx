import { Redirect, type Href } from 'expo-router';
import { useEffect, useState } from 'react';

import { restoreSession } from '@/auth/session';
import { openDatabase } from '@/db/database';
import { loadTenant } from '@/db/tenant';
import { useTenantStore } from '@/store/tenant';
import { pageCompany } from '@/tenant/webCompany';
import { LoadingState, Screen } from '@/ui';

/** Start: the page's or the saved company, then the remembered session; no network needed on a phone. */
export default function Index() {
  const [target, setTarget] = useState<Href | null>(null);

  useEffect(() => {
    void (async () => {
      // On the web, the company whose address served the page; on a phone, the one it saved.
      const tenant = (await pageCompany()) ?? (await loadTenant(await openDatabase()));
      if (!tenant) {
        setTarget('/company');
        return;
      }
      useTenantStore.getState().setTenant(tenant);
      setTarget((await restoreSession()) ? '/home' : '/login');
    })();
  }, []);

  if (!target) {
    return (
      <Screen>
        <LoadingState />
      </Screen>
    );
  }
  return <Redirect href={target} />;
}
