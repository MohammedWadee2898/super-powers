import { router, useLocalSearchParams } from 'expo-router';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { DataList, EmptyState, Figure, ListRow, LoadingState, ltr, Notice, Screen, SecondaryKey } from '@/ui';

/** F15: the subscriber's financial transactions, page by page. */
export default function TransactionsScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const list = usePaged(['transactions', Number(id)], (page) => admin.transactions(appApi(), Number(id), page));

  return (
    <Screen title={ar.history.title} onBack={() => router.back()}>
      {list.first?.balance ? <Figure label={ar.statement.balance} value={formatMoney(list.first.balance)} unit={ar.common.shekel} /> : null}
      {list.query.isError ? <Notice tone="bad" title={errorText(list.query.error)} actionLabel={ar.common.retry} onAction={() => void list.query.refetch()} /> : null}
      {list.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={list.rows}
        keyOf={(line) => line.id}
        empty={list.query.isSuccess ? <EmptyState label={ar.history.empty} /> : undefined}
        footer={list.hasMore ? <SecondaryKey onPress={list.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item: line }) => (
          <ListRow
            title={line.is_cancelled ? `${line.type_label} (${ar.statement.cancelled})` : line.type_label}
            detail={[ltr(line.date), line.voucher_number ? ltr(line.voucher_number) : null, line.description].filter(Boolean).join(' · ')}
            trailing={<Figure label={ar.statement.balanceAfter(ltr(formatMoney(line.balance_after)))} value={`${line.is_credit ? '-' : '+'}${formatMoney(line.amount)}`} tone={line.is_credit ? 'pay' : 'owe'} />}
          />
        )}
      />
    </Screen>
  );
}
