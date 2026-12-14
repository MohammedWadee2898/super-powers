import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { trustedNow } from '@/clock/trustedClock';
import { ar } from '@/i18n/ar';
import { localDate } from '@/lib/dates';
import { errorText } from '@/lib/errorText';
import { validPeriod } from '@/lib/period';
import { formatMoney, latinDigits } from '@/money/amounts';
import { BodyText, Figure, ListRow, LoadingState, ltr, Notice, Row, Screen, SecondaryKey, Section, TextInputField } from '@/ui';

/** M13: the financial report of a period: the flow from opening to closing, and what was collected. */
export default function FinancialReportScreen() {
  const today = localDate(trustedNow());
  const [from, setFrom] = useState(today);
  const [to, setTo] = useState(today);
  const [shown, setShown] = useState({ from: today, to: today });
  const query = useQuery({ queryKey: ['financial-report', shown.from, shown.to], queryFn: () => admin.financialReport(appApi(), shown) });
  const data = query.data;
  const valid = validPeriod(from, to);

  return (
    <Screen title={ar.report.title} onBack={() => router.back()} scroll>
      <Row>
        <TextInputField label={ar.report.from} value={from} onChangeText={(value) => setFrom(latinDigits(value))} ltr keyboardType="numbers-and-punctuation" />
        <TextInputField label={ar.report.to} value={to} onChangeText={(value) => setTo(latinDigits(value))} ltr keyboardType="numbers-and-punctuation" />
      </Row>
      {!valid ? <Notice tone="warn" title={ar.report.invalidDates} /> : null}
      <SecondaryKey onPress={() => setShown({ from, to })} isDisabled={!valid}>
        {ar.report.show}
      </SecondaryKey>
      {query.isError ? <Notice tone="bad" title={errorText(query.error)} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : null}
      {query.isLoading ? <LoadingState /> : null}
      {data ? (
        <>
          <BodyText muted>{data.scope_label}</BodyText>
          <Section>
            <Row gap="wide">
              <Figure label={ar.report.opening} value={formatMoney(data.flow.opening)} />
              <Figure label={ar.report.charges} value={formatMoney(data.flow.charges_total)} tone="owe" />
              <Figure label={ar.report.credits} value={formatMoney(data.flow.credits_total)} tone="pay" />
              <Figure label={ar.report.closing} value={formatMoney(data.flow.closing)} />
            </Row>
            {[...data.flow.charges, ...data.flow.credits].map((line) => (
              <ListRow key={`${line.type}-${line.label}`} title={ar.report.line(line.label, line.count)} trailing={<BodyText>{ltr(formatMoney(line.total))}</BodyText>} />
            ))}
          </Section>
          <Section title={ar.report.collections}>
            <Figure label={ar.report.collections} value={formatMoney(data.collections.total)} unit={ar.common.shekel} tone="pay" large />
            <Row gap="wide">
              <Figure label={ar.dashboard.cash} value={formatMoney(data.collections.cash)} />
              <Figure label={ar.report.nonCash} value={formatMoney(data.collections.non_cash)} />
            </Row>
            {data.comparison.difference ? <BodyText muted>{ar.report.comparison(ltr(formatMoney(data.comparison.difference)), data.comparison.percentage != null ? ltr(data.comparison.percentage) : null)}</BodyText> : null}
          </Section>
          {data.collections.collectors.length > 0 ? (
            <Section title={ar.report.collectors}>
              {data.collections.collectors.map((collector) => (
                <ListRow key={collector.name} title={ar.report.line(collector.name, collector.count)} trailing={<BodyText>{ltr(formatMoney(collector.total))}</BodyText>} />
              ))}
            </Section>
          ) : null}
        </>
      ) : null}
    </Screen>
  );
}
