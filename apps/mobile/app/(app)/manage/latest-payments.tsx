import { router, useLocalSearchParams } from 'expo-router';

import { admin } from '@/api/adminEndpoints';
import type { Days } from '@/api/adminTypes';
import { appApi } from '@/api/appClient';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { localDateTime } from '@/lib/dates';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { DataList, EmptyState, Figure, ListRow, LoadingState, ltr, Notice, Screen, SecondaryKey } from '@/ui';

/** The dashboard's latest payments of the period, page by page. */
export default function LatestPaymentsScreen() {
  const { days } = useLocalSearchParams<{ days?: string }>();
  const period = ([7, 30, 90].includes(Number(days)) ? Number(days) : 30) as Days;
  const list = usePaged(['latest-payments', period], (page) => admin.latestPayments(appApi(), { days: period, page }));

  return (
    <Screen title={ar.latestPayments.title} onBack={() => router.back()}>
      {list.first ? <Figure label={ar.latestPayments.sum} value={formatMoney(list.first.sum)} unit={ar.common.shekel} tone="pay" /> : null}
      {list.query.isError ? <Notice tone="bad" title={errorText(list.query.error)} actionLabel={ar.common.retry} onAction={() => void list.query.refetch()} /> : null}
      {list.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={list.rows}
        keyOf={(payment) => payment.id}
        empty={list.query.isSuccess ? <EmptyState label={ar.latestPayments.empty} /> : undefined}
        footer={list.hasMore ? <SecondaryKey onPress={list.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item: payment }) => (
          <ListRow
            title={payment.cancelled ? `${payment.subscriber} (${ar.statement.cancelled})` : payment.subscriber}
            detail={ar.latestPayments.row(ltr(localDateTime(payment.recorded_at)), payment.recorded_by, payment.voucher_number ? ltr(payment.voucher_number) : null)}
            trailing={<Figure label={payment.is_cash ? ar.dashboard.cash : (payment.bank_name ?? ar.dashboard.transfers)} value={formatMoney(payment.amount)} tone="pay" />}
            onPress={() => router.push(`/collections/${payment.subscription_id}`)}
          />
        )}
      />
    </Screen>
  );
}
