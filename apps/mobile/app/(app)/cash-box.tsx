import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { View } from 'react-native';

import { appApi } from '@/api/appClient';
import { endpoints } from '@/api/endpoints';
import { ApiError } from '@/api/errors';
import { ar } from '@/i18n/ar';
import { localDateTime } from '@/lib/dates';
import { formatMoney } from '@/money/amounts';
import { BodyText, EmptyState, Figure, ListRow, LoadingState, ltr, Notice, Screen, Section, StatusPill } from '@/ui';

/** F19, the collector's cash boxes (view only, as in Flutter): each open box, its totals and payments. */
export default function CashBoxScreen() {
  const query = useQuery({ queryKey: ['cash-boxes-mine'], queryFn: () => endpoints.myCashBoxes(appApi()) });
  const data = query.data;

  return (
    <Screen title={ar.cashBox.title} onBack={() => router.back()} scroll>
      {query.isError ? <Notice tone="bad" title={query.error instanceof ApiError ? query.error.message : ar.common.offline} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : null}
      {query.isLoading ? <LoadingState /> : null}
      {data && !data.started ? <Notice tone="info" title={ar.cashBox.notStarted} /> : null}
      {data && data.started && data.boxes.length === 0 ? <EmptyState label={ar.cashBox.empty} /> : null}
      {data?.boxes.map((box) => (
        <Section key={box.id} title={ar.cashBox.box(ar.cashBox.types[box.type] ?? box.type, ltr(box.number))}>
          <View className="flex-row flex-wrap gap-6">
            {Object.entries(box.totals ?? {}).map(([currency, total]) => (
              <Figure key={currency} label={currency} value={formatMoney(total)} tone="pay" />
            ))}
          </View>
          <BodyText muted small>{ar.cashBox.payments(box.payments?.length ?? 0)}</BodyText>
          {(box.payments ?? []).map((payment) => (
            <ListRow
              key={payment.id}
              title={payment.subscription?.full_name ?? (payment.voucher_number ? ltr(payment.voucher_number) : `#${payment.id}`)}
              detail={ltr(localDateTime(payment.occurred_at))}
              trailing={
                <View className="items-end gap-1">
                  <BodyText>{`${ltr(formatMoney(payment.amount))} ${payment.currency}`}</BodyText>
                  {payment.is_late ? <StatusPill label={ar.cashBox.late} tone="warn" /> : null}
                </View>
              }
            />
          ))}
        </Section>
      ))}
      {data && data.debts.length > 0 ? (
        <Section title={ar.cashBox.debts}>
          {data.debts.map((debt) => (
            <Figure key={debt.id} label={debt.currency} value={formatMoney(debt.remaining)} tone="owe" />
          ))}
        </Section>
      ) : null}
      {data && data.notes.length > 0 ? (
        <Section title={ar.cashBox.notes}>
          {data.notes.map((note) => (
            <BodyText key={note.id}>{note.body}</BodyText>
          ))}
        </Section>
      ) : null}
    </Screen>
  );
}
