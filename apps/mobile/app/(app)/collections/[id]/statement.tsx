import { useQuery } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { hasScreen } from '@/screens/catalog';
import { useSessionStore } from '@/store/session';
import { DataList, EmptyState, Figure, ListRow, LoadingState, ltr, Notice, QuietKey, Row, Screen, Section, Stack, StatusPill, Tile } from '@/ui';

/** M02: the full account statement (online): totals, then every entry with its balance after. */
export default function StatementScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const subscriptionId = Number(id);
  const screens = useSessionStore((state) => state.me?.screens);
  const query = useQuery({ queryKey: ['statement', subscriptionId], queryFn: () => admin.statement(appApi(), subscriptionId) });
  const data = query.data;

  if (!data) {
    return (
      <Screen title={ar.statement.title} onBack={() => router.back()}>
        {query.isError ? <Notice tone="bad" title={errorText(query.error)} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : <LoadingState />}
      </Screen>
    );
  }

  const balance = Number(data.summary.balance);
  const receipts = hasScreen(screens, 'payments.receipt');
  return (
    <Screen title={`${ar.statement.title}: ${data.subscription.full_name}`} onBack={() => router.back()}>
      <Section>
        <Figure label={ar.statement.balance} value={formatMoney(data.summary.balance)} unit={ar.common.shekel} tone={balance > 0 ? 'owe' : 'pay'} large />
        <Row gap="wide">
          <Figure label={ar.statement.charged} value={formatMoney(data.summary.charged)} />
          <Figure label={ar.statement.paid} value={formatMoney(data.summary.paid)} tone="pay" />
          <Figure label={ar.statement.discounted} value={formatMoney(data.summary.discounted)} />
          <Figure label={ar.statement.cleared} value={formatMoney(data.summary.cleared)} />
        </Row>
      </Section>
      <DataList
        data={data.entries}
        keyOf={(entry) => entry.id}
        empty={<EmptyState label={ar.statement.empty} />}
        render={({ item: entry }) => (
          <Tile>
            <ListRow
              title={entry.type_label}
              detail={[ar.statement.entry(ltr(entry.date), entry.voucher_number ? ltr(entry.voucher_number) : null), entry.description].filter(Boolean).join('\n')}
              trailing={
                <Stack gap="tight" align="end">
                  <Figure label={ar.statement.balanceAfter(ltr(formatMoney(entry.balance)))} value={`${entry.is_credit ? '-' : '+'}${formatMoney(entry.amount)}`} tone={entry.is_credit ? 'pay' : 'owe'} />
                  {entry.is_cancelled ? <StatusPill label={ar.statement.cancelled} tone="bad" /> : null}
                </Stack>
              }
            />
            {receipts && entry.has_receipt ? <QuietKey onPress={() => router.push(`/collections/${subscriptionId}/receipt/${entry.id}`)}>{ar.statement.receipt(entry.type_label)}</QuietKey> : null}
          </Tile>
        )}
      />
    </Screen>
  );
}
