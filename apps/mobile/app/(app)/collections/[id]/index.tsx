import { useQuery } from '@tanstack/react-query';
import { router, useLocalSearchParams, type Href } from 'expo-router';

import { ApiError } from '@/api/errors';
import type { SubscriptionDetail } from '@/api/types';
import { readCache } from '@/db/cache';
import { openDatabase } from '@/db/database';
import { usePendingMoney, useSubscription } from '@/hooks/field';
import { ar } from '@/i18n/ar';
import { localDateTime, localDay } from '@/lib/dates';
import { formatMoney } from '@/money/amounts';
import { formatReading } from '@/readings/rules';
import { subscriberLinks } from '@/screens/subscriberLinks';
import { useSessionStore } from '@/store/session';
import { BodyText, EmptyState, Figure, ListRow, LoadingState, ltr, Notice, PrimaryKey, Screen, SecondaryKey, Section, Stack } from '@/ui';
import { resumeRoute } from '@/sync/moneySubmitter';

/**
 * F10, the subscriber page with the statement summary (the last ten
 * transactions). Refreshed every 30 s while open. The last page opened is
 * kept on the phone to be read offline (owner decision D4); paying needs the
 * network.
 */
export default function SubscriberScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const subscriptionId = Number(id);
  const screens = useSessionStore((state) => state.me?.screens);
  const pending = (usePendingMoney().data ?? []).filter((item) => item.subscription_id === subscriptionId);

  const live = useSubscription(subscriptionId, { refetchInterval: 30_000 });
  const cached = useQuery({
    queryKey: ['subscription-cache', subscriptionId],
    queryFn: async () => readCache<SubscriptionDetail>(await openDatabase(), `subscriber:${subscriptionId}`),
    enabled: live.isError,
    networkMode: 'always',
  });

  const detail = live.data ?? cached.data?.value;
  // The latest refresh failed: what shows is an older copy, read only.
  const offline = live.isError;
  const shownAt = live.data ? new Date(live.dataUpdatedAt).toISOString() : (cached.data?.savedAt ?? null);

  if (!detail) {
    return (
      <Screen title={ar.subscriber.title} onBack={() => router.back()}>
        {live.isError && cached.isFetched ? (
          <Notice tone="bad" title={live.error instanceof ApiError ? live.error.message : ar.common.offline} actionLabel={ar.common.retry} onAction={() => void live.refetch()} />
        ) : (
          <LoadingState />
        )}
      </Screen>
    );
  }

  const { subscription, permissions } = detail;
  const links = subscriberLinks(detail, screens);
  const balance = Number(subscription.balance);

  return (
    <Screen
      title={subscription.full_name}
      onBack={() => router.back()}
      scroll
      footer={
        offline ? null : (
          <>
            {permissions.record_payment ? <PrimaryKey onPress={() => router.push(`/collections/${subscriptionId}/pay`)}>{ar.subscriber.pay}</PrimaryKey> : null}
            {permissions.record_split_payment ? <SecondaryKey onPress={() => router.push(`/collections/${subscriptionId}/split`)}>{ar.subscriber.split}</SecondaryKey> : null}
          </>
        )
      }
    >
      {offline && shownAt ? <Notice tone="info" title={ar.subscriber.cachedTitle} description={ar.subscriber.cachedBody(ltr(localDateTime(shownAt)))} /> : null}
      {pending.map((item) => (
        <Notice
          key={item.operation_id}
          tone="bad"
          title={ar.subscriber.resumePayment}
          description={item.summary}
          actionLabel={ar.home.resume}
          onAction={() => router.push(resumeRoute(item))}
        />
      ))}
      <Section>
        <Figure label={balance >= 0 ? ar.subscriber.balance : ar.subscriber.credit} value={formatMoney(Math.abs(balance))} unit={ar.common.shekel} tone={balance > 0 ? 'owe' : 'pay'} large />
        <BodyText muted>{`${ar.subscriber.account}: ${ltr(subscription.account_number)}`}</BodyText>
        {subscription.meter_box_number ? <BodyText muted>{`${ar.subscriber.box}: ${ltr(subscription.meter_box_number)}`}</BodyText> : null}
        {subscription.status_label ? <BodyText muted>{subscription.status_label}</BodyText> : null}
      </Section>
      {detail.last_reading ? (
        <Section title={ar.subscriber.lastReading}>
          <BodyText>{`${ltr(formatReading(detail.last_reading.current_reading))} · ${ltr(detail.last_reading.week_start)}`}</BodyText>
        </Section>
      ) : null}
      {detail.last_payment ? (
        <Section title={ar.subscriber.lastPayment}>
          <BodyText>{`${ltr(formatMoney(detail.last_payment.amount))} ${detail.last_payment.currency} · ${ltr(localDay(detail.last_payment.recorded_at))}`}</BodyText>
        </Section>
      ) : null}
      {!offline && links.length > 0 ? (
        <Section>
          {links.map((link) => (
            <ListRow key={link.path} title={link.label} onPress={() => router.push(link.path as Href)} />
          ))}
        </Section>
      ) : null}
      <Section title={ar.subscriber.statement}>
        {(detail.transactions ?? []).length === 0 ? <EmptyState label={ar.subscriber.noTransactions} /> : null}
        <Stack>
          {(detail.transactions ?? []).map((line) => (
            <ListRow
              key={line.id}
              title={line.type_label}
              detail={[ltr(line.date), line.voucher_number ? ltr(line.voucher_number) : null].filter(Boolean).join(' · ')}
              trailing={<Figure label={ar.subscriber.balanceAfterLine(ltr(formatMoney(line.balance_after)))} value={`${line.is_credit ? '-' : '+'}${formatMoney(line.amount)}`} tone={line.is_credit ? 'pay' : 'owe'} />}
            />
          ))}
        </Stack>
      </Section>
    </Screen>
  );
}
