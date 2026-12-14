import { useInfiniteQuery } from '@tanstack/react-query';

import type { Paginated } from '@/api/types';

/**
 * A paged list (?page=…, { data, meta }): its rows so far, its first page (for
 * the totals that come with it) and the next page on request. The key holds
 * every filter, so an older answer never replaces a newer one.
 */
export function usePaged<Page extends Paginated<unknown>>(key: readonly unknown[], fetchPage: (page: number, signal: AbortSignal) => Promise<Page>, options: { enabled?: boolean } = {}) {
  const query = useInfiniteQuery({
    queryKey: key,
    queryFn: ({ pageParam, signal }) => fetchPage(pageParam, signal),
    initialPageParam: 1,
    getNextPageParam: (last: Page) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
    enabled: options.enabled,
  });
  return {
    query,
    first: query.data?.pages[0] ?? null,
    rows: (query.data?.pages.flatMap((page) => page.data) ?? []) as Page['data'],
    hasMore: Boolean(query.hasNextPage),
    loadMore: () => void query.fetchNextPage(),
  };
}
