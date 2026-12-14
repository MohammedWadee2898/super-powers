import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import type { LedgerPeriod } from '@/api/adminTypes';
import { appApi } from '@/api/appClient';
import { useDebounced } from '@/hooks/useDebounced';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { ChoiceGroup, DataList, EmptyState, Figure, ListRow, LoadingState, ltr, Notice, Row, Screen, SearchInput, SecondaryKey, Section } from '@/ui';

const PERIODS: LedgerPeriod[] = ['today', '7', '30', 'month', 'all'];

/** M11: the financial log (online): the period's totals, then every line. */
export default function LedgerScreen() {
  const [period, setPeriod] = useState<LedgerPeriod>('today');
  const [search, setSearch] = useState('');
  const term = useDebounced(search.trim(), 300);
  const list = usePaged(['ledger', period, term], (page, signal) => admin.ledger(appApi(), { period, search: term || undefined, page }, signal));
  const totals = list.first?.totals;

  return (
    <Screen title={ar.ledger.title} onBack={() => router.back()}>
      <ChoiceGroup label={ar.ledger.period} options={PERIODS.map((value) => ({ value, label: ar.ledger.periods[value] }))} value={period} onChange={setPeriod} />
      <SearchInput label={ar.ledger.search} value={search} onChange={setSearch} />
      {totals ? (
        <Section>
          <Row gap="wide">
            <Figure label={ar.ledger.charged} value={formatMoney(totals.charged)} tone="owe" />
            <Figure label={ar.ledger.credited} value={formatMoney(totals.credited)} tone="pay" />
            <Figure label={ar.ledger.net} value={formatMoney(totals.net)} />
          </Row>
        </Section>
      ) : null}
      {list.query.isError ? <Notice tone="bad" title={errorText(list.query.error)} actionLabel={ar.common.retry} onAction={() => void list.query.refetch()} /> : null}
      {list.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={list.rows}
        keyOf={(line) => line.id}
        empty={list.query.isSuccess ? <EmptyState label={ar.ledger.empty} /> : undefined}
        footer={list.hasMore ? <SecondaryKey onPress={list.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item: line }) => (
          <ListRow
            title={`${line.subscription_name} · ${line.type_label}`}
            detail={[ar.ledger.line(ltr(line.day), ltr(line.time), line.recorded_by_name), line.voucher_number ? ltr(line.voucher_number) : null, line.is_cancelled ? ar.statement.cancelled : null].filter(Boolean).join(' · ')}
            trailing={<Figure label={line.payment_method_label ?? ''} value={`${line.is_credit ? '-' : '+'}${formatMoney(line.amount)}`} tone={line.is_credit ? 'pay' : 'owe'} />}
            onPress={() => router.push(`/collections/${line.subscription_id}`)}
          />
        )}
      />
    </Screen>
  );
}
