import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { WritePanel } from '@/components/WritePanel';
import { useSubscription } from '@/hooks/field';
import { useKeptMoney } from '@/hooks/useKeptMoney';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { localDateTime } from '@/lib/dates';
import { errorText } from '@/lib/errorText';
import { DataList, EmptyState, ListRow, LoadingState, ltr, Notice, PrimaryKey, Screen, SecondaryKey, StatusPill, TextInputField } from '@/ui';

const STATUS_TONE = { sent: 'good', pending: 'warn', unconfirmed: 'warn', failed: 'bad' } as const;

/**
 * F17/F18: a subscriber's messages, and sending one. A message is kept on the
 * phone like money until the server answers, so a lost answer never sends the
 * SMS twice, even after the app was closed (MOBILE-APP.md 6.3).
 */
export default function SubscriberMessagesScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const subscriptionId = Number(id);
  const detail = useSubscription(subscriptionId).data;
  const [body, setBody] = useState('');
  const [sent, setSent] = useState<string | null>(null);
  const messaging = detail?.messaging;
  const history = usePaged(['messages', subscriptionId], (page) => admin.messages(appApi(), subscriptionId, page), { enabled: messaging?.can_view_history !== false });
  const message = useKeptMoney<{ body: string }, { status?: string }>('message', subscriptionId, {
    onDone: async (result) => {
      setBody('');
      setSent(ar.messages.sent(result.status ?? ''));
      await history.query.refetch();
    },
  });

  const phone = detail?.subscription.phone ?? null;
  const canSend = Boolean(messaging?.can_send && messaging.sms_available && phone);

  return (
    <Screen
      title={detail ? `${ar.messages.title}: ${detail.subscription.full_name}` : ar.messages.title}
      onBack={() => router.back()}
      footer={
        canSend && message.phase === 'idle' ? (
          <PrimaryKey
            onPress={() => message.ask({ path: `subscriptions/${subscriptionId}/messages`, request: { body: body.trim() }, summary: ar.messages.summary(detail?.subscription.full_name ?? '') })}
            isDisabled={body.trim() === ''}
          >
            {ar.messages.send}
          </PrimaryKey>
        ) : null
      }
    >
      <WritePanel write={message} title={ar.messages.confirmTitle} description={ar.messages.confirmBody(ltr(phone))} confirmLabel={ar.messages.confirm} />
      {sent ? <Notice tone="good" title={sent} /> : null}
      {messaging && !messaging.sms_available ? <Notice tone="info" title={ar.messages.noSms} /> : null}
      {detail && !phone ? <Notice tone="info" title={ar.messages.noPhone} /> : null}
      {canSend ? <TextInputField label={ar.messages.body} value={body} onChangeText={setBody} multiline isDisabled={message.phase !== 'idle'} /> : null}
      {history.query.isError ? <Notice tone="bad" title={errorText(history.query.error)} /> : null}
      {history.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={history.rows}
        keyOf={(item) => item.id}
        empty={history.query.isSuccess ? <EmptyState label={ar.messages.empty} /> : undefined}
        footer={history.hasMore ? <SecondaryKey onPress={history.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item }) => (
          <ListRow
            title={item.body}
            detail={[ltr(localDateTime(item.created_at)), item.kind_label, item.channel_label, item.error].filter(Boolean).join(' · ')}
            trailing={<StatusPill label={item.status_label} tone={STATUS_TONE[item.status]} />}
          />
        )}
      />
    </Screen>
  );
}
