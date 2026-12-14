import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import type { Dashboard, Days } from '@/api/adminTypes';
import { appApi } from '@/api/appClient';
import { readCache, writeCache } from '@/db/cache';
import { openDatabase } from '@/db/database';
import { ar } from '@/i18n/ar';
import { localDateTime } from '@/lib/dates';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { ChoiceGroup, Figure, ListRow, LoadingState, ltr, Notice, Row, Screen, Section } from '@/ui';

const DAYS: Days[] = [7, 30, 90];

/**
 * M01: the dashboard; each section shows only when the server sent it (its
 * own permission). The last answer is kept on the phone and shown, with its
 * time, when the network is down (SCREENS.md: offline).
 */
export default function DashboardScreen() {
  const [days, setDays] = useState<Days>(30);
  const live = useQuery({
    queryKey: ['dashboard', days],
    queryFn: async () => {
      const dashboard = await admin.dashboard(appApi(), days);
      await writeCache(await openDatabase(), `dashboard:${days}`, dashboard);
      return dashboard;
    },
    retry: false,
  });
  const saved = useQuery({ queryKey: ['dashboard-cache', days], queryFn: async () => readCache<Dashboard>(await openDatabase(), `dashboard:${days}`), enabled: live.isError, networkMode: 'always' });
  const debts = useQuery({ queryKey: ['dashboard-debts', days], queryFn: () => admin.dashboardDebts(appApi(), days), enabled: Boolean(live.data?.has_debts), retry: false });
  const data = live.data ?? saved.data?.value;
  const sections = data?.sections;

  return (
    <Screen title={ar.dashboard.title} onBack={() => router.back()} scroll>
      <ChoiceGroup label={ar.dashboard.days} options={DAYS.map((value) => ({ value: String(value), label: ar.dashboard.dayOptions[value] }))} value={String(days)} onChange={(value) => setDays(Number(value) as Days)} />
      {live.isError && saved.data ? <Notice tone="info" title={ar.dashboard.offline} description={ar.dashboard.offlineBody(ltr(localDateTime(saved.data.savedAt)))} /> : null}
      {live.isError && saved.isFetched && !saved.data ? <Notice tone="bad" title={errorText(live.error)} actionLabel={ar.common.retry} onAction={() => void live.refetch()} /> : null}
      {!data && !live.isError ? <LoadingState /> : null}
      {data?.scope.label ? <ListRow title={data.scope.label} /> : null}
      {sections?.collections ? (
        <Section title={ar.dashboard.collected}>
          <Figure label={ar.dashboard.collected} value={formatMoney(sections.collections.total)} unit={ar.common.shekel} tone="pay" large />
          <Row gap="wide">
            <Figure label={ar.dashboard.today} value={formatMoney(sections.collections.today.total)} />
            <Figure label={ar.dashboard.cash} value={formatMoney(sections.collections.cash)} />
            <Figure label={ar.dashboard.transfers} value={formatMoney(sections.collections.transfers)} />
          </Row>
          {sections.collections.change !== null ? <ListRow title={ar.dashboard.change(ltr(sections.collections.change))} /> : null}
        </Section>
      ) : null}
      {sections?.subscriptions ? (
        <Section title={ar.dashboard.subscriptions}>
          <Row gap="wide">
            <Figure label={ar.dashboard.active} value={String(sections.subscriptions.active)} tone="pay" />
            <Figure label={ar.dashboard.suspended} value={String(sections.subscriptions.suspended)} tone="warn" />
            <Figure label={ar.dashboard.disconnected} value={String(sections.subscriptions.disconnected)} tone="owe" />
            <Figure label={ar.dashboard.newInPeriod} value={String(sections.subscriptions.new_in_period)} />
          </Row>
        </Section>
      ) : null}
      {sections?.readings ? (
        <Section title={ar.dashboard.readings(ltr(sections.readings.week))}>
          <Row gap="wide">
            <Figure label={ar.dashboard.approved} value={String(sections.readings.approved)} tone="pay" />
            <Figure label={ar.dashboard.pending} value={String(sections.readings.pending)} tone="warn" />
            <Figure label={ar.dashboard.missing} value={String(sections.readings.missing)} tone="owe" />
          </Row>
        </Section>
      ) : null}
      {sections?.disconnections ? (
        <Section title={ar.dashboard.disconnections}>
          <Row gap="wide">
            <Figure label={ar.dashboard.overdue} value={String(sections.disconnections.overdue)} tone="owe" />
            <Figure label={ar.dashboard.upcoming} value={String(sections.disconnections.upcoming)} />
            <Figure label={ar.dashboard.openLists} value={String(sections.disconnections.open_lists)} />
          </Row>
        </Section>
      ) : null}
      {sections?.boxes ? <ListRow title={ar.dashboard.boxes(sections.boxes.open)} /> : null}
      {debts.data ? (
        <Section title={ar.dashboard.debts}>
          <Figure label={ar.dashboard.debtTotal} value={formatMoney(debts.data.total)} unit={ar.common.shekel} tone="owe" />
          <ListRow title={ar.dashboard.older(debts.data.older_share)} />
          {debts.data.top.slice(0, 5).map((row) => (
            <ListRow key={row.subscription_id} title={row.name} detail={ar.dashboard.debtRow(row.oldest_days)} trailing={<Figure label={ltr(row.account_number)} value={formatMoney(row.balance)} tone="owe" />} onPress={() => router.push(`/collections/${row.subscription_id}`)} />
          ))}
        </Section>
      ) : null}
      {data?.has_latest_payments && !live.isError ? <ListRow title={ar.dashboard.latest} onPress={() => router.push({ pathname: '/manage/latest-payments', params: { days: String(days) } })} /> : null}
    </Screen>
  );
}
