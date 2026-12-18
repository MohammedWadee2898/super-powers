import * as Linking from 'expo-linking';
import { router } from 'expo-router';

import { ar } from '@/i18n/ar';
import { useSessionStore } from '@/store/session';
import { BodyText, ltr, Notice, PrimaryKey, SecondaryKey, Screen } from '@/ui';

/**
 * A 423 `tenant_suspended` from any request: the company's subscription ended
 * or was stopped by the platform. The company's data and what is queued on the
 * phone stay as they are; a payment recorded by the platform opens the
 * account again, then «إعادة المحاولة» returns to the app.
 */
export default function SuspendedScreen() {
  const suspended = useSessionStore((state) => state.suspended);
  const suspension = suspended?.suspension ?? null;
  const contact = suspension?.contact;
  const digits = (value: string) => value.replace(/\D+/g, '');

  function retry() {
    useSessionStore.getState().clearSuspended();
    router.replace('/home');
  }

  return (
    <Screen title={ar.suspendedScreen.title} scroll>
      <Notice tone="warn" title={suspended?.message ?? ar.suspendedScreen.title} />
      {suspension?.company ? <BodyText>{suspension.company}</BodyText> : null}
      {suspension?.reason ? <BodyText>{suspension.reason}</BodyText> : null}
      <BodyText>{ar.suspendedScreen.intro}</BodyText>
      <BodyText muted>{ar.suspendedScreen.renew}</BodyText>
      {contact && (contact.whatsapp || contact.phone || contact.email) ? <BodyText>{ar.suspendedScreen.contact}</BodyText> : null}
      {contact?.whatsapp ? (
        <SecondaryKey onPress={() => void Linking.openURL(`https://wa.me/${digits(contact.whatsapp ?? '')}`)}>
          {`${ar.suspendedScreen.whatsapp} ${ltr(contact.whatsapp)}`}
        </SecondaryKey>
      ) : null}
      {contact?.phone ? (
        <SecondaryKey onPress={() => void Linking.openURL(`tel:${(contact.phone ?? '').replace(/[^\d+]/g, '')}`)}>
          {`${ar.suspendedScreen.phone} ${ltr(contact.phone)}`}
        </SecondaryKey>
      ) : null}
      {contact?.email ? (
        <SecondaryKey onPress={() => void Linking.openURL(`mailto:${contact.email}`)}>
          {ltr(contact.email)}
        </SecondaryKey>
      ) : null}
      <PrimaryKey onPress={retry}>{ar.suspendedScreen.retry}</PrimaryKey>
    </Screen>
  );
}
