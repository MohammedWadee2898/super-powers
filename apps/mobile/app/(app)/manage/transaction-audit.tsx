import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import type { AuditKind } from '@/api/adminTypes';
import { appApi } from '@/api/appClient';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { BodyText, ChoiceGroup, DataList, EmptyState, Figure, ListRow, LoadingState, ltr, Notice, Row, Screen, SecondaryKey, Section, StatusPill, Tile } from '@/ui';

const PERIODS = ['today', '7', '30', '90', 'all'] as const;

/** M10: changes made to financial transactions (amendments, cancellations, refunds…), read only. */
export default function TransactionAuditScreen() {
  const [period, setPeriod] = useState<(typeof PERIODS)[number]>('30');
  const [kind, setKind] = useState<AuditKind | 'all'>('all');
  const list = usePaged(['transaction-audit', period, kind], (page) => admin.transactionAudit(appApi(), { period, kind: kind === 'all' ? undefined : kind, page }));
  const first = list.first;

  return (
    <Screen title={ar.audit.title} onBack={() => router.back()}>
      <ChoiceGroup label={ar.audit.period} options={PERIODS.map((value) => ({ value, label: ar.audit.periods[value] }))} value={period} onChange={setPeriod} />
      {first ? (
        <ChoiceGroup<AuditKind | 'all'>
          label={ar.audit.kind}
          options={[{ value: 'all', label: ar.common.all }, ...first.kinds.map((item) => ({ value: item.key, label: `${item.label} (${first.counts[item.key] ?? 0})` }))]}
          value={kind}
          onChange={setKind}
        />
      ) : null}
      {first ? (
        <Section>
          <Row gap="wide">
            <Figure label={ar.audit.net} value={formatMoney(first.impact_summary.net)} />
            {first.impact_summary.sensitive > 0 ? <StatusPill label={ar.audit.sensitive(first.impact_summary.sensitive)} tone="bad" /> : null}
          </Row>
        </Section>
      ) : null}
      {list.query.isError ? <Notice tone="bad" title={errorText(list.query.error)} actionLabel={ar.common.retry} onAction={() => void list.query.refetch()} /> : null}
      {list.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={list.rows}
        keyOf={(event) => event.key}
        empty={list.query.isSuccess ? <EmptyState label={ar.audit.empty} /> : undefined}
        footer={list.hasMore ? <SecondaryKey onPress={list.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item: event }) => (
          <Tile>
            <ListRow
              title={[event.kind_label, event.subscription?.full_name].filter(Boolean).join(' · ')}
              detail={ar.audit.line(ltr(event.day), ltr(event.time), event.user_name)}
              trailing={event.sensitive ? <StatusPill label={event.sensitive_reason ?? ar.audit.sensitive(1)} tone="bad" /> : undefined}
            />
            {(event.lines ?? []).map((line, index) => (
              <BodyText key={`${event.key}-${index}`} small>{`${line.label}: ${ltr(formatMoney(line.amount))}${line.voucher_number ? ` · ${ltr(line.voucher_number)}` : ''}`}</BodyText>
            ))}
            {event.reason ? <BodyText muted small>{event.reason}</BodyText> : null}
          </Tile>
        )}
      />
    </Screen>
  );
}
