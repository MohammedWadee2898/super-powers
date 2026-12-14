import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { BodyText, Figure, ListRow, LoadingState, ltr, Notice, Row, Screen, Section } from '@/ui';

/** M15: the collector's own summary: today, the last days and the open boxes. */
export default function CollectorSummaryScreen() {
  const query = useQuery({ queryKey: ['collector-summary'], queryFn: () => admin.collectorSummary(appApi()) });
  const data = query.data;

  return (
    <Screen title={ar.summary.title} onBack={() => router.back()} scroll>
      {query.isError ? <Notice tone="bad" title={errorText(query.error)} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : null}
      {query.isLoading ? <LoadingState /> : null}
      {data ? (
        <>
          {data.needs_action > 0 ? <Notice tone="warn" title={ar.summary.needsAction(data.needs_action)} actionLabel={ar.cashBox.title} onAction={() => router.push('/cash-box')} /> : null}
          <Section title={ar.summary.today}>
            <Figure label={ar.summary.today} value={formatMoney(data.today.total)} unit={ar.common.shekel} tone="pay" large />
            <Row gap="wide">
              <Figure label={ar.summary.cash} value={formatMoney(data.today.cash)} />
              <Figure label={ar.summary.transfers} value={formatMoney(data.today.transfers)} />
            </Row>
          </Section>
          {data.today.payments.length > 0 ? (
            <Section title={ar.summary.payments}>
              {data.today.payments.map((payment) => (
                <ListRow
                  key={payment.id}
                  title={payment.full_name}
                  detail={[ltr(payment.time), payment.method_label, payment.voucher_number ? ltr(payment.voucher_number) : null].filter(Boolean).join(' · ')}
                  trailing={<BodyText>{`${ltr(formatMoney(payment.amount))} ${ar.common.shekel}`}</BodyText>}
                  onPress={() => router.push(`/collections/${payment.subscription_id}`)}
                />
              ))}
            </Section>
          ) : null}
          <Section title={ar.summary.recent}>
            {data.recent_days.map((day) => (
              <BodyText key={day.date}>{ar.summary.day(ltr(day.date), ltr(formatMoney(day.cash)), ltr(formatMoney(day.transfers)))}</BodyText>
            ))}
          </Section>
          {!data.started ? <Notice tone="info" title={ar.summary.notStarted} /> : null}
          {data.current_boxes.length > 0 ? (
            <Section title={ar.summary.boxes}>
              {data.current_boxes.map((box) => (
                <ListRow
                  key={box.id}
                  title={ar.cashBox.box(ar.cashBox.types[box.type] ?? box.type, ltr(box.number))}
                  detail={Object.entries(box.totals)
                    .map(([currency, total]) => `${ltr(formatMoney(total))} ${currency}`)
                    .join(' · ')}
                />
              ))}
            </Section>
          ) : null}
        </>
      ) : null}
    </Screen>
  );
}
