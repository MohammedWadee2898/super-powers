import type { CurrentTenant } from '@/store/tenant';

import type { Db } from './types';

export async function loadTenant(db: Db): Promise<CurrentTenant | null> {
  const row = await db.getFirstAsync<{ code: string; name: string; api_base_url: string; brand: string | null }>(
    'SELECT code, name, api_base_url, brand FROM tenant WHERE id = 1',
  );
  if (!row) {
    return null;
  }
  return { code: row.code, name: row.name, apiBaseUrl: row.api_base_url, logoUrl: row.brand };
}

/** The company stays chosen until "change company" on the sign-in screen. */
export async function saveTenant(db: Db, tenant: CurrentTenant): Promise<void> {
  await db.runAsync(
    `INSERT INTO tenant (id, code, name, api_base_url, brand, saved_at) VALUES (1, ?, ?, ?, ?, ?)
     ON CONFLICT(id) DO UPDATE SET code = excluded.code, name = excluded.name, api_base_url = excluded.api_base_url, brand = excluded.brand, saved_at = excluded.saved_at`,
    tenant.code,
    tenant.name,
    tenant.apiBaseUrl,
    tenant.logoUrl,
    new Date().toISOString(),
  );
}

export async function forgetTenant(db: Db): Promise<void> {
  await db.runAsync('DELETE FROM tenant');
}
