import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';

import { appApi } from '@/api/appClient';
import { endpoints } from '@/api/endpoints';
import { refreshMe } from '@/auth/session';
import { clockIsOff, describeClockOffset } from '@/clock/trustedClock';
import { usePendingMoney, useQueue, useRoster } from '@/hooks/field';
import { useNotifications } from '@/hooks/useNotifications';
import { ar } from '@/i18n/ar';
import { readingsCount } from '@/readings/rules';
import { formatMoney } from '@/money/amounts';
import { groupedHomeCards, hasScreen } from '@/screens/catalog';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';
import { resumeRoute } from '@/sync/moneySubmitter';
import { BodyText, CompanyBadge, EmptyState, HeroCard, ListRow, Notice, Screen, Stack, StatusPill, Subheading } from '@/ui';

/** F04, home: what waits on the phone first, then the screens the server lists for this user. */
export default function HomeScreen() {
  const tenant = useTenantStore((state) => state.tenant);
  const me = useSessionStore((state) => state.me);
  const queue = useQueue().data ?? [];
  const pending = usePendingMoney().data ?? [];
  // Watches the /me refresh the signed-in layout runs.
  const refreshFailed = useQuery({ queryKey: ['me'], queryFn: refreshMe, enabled: false }).isError;
  const groups = groupedHomeCards(me?.screens ?? [], queue.length);
  const unread = useNotifications().data?.unread_count ?? 0;
  const refused = queue.some((reading) => reading.state === 'error');
  const screens = me?.screens;
  const today = useQuery({ queryKey: ['collections-today'], queryFn: () => endpoints.todayCollections(appApi()), enabled: hasScreen(screens, 'collections.payment'), retry: false });
  const { roster } = useRoster({ enabled: hasScreen(screens, 'readings.entry') });
  const roundTotal = roster?.subscribers.length ?? 0;
  const roundDone = (roster?.subscribers ?? []).filter((subscriber) => subscriber.reading_status !== null || queue.some((reading) => reading.subscription_id === subscriber.id && reading.week_start === roster?.week_start)).length;

  return (
    <Screen scroll>
      {tenant ? <CompanyBadge name={tenant.name} logoUrl={tenant.logoUrl} /> : null}
      {me ? <BodyText muted>{ar.home.greeting(me.user.name)}</BodyText> : null}
      {today.data || roundTotal > 0 ? (
        <HeroCard
          label={today.data ? ar.home.todayTotal : ar.home.roundTitle}
          value={today.data ? formatMoney(today.data.total) : `${roundDone} / ${roundTotal}`}
          unit={today.data ? ar.common.shekel : undefined}
          progress={roundTotal > 0 ? roundDone / roundTotal : null}
          progressLabel={roundTotal > 0 ? ar.home.readingsProgress(roundDone, roundTotal) : null}
        />
      ) : null}
      {me?.subscription && me.subscription.state !== 'active' ? (
        me.subscription.state === 'grace' ? (
          <Notice tone="bad" title={ar.home.subscriptionGrace} description={ar.home.subscriptionGraceUntil(me.subscription.grace_ends_on)} />
        ) : (
          <Notice tone="warn" title={ar.home.subscriptionEnding(me.subscription.on_trial, me.subscription.days_left)} description={ar.home.subscriptionEndsOn(me.subscription.ends_on)} />
        )
      ) : null}
      {clockIsOff() ? <Notice tone="warn" title={ar.home.clockOffTitle} description={ar.home.clockOff(describeClockOffset())} /> : null}
      <ListRow
        title={ar.notifications.title}
        trailing={unread > 0 ? <StatusPill label={ar.notifications.unread(unread)} tone="info" /> : undefined}
        onPress={() => router.push('/notifications')}
      />
      {refreshFailed ? <Notice tone="info" title={ar.home.refreshFailed} /> : null}
      {queue.length > 0 ? (
        <Notice
          tone={refused ? 'bad' : 'warn'}
          title={ar.home.queued(readingsCount(queue.length))}
          description={refused ? ar.home.queuedRefused : null}
          actionLabel={ar.home.reviewQueue}
          onAction={() => router.push('/readings/queue')}
        />
      ) : null}
      {pending.map((item) => (
        <Notice key={item.operation_id} tone="bad" title={ar.home.unconfirmedTitle} description={item.summary} actionLabel={ar.home.resume} onAction={() => router.push(resumeRoute(item))} />
      ))}
      {groups.map((group) => (
        <Stack key={group.group} gap="medium">
          <Subheading>{group.title}</Subheading>
          {group.cards.map((card) => (
            <ListRow key={card.key} title={card.title} detail={card.detail} onPress={() => router.push(card.href)} />
          ))}
        </Stack>
      ))}
      {groups.length === 0 ? <EmptyState label={ar.home.noScreens} /> : null}
      <ListRow title={ar.account.title} onPress={() => router.push('/account')} />
    </Screen>
  );
}
