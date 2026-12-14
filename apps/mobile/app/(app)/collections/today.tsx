import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { FlatList } from 'react-native';

import { appApi } from '@/api/appClient';
import { endpoints } from '@/api/endpoints';
import { ApiError } from '@/api/errors';
import { ar } from '@/i18n/ar';
import { formatMoney } from '@/money/amounts';
import { EmptyState, Figure, ListRow, LoadingState, ltr, Notice, Screen, Section } from '@/ui';

/** Today's payments of this collector: where to check an unconfirmed payment before recording another. */
export default function TodayCollectionsScreen() {
  const query = useQuery({ queryKey: ['collections-today'], queryFn: () => endpoints.todayCollections(appApi()) });
  const data = query.data;

  return (
    <Screen title={ar.collections.todayList} onBack={() => router.back()}>
      {query.isError ? <Notice tone="bad" title={query.error instanceof ApiError ? query.error.message : ar.common.offline} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : null}
      {query.isLoading ? <LoadingState /> : null}
      {data ? (
        <Section>
          <Figure label={ar.collections.today} value={formatMoney(data.total)} unit={ar.common.shekel} tone="pay" large />
        </Section>
      ) : null}
      <FlatList
        data={data?.data ?? []}
        keyExtractor={(item) => String(item.id)}
        contentContainerClassName="gap-3 pb-6"
        ListEmptyComponent={data ? <EmptyState label={ar.collections.todayEmpty} /> : undefined}
        renderItem={({ item }) => (
          <ListRow
            title={item.subscription}
            detail={[item.payment_method === 'cash' ? ar.collections.cash : ar.collections.transfer, item.voucher_number ? ltr(item.voucher_number) : null, item.reference_number ? ltr(item.reference_number) : null].filter(Boolean).join(' · ')}
            trailing={<Figure label={item.currency} value={formatMoney(item.amount)} />}
          />
        )}
      />
    </Screen>
  );
}
