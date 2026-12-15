import { resolveTenant } from '@/api/client';
import { ApiError } from '@/api/errors';
import type { CurrentTenant } from '@/store/tenant';

/**
 * F01: the company code to the company's API address, and its one small logo.
 * The logo is taken only from the company's own host and never as SVG
 * (Flutter api_client.dart rules); a missing logo is fine.
 */
export async function resolveCompany(code: string, suspendedMessage: string, fetchImpl: typeof fetch = fetch): Promise<CurrentTenant> {
  const resolution = await resolveTenant(code, { fetchImpl });
  if (resolution.status === 'suspended') {
    throw new ApiError({ status: 423, code: 'tenant_suspended', message: suspendedMessage });
  }
  return { code: resolution.code, name: resolution.name, apiBaseUrl: resolution.api_base_url, logoUrl: await companyLogo(resolution.brand_url, resolution.api_base_url, fetchImpl) };
}

/** The company's small logo from its brand, only from its own host and never SVG; null otherwise. */
export async function companyLogo(brandUrl: string, apiBaseUrl: string, fetchImpl: typeof fetch = fetch): Promise<string | null> {
  try {
    const response = await fetchImpl(brandUrl, { headers: { Accept: 'application/json' } });
    if (!response.ok) {
      return null;
    }
    const brand = (await response.json()) as { logos?: { icon?: string; main?: string } };
    const logo = brand.logos?.icon ?? brand.logos?.main ?? null;
    if (!logo || hostOf(logo) === null || hostOf(logo) !== hostOf(apiBaseUrl) || /\.svg(\?|$)/i.test(logo)) {
      return null;
    }
    return logo;
  } catch {
    return null;
  }
}

/** The host of an https address (React Native's URL has no `host`). */
function hostOf(url: string): string | null {
  return /^https:\/\/([^/?#]+)/i.exec(url)?.[1]?.toLowerCase() ?? null;
}
