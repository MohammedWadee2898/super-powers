import type { CurrentTenant } from '@/store/tenant';

/**
 * The company a web page was served for (the meta tag Laravel adds at /app on
 * a company's address); none on a phone, which keeps the company it saved
 * (webCompany.web.ts is the web build's).
 */
export async function pageCompany(): Promise<CurrentTenant | null> {
  return null;
}

/** On the web, moves to the company's own /app after its code was found; on a phone there is nothing to move to. */
export function openCompanyApp(_apiBaseUrl: string): boolean {
  return false;
}
