import { useQuery } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { errorText } from '@/lib/errorText';
import { SubscriberForm } from '@/components/SubscriberForm';
import { WritePanel } from '@/components/WritePanel';
import { useSubscriberForm } from '@/hooks/useSubscriberForm';
import { ar } from '@/i18n/ar';
import { BodyText, LoadingState, ltr, Notice, PrimaryKey, Screen } from '@/ui';

/** M18: edit a subscriber (SubscriptionPolicy::update), as the website's edit form. */
export default function EditSubscriberScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const subscriptionId = Number(id);
  const loaded = useQuery({ queryKey: ['subscriber-edit', subscriptionId], queryFn: () => admin.editSubscription(appApi(), subscriptionId) });
  const subscriber = useSubscriberForm(loaded.data?.form, loaded.data?.subscription ?? null, `subscriber-edit:${subscriptionId}`);
  const { draft, write, saved } = subscriber;
  const existing = loaded.data?.subscription;

  return (
    <Screen
      title={ar.subscriberForm.editTitle}
      onBack={() => router.back()}
      scroll
      footer={draft && write.phase === 'idle' ? <PrimaryKey onPress={subscriber.save}>{ar.subscriberForm.save}</PrimaryKey> : null}
    >
      {loaded.isError ? <Notice tone="bad" title={errorText(loaded.error)} actionLabel={ar.common.retry} onAction={() => void loaded.refetch()} /> : null}
      {existing ? <BodyText>{`${existing.display_name} · ${ltr(existing.account_number)}`}</BodyText> : null}
      <WritePanel write={write} title={ar.subscriberForm.confirmEditTitle} description={write.pending ? ar.subscriberForm.confirmBody(write.pending.input.full_name) : null} confirmLabel={ar.subscriberForm.confirm} refusal={subscriber.refusal} />
      {saved ? <Notice tone="good" title={ar.subscriberForm.updated} actionLabel={ar.subscriberForm.open} onAction={() => router.replace(`/collections/${saved.id}`)} /> : null}
      {loaded.data && draft ? (
        <SubscriberForm draft={draft} onChange={subscriber.change} form={loaded.data.form} existing={loaded.data.subscription} errors={subscriber.errors} isDisabled={write.phase !== 'idle'} />
      ) : loaded.isPending ? (
        <LoadingState />
      ) : null}
    </Screen>
  );
}
