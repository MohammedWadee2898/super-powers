import { hashKey, QueryClient, type QueryKey } from '@tanstack/react-query';

import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';

/**
 * Every cached answer belongs to one company and one user: the company code
 * and user id are part of each query's hash, so subscriber 12 of company A is
 * never shown as subscriber 12 of company B, nor user A's roster to user B.
 */
export function scopedQueryHash(queryKey: QueryKey): string {
  const tenant = useTenantStore.getState().tenant?.code ?? null;
  const user = useSessionStore.getState().me?.user.id ?? null;
  return hashKey([tenant, user, ...queryKey]);
}

/** The app's one query cache; emptied whenever the user or the company changes. */
export const queryClient = new QueryClient({ defaultOptions: { queries: { retry: 1, queryKeyHashFn: scopedQueryHash } } });
