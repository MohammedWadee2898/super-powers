import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { errorText } from '@/lib/errorText';
import { SubscriberForm } from '@/components/SubscriberForm';
import { WritePanel } from '@/components/WritePanel';
import { useSubscriberForm } from '@/hooks/useSubscriberForm';
import { ar } from '@/i18n/ar';
import { LoadingState, Notice, PrimaryKey, Screen } from '@/ui';

/** M17: register a subscriber (SubscriptionPolicy::create), as the website's «مشترك جديد». */
export default function NewSubscriberScreen() {
  const options = useQuery({ queryKey: ['subscriber-form', 'new'], queryFn: () => admin.newSubscriptionForm(appApi()) });
  const form = options.data?.form;
  const subscriber = useSubscriberForm(form, null, 'subscriber-new');
  const { draft, write, saved } = subscriber;
  const locked = write.phase !== 'idle';

  return (
    <Screen
      title={ar.subscriberForm.newTitle}
      onBack={() => router.back()}
      scroll
      footer={draft && write.phase === 'idle' && !saved ? <PrimaryKey onPress={subscriber.save}>{ar.subscriberForm.save}</PrimaryKey> : null}
    >
      {options.isError ? <Notice tone="bad" title={errorText(options.error)} actionLabel={ar.common.retry} onAction={() => void options.refetch()} /> : null}
      <WritePanel write={write} title={ar.subscriberForm.confirmNewTitle} description={write.pending ? ar.subscriberForm.confirmBody(write.pending.input.full_name) : null} confirmLabel={ar.subscriberForm.confirm} refusal={subscriber.refusal} />
      {saved ? <Notice tone="good" title={ar.subscriberForm.created} actionLabel={ar.subscriberForm.open} onAction={() => router.replace(`/collections/${saved.id}`)} /> : null}
      {!form || !draft ? (
        options.isPending ? <LoadingState /> : null
      ) : saved ? null : (
        <SubscriberForm draft={draft} onChange={subscriber.change} form={form} existing={null} errors={subscriber.errors} isDisabled={locked} />
      )}
    </Screen>
  );
}
