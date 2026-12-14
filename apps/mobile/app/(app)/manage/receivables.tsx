import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { useDebounced } from '@/hooks/useDebounced';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { BodyText, ChoiceGroup, DataList, EmptyState, Figure, ListRow, LoadingState, ltr, Notice, Row, Screen, SearchInput, SecondaryKey, Section } from '@/ui';

const AGES = ['all', '30', '60', '90'] as const;

/** M12: debts by age (online): the totals and buckets, then each debtor. */
export default function ReceivablesScreen() {
  const [age, setAge] = useState<(typeof AGES)[number]>('all');
  const [search, setSearch] = useState('');
  const term = useDebounced(search.trim(), 300);
  const list = usePaged(['receivables', age, term], (page, signal) => admin.receivables(appApi(), { age: age === 'all' ? undefined : age, search: term || undefined, page }, signal));
  const first = list.first;

  return (
    <Screen title={ar.receivables.title} onBack={() => router.back()}>
      <ChoiceGroup label={ar.receivables.age} options={AGES.map((value) => ({ value, label: ar.receivables.ages[value] }))} value={age} onChange={setAge} />
      <SearchInput label={ar.browse.search} value={search} onChange={setSearch} />
      {first ? (
        <Section>
          <Row gap="wide">
            <Figure label={ar.receivables.total} value={formatMoney(first.summary.total)} unit={ar.common.shekel} tone="owe" />
            <Figure label={ar.receivables.count} value={String(first.summary.count)} />
          </Row>
          {first.buckets.map((bucket) => (
            <BodyText key={bucket.key} small>{`${bucket.label}: ${ltr(formatMoney(bucket.amount))} (${ltr(bucket.share)}%)`}</BodyText>
          ))}
          {first.collection.collection_rate != null ? <BodyText muted small>{ar.receivables.rate(ltr(first.collection.collection_rate))}</BodyText> : null}
        </Section>
      ) : null}
      {list.query.isError ? <Notice tone="bad" title={errorText(list.query.error)} actionLabel={ar.common.retry} onAction={() => void list.query.refetch()} /> : null}
      {list.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={list.rows}
        keyOf={(row) => row.subscription_id}
        empty={list.query.isSuccess ? <EmptyState label={ar.receivables.empty} /> : undefined}
        footer={list.hasMore ? <SecondaryKey onPress={list.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item: row }) => (
          <ListRow
            title={row.full_name}
            detail={`${ltr(row.account_number)} · ${ar.receivables.row(row.status_label, row.oldest_days)}`}
            trailing={<BodyText>{`${ltr(formatMoney(row.balance))} ${ar.common.shekel}`}</BodyText>}
            onPress={() => router.push(`/collections/${row.subscription_id}`)}
          />
        )}
      />
    </Screen>
  );
}
