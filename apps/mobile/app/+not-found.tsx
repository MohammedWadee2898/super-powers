import { router } from 'expo-router';

import { ar } from '@/i18n/ar';
import { BodyText, Notice, PrimaryKey, Screen } from '@/ui';

/** An address the app has no screen for (a mistyped or old link on the web): Arabic, with the way home. */
export default function NotFoundScreen() {
  return (
    <Screen title={ar.notFound.title} scroll>
      <Notice tone="warn" title={ar.notFound.title} />
      <BodyText>{ar.notFound.intro}</BodyText>
      <PrimaryKey onPress={() => router.replace('/')}>{ar.notFound.home}</PrimaryKey>
    </Screen>
  );
}
