/** The rule GET /tenants/resolve applies to `code` (openapi.yaml). */
const COMPANY_CODE = /^[a-z0-9-]{2,40}$/;

/** Lower-cases the code and removes spaces, as the API asks the app to. */
export function normalizeCompanyCode(input: string): string {
  return input.replace(/\s+/g, '').toLowerCase();
}

export function isValidCompanyCode(code: string): boolean {
  return COMPANY_CODE.test(code);
}
