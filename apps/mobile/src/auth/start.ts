import { restoreSession } from '@/auth/session';
import { openDatabase } from '@/db/database';
import { loadTenant } from '@/db/tenant';
import { useTenantStore } from '@/store/tenant';
import { pageCompany } from '@/tenant/webCompany';

/** Where a start leads: the company code, the sign-in, or (a remembered session) the app itself. */
export type StartTarget = '/company' | '/login' | 'signed-in';

/**
 * The start: the page's or the saved company, then the remembered session; no
 * network needed on a phone. A refresh or a link to an inner screen runs it
 * too, so the reader stays where the address says.
 */
export async function resolveStart(): Promise<StartTarget> {
  // On the web, the company whose address served the page; on a phone, the one it saved.
  const tenant = (await pageCompany()) ?? (await loadTenant(await openDatabase()));
  if (!tenant) {
    return '/company';
  }
  useTenantStore.getState().setTenant(tenant);
  return (await restoreSession()) ? 'signed-in' : '/login';
}
