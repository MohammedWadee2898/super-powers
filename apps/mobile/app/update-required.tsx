import * as Linking from 'expo-linking';

import { ar } from '@/i18n/ar';
import { useSessionStore } from '@/store/session';
import { BodyText, Notice, PrimaryKey, Screen } from '@/ui';

/** F03: a 426 from any request. The saved readings stay on the phone. */
export default function UpdateRequiredScreen() {
  const upgrade = useSessionStore((state) => state.upgrade);
  const link = upgrade?.update?.store_url ?? null;

  return (
    <Screen title={ar.update.title} scroll>
      <Notice tone="warn" title={upgrade?.message ?? ar.update.title} />
      <BodyText>{ar.update.intro}</BodyText>
      {link ? <PrimaryKey onPress={() => void Linking.openURL(link)}>{ar.update.open}</PrimaryKey> : null}
    </Screen>
  );
}
