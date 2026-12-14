import { router } from 'expo-router';

import { ar } from '@/i18n/ar';
import { groupedHomeCards } from '@/screens/catalog';
import { tabsFor } from '@/screens/tabs';
import { useQueue } from '@/hooks/field';
import { useSessionStore } from '@/store/session';
import { ListRow, Screen, Stack, Subheading } from '@/ui';

/** «المزيد»: every screen the server lists that has no tab of its own, then the notifications and the account. */
export default function MoreScreen() {
  const me = useSessionStore((state) => state.me);
  const queue = useQueue().data ?? [];
  const inTabs = new Set(tabsFor(me).map((tab) => String(tab.href)));
  const groups = groupedHomeCards(me?.screens ?? [], queue.length)
    .map((group) => ({ ...group, cards: group.cards.filter((card) => !inTabs.has(String(card.href))) }))
    .filter((group) => group.cards.length > 0);

  return (
    <Screen title={ar.more.title} scroll>
      {groups.map((group) => (
        <Stack key={group.group} gap="medium">
          <Subheading>{group.title}</Subheading>
          {group.cards.map((card) => (
            <ListRow key={card.key} title={card.title} detail={card.detail} onPress={() => router.push(card.href)} />
          ))}
        </Stack>
      ))}
      <Stack gap="medium">
        <ListRow title={ar.notifications.title} onPress={() => router.push('/notifications')} />
        <ListRow title={ar.account.title} onPress={() => router.push('/account')} />
      </Stack>
    </Screen>
  );
}
