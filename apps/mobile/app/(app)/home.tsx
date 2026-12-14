import { useQuery } from '@tanstack/react-query';
import { router, type Href } from 'expo-router';
import { View } from 'react-native';

import { refreshMe } from '@/auth/session';
import { clockIsOff, describeClockOffset } from '@/clock/trustedClock';
import { usePendingMoney, useQueue } from '@/hooks/field';
import { ar } from '@/i18n/ar';
import { readingsCount } from '@/readings/rules';
import { homeCards } from '@/screens/catalog';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';
import type { PendingMoney } from '@/sync/moneySubmitter';
import { BodyText, CompanyBadge, EmptyState, ListRow, Notice, Screen } from '@/ui';

function resumeHref(pending: PendingMoney): Href {
  return pending.kind === 'split' ? `/collections/${pending.subscription_id}/split` : `/collections/${pending.subscription_id}/pay`;
}

/** F04, home: what waits on the phone first, then the screens the server lists for this user. */
export default function HomeScreen() {
  const tenant = useTenantStore((state) => state.tenant);
  const me = useSessionStore((state) => state.me);
  const queue = useQueue().data ?? [];
  const pending = usePendingMoney().data ?? [];
  // Watches the /me refresh the signed-in layout runs.
  const refreshFailed = useQuery({ queryKey: ['me'], queryFn: refreshMe, enabled: false }).isError;
  const cards = homeCards(me?.screens ?? [], queue.length);
  const refused = queue.some((reading) => reading.state === 'error');

  return (
    <Screen scroll>
      {tenant ? <CompanyBadge name={tenant.name} logoUrl={tenant.logoUrl} /> : null}
      {me ? <BodyText muted>{ar.home.greeting(me.user.name)}</BodyText> : null}
      {clockIsOff() ? <Notice tone="warn" title={ar.home.clockOffTitle} description={ar.home.clockOff(describeClockOffset())} /> : null}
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
        <Notice key={item.operation_id} tone="bad" title={ar.home.unconfirmedTitle} description={item.summary} actionLabel={ar.home.resume} onAction={() => router.push(resumeHref(item))} />
      ))}
      <View className="gap-3">
        {cards.map((card) => (
          <ListRow key={card.key} title={card.title} detail={card.detail} onPress={() => router.push(card.href)} />
        ))}
      </View>
      {cards.length === 0 ? <EmptyState label={ar.home.noScreens} /> : null}
      <ListRow title={ar.account.title} onPress={() => router.push('/account')} />
    </Screen>
  );
}
