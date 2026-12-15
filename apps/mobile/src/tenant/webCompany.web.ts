import type { CurrentTenant } from '@/store/tenant';

import { companyLogo } from './resolve';

/**
 * The company this page is for: Laravel's /app on a company's address names
 * it in <meta name="sp-company">, and its API is this page's own origin (no
 * company code, no cross-origin calls). None on the platform's address,
 * where the code is asked for.
 */
export async function pageCompany(): Promise<CurrentTenant | null> {
  const content = document.querySelector('meta[name="sp-company"]')?.getAttribute('content');
  if (!content) {
    return null;
  }
  try {
    const company = JSON.parse(content) as { code: string; name: string };
    const apiBaseUrl = `${window.location.origin}/api/v2`;
    return { code: company.code, name: company.name, apiBaseUrl, logoUrl: await companyLogo(`${apiBaseUrl}/brand`, apiBaseUrl) };
  } catch {
    return null;
  }
}

/** The platform's /app found the company by its code: the app continues on the company's own /app. */
export function openCompanyApp(apiBaseUrl: string): boolean {
  window.location.assign(apiBaseUrl.replace(/\/api\/v2\/?$/, '/app/login'));
  return true;
}
