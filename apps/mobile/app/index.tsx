import { Redirect, type Href } from 'expo-router';
import { useEffect, useState } from 'react';

import { restoreSession } from '@/auth/session';
import { openDatabase } from '@/db/database';
import { loadTenant } from '@/db/tenant';
import { useTenantStore } from '@/store/tenant';
import { LoadingState, Screen } from '@/ui';

/** Start: the saved company, then the remembered session; no network needed. */
export default function Index() {
  const [target, setTarget] = useState<Href | null>(null);

  useEffect(() => {
    void (async () => {
      const tenant = await loadTenant(await openDatabase());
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
