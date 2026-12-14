/**
 * Hand-written types for the parts of docs/saas/api-v2/openapi.yaml the app
 * uses so far. They will be replaced by types generated from that file.
 */

/** The fixed `code` of every v2 error (components.schemas.Error). */
export const API_ERROR_CODES = [
  'unauthenticated',
  'device_limit',
  'forbidden',
  'audit_only',
  'plan_feature_missing',
  'plan_limit_reached',
  'not_found',
  'operation_conflict',
  'operation_not_yours',
  'invalid_credentials',
  'validation_failed',
  'cycle_closed',
  'tenant_read_only',
  'tenant_suspended',
  'upgrade_required',
  'rate_limited',
  'server_error',
] as const;

export type ApiErrorCode = (typeof API_ERROR_CODES)[number];

/** components.schemas.AppVersion */
export interface AppVersion {
  min_build: number;
  latest_build: number;
  latest_version?: string;
  store_url?: string | null;
  message?: string | null;
}

/** components.schemas.Error */
export interface ApiErrorBody {
  message: string;
  code: ApiErrorCode;
  errors?: Record<string, string[]>;
  retry_after?: number;
  update?: AppVersion;
  request_id?: string;
}

/** components.schemas.TenantResolution (GET /tenants/resolve) */
export interface TenantResolution {
  code: string;
  name: string;
  status: 'trial' | 'active' | 'grace' | 'suspended';
  api_base_url: string;
  web_url?: string;
  brand_url: string;
}
