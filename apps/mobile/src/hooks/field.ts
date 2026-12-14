import { useQuery, useQueryClient } from '@tanstack/react-query';

import { appApi } from '@/api/appClient';
import { endpoints } from '@/api/endpoints';
import { readCache, writeCache } from '@/db/cache';
import { openDatabase } from '@/db/database';
import { listQueue } from '@/readings/queue';
import { assignedReadingRoster, type Roster } from '@/readings/roster';
import { useSessionStore } from '@/store/session';
import { listPendingMoney } from '@/sync/moneySubmitter';

/** Query keys of what lives on the phone; invalidate them after a change. */
export const localKeys = {
  queue: ['local', 'queue'] as const,
  pendingMoney: ['local', 'pending-money'] as const,
  roster: ['local', 'roster'] as const,
};

/** The signed-in user's id (from the last /me, offline too). */
export function useUserId(): number | null {
  return useSessionStore((state) => state.me?.user.id ?? null);
}

export function useQueue() {
  const userId = useUserId();
  return useQuery({
    queryKey: [...localKeys.queue, userId],
    queryFn: async () => (userId === null ? [] : listQueue(await openDatabase(), userId)),
    networkMode: 'always',
  });
}

export function usePendingMoney() {
  const userId = useUserId();
  return useQuery({
    queryKey: [...localKeys.pendingMoney, userId],
    queryFn: async () => (userId === null ? [] : listPendingMoney(await openDatabase(), userId)),
    networkMode: 'always',
  });
}

/**
 * The reading roster: the copy on the phone at once, then GET
 * /reading-assignments when it is older than five minutes. A failed refresh
 * keeps the saved roster (offline work).
 */
export function useRoster() {
  const queryClient = useQueryClient();
  const saved = useQuery({
    queryKey: localKeys.roster,
    queryFn: async () => (await readCache<Roster>(await openDatabase(), 'roster'))?.value ?? null,
    networkMode: 'always',
  });
  const remote = useQuery({
    queryKey: ['assignments'],
    queryFn: async () => {
      const roster = assignedReadingRoster(await endpoints.assignments(appApi()));
      await writeCache(await openDatabase(), 'roster', roster);
      queryClient.setQueryData(localKeys.roster, roster);
      return roster;
    },
    staleTime: 5 * 60 * 1000,
    retry: false,
  });
  return { roster: saved.data ?? null, isLoading: saved.isLoading || (saved.data === null && remote.isLoading), refreshFailed: remote.isError, refresh: remote.refetch };
}

/** GET /subscriptions/{id}; each answer is kept as the offline copy of the page (D4). */
export function useSubscription(subscriptionId: number, options: { refetchInterval?: number } = {}) {
  return useQuery({
    queryKey: ['subscription', subscriptionId],
    queryFn: async () => {
      const detail = await endpoints.subscription(appApi(), subscriptionId);
      await writeCache(await openDatabase(), `subscriber:${subscriptionId}`, detail);
      return detail;
    },
    refetchInterval: options.refetchInterval,
    retry: false,
  });
}
