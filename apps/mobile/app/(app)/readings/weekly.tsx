import { useInfiniteQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';
import { FlatList } from 'react-native';

import { appApi } from '@/api/appClient';
import { endpoints } from '@/api/endpoints';
import { ApiError } from '@/api/errors';
import { useDebounced } from '@/hooks/useDebounced';
import { ar } from '@/i18n/ar';
import { formatReading } from '@/readings/rules';
import { ChoiceGroup, EmptyState, ListRow, LoadingState, ltr, Notice, Screen, SearchInput, SecondaryKey, StatusPill } from '@/ui';

/** F07, weekly readings (online, as in Flutter): pick a week, search, page on. */
export default function WeeklyReadingsScreen() {
  const [search, setSearch] = useState('');
  const [week, setWeek] = useState<string | null>(null);
  const term = useDebounced(search.trim(), 300);

  // The query key holds the search and week, so an older answer never replaces a newer one.
  const query = useInfiniteQuery({
    queryKey: ['weekly-readings', week, term],
    queryFn: ({ pageParam, signal }) => endpoints.weeklyReadings(appApi(), { week: week ?? undefined, search: term || undefined, page: pageParam }, signal),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
  });
  const first = query.data?.pages[0];
  const rows = query.data?.pages.flatMap((page) => page.data) ?? [];

  return (
    <Screen title={ar.weekly.title} onBack={() => router.back()}>
      <SearchInput label={ar.weekly.search} value={search} onChange={setSearch} />
      {first && first.week_options.length > 1 ? (
        <ChoiceGroup label={ar.weekly.week} options={first.week_options.slice(0, 4).map((option) => ({ value: option.value, label: option.label }))} value={week ?? first.week_start} onChange={setWeek} />
      ) : null}
      {query.isError ? <Notice tone="bad" title={query.error instanceof ApiError ? query.error.message : ar.common.offline} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : null}
      {query.isLoading ? <LoadingState /> : null}
      <FlatList
        data={rows}
        keyExtractor={(row) => String(row.id)}
        contentContainerClassName="gap-3 pb-6"
        ListEmptyComponent={query.isSuccess ? <EmptyState label={ar.weekly.empty} /> : undefined}
        renderItem={({ item }) => (
          <ListRow
            title={item.full_name}
            detail={`${ltr(item.account_number)} · ${ar.weekly.row(ltr(formatReading(item.current_reading)), ltr(formatReading(item.consumption)))}`}
            trailing={item.status ? <StatusPill label={item.status === 'approved' ? ar.readings.statusApproved : ar.readings.statusPending} tone={item.status === 'approved' ? 'good' : 'warn'} /> : undefined}
          />
        )}
        ListFooterComponent={query.hasNextPage ? <SecondaryKey onPress={() => void query.fetchNextPage()} isDisabled={query.isFetchingNextPage}>{ar.common.more}</SecondaryKey> : undefined}
      />
    </Screen>
  );
}
