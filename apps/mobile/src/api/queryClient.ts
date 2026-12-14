import { hashKey, QueryClient, type QueryKey } from '@tanstack/react-query';

import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';

/**
 * Every cached answer belongs to one company, one user and one work branch:
 * they are part of each query's hash, so subscriber 12 of company A is never
 * shown as subscriber 12 of company B, nor user A's roster to user B, nor
 * one branch's boxes after switching to another.
 */
export function scopedQueryHash(queryKey: QueryKey): string {
  const tenant = useTenantStore.getState().tenant?.code ?? null;
  const me = useSessionStore.getState().me;
  return hashKey([tenant, me?.user.id ?? null, me?.work_branch.current?.id ?? null, ...queryKey]);
}

/** The app's one query cache; emptied whenever the user or the company changes. */
export const queryClient = new QueryClient({ defaultOptions: { queries: { retry: 1, queryKeyHashFn: scopedQueryHash } } });
