import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';
import { FlatList, View } from 'react-native';

import { appApi } from '@/api/appClient';
import { endpoints } from '@/api/endpoints';
import { ApiError } from '@/api/errors';
import { usePendingMoney } from '@/hooks/field';
import { useDebounced } from '@/hooks/useDebounced';
import { ar } from '@/i18n/ar';
import { formatMoney } from '@/money/amounts';
import { BodyText, EmptyState, Figure, ListRow, LoadingState, ltr, Notice, Screen, SearchInput, Section, SecondaryKey } from '@/ui';

/** F09: find a subscriber (online), with today's total and any unconfirmed money on top. */
export default function CollectionsScreen() {
  const [search, setSearch] = useState('');
  const term = useDebounced(search.trim(), 300);
  const pending = usePendingMoney().data ?? [];

  const today = useQuery({ queryKey: ['collections-today'], queryFn: () => endpoints.todayCollections(appApi()), retry: false });
  const results = useQuery({
    queryKey: ['subscriptions', term],
    queryFn: ({ signal }) => endpoints.searchSubscriptions(appApi(), { search: term }, signal),
    enabled: term.length >= 2,
  });

  return (
    <Screen title={ar.collections.title} onBack={() => router.back()}>
      {pending.map((item) => (
        <Notice
          key={item.operation_id}
          tone="bad"
          title={ar.home.unconfirmedTitle}
          description={item.summary}
          actionLabel={ar.home.resume}
          onAction={() => router.push(item.kind === 'split' ? `/collections/${item.subscription_id}/split` : `/collections/${item.subscription_id}/pay`)}
        />
      ))}
      {today.data ? (
        <Section>
          <View className="flex-row items-end justify-between gap-3">
            <Figure label={ar.collections.today} value={formatMoney(today.data.total)} unit={ar.common.shekel} tone="pay" />
            <SecondaryKey onPress={() => router.push('/collections/today')}>{ar.collections.todayList}</SecondaryKey>
          </View>
        </Section>
      ) : null}
      <SearchInput label={ar.collections.search} value={search} onChange={setSearch} />
      {term.length < 2 ? <BodyText muted small>{ar.collections.searchHint}</BodyText> : null}
      {results.isError ? <Notice tone="bad" title={results.error instanceof ApiError ? results.error.message : ar.common.offline} /> : null}
      {results.isFetching && !results.data ? <LoadingState /> : null}
      <FlatList
        data={term.length >= 2 ? (results.data?.data ?? []) : []}
        keyExtractor={(item) => String(item.id)}
        contentContainerClassName="gap-3 pb-6"
        keyboardShouldPersistTaps="handled"
        ListEmptyComponent={results.isSuccess && term.length >= 2 ? <EmptyState label={ar.collections.empty} /> : undefined}
        renderItem={({ item }) => (
          <ListRow
            title={item.full_name}
            detail={[ltr(item.account_number), item.meter_box_number ? ltr(item.meter_box_number) : null].filter(Boolean).join(' · ')}
            trailing={<BodyText>{`${ltr(formatMoney(item.balance))} ${ar.common.shekel}`}</BodyText>}
            onPress={() => router.push(`/collections/${item.id}`)}
          />
        )}
      />
    </Screen>
  );
}
