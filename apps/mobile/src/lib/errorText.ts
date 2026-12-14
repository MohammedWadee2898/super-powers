import { ApiError } from '@/api/errors';
import { ar } from '@/i18n/ar';

/** What to tell the user about a failed request: the server's Arabic message, or "no connection". */
export function errorText(error: unknown): string {
  return error instanceof ApiError ? error.message : ar.common.offline;
}
