import { useQueryClient } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { WritePanel } from '@/components/WritePanel';
import { useSubscription } from '@/hooks/field';
import { useOnlineWrite } from '@/hooks/useOnlineWrite';
import { ar } from '@/i18n/ar';
import { latinDigits } from '@/money/amounts';
import { isValidPhone } from '@/subscriptions/phone';
import { BodyText, ltr, Notice, PrimaryKey, Screen, TextInputField } from '@/ui';

/** M04: change a subscriber's mobile number (the only subscriber field the API changes). */
export default function PhoneScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const subscriptionId = Number(id);
  const detail = useSubscription(subscriptionId).data;
  const queryClient = useQueryClient();
  const [phone, setPhone] = useState<string | null>(null);
  const [done, setDone] = useState(false);
  const write = useOnlineWrite<{ phone: string }, unknown>((body) => admin.updatePhone(appApi(), subscriptionId, body), {
    scope: `phone:${subscriptionId}`,
    onDone: async () => {
      setDone(true);
      await queryClient.invalidateQueries({ queryKey: ['subscription', subscriptionId] });
    },
  });
  const value = phone ?? detail?.subscription.phone ?? '';
  const valid = isValidPhone(value);

  return (
    <Screen
      title={ar.phone.title}
      onBack={() => router.back()}
      scroll
      footer={
        write.phase === 'idle' ? (
          <PrimaryKey onPress={() => write.ask({ phone: value })} isDisabled={!valid}>
            {ar.phone.submit}
          </PrimaryKey>
        ) : null
      }
    >
      {detail ? <BodyText>{detail.subscription.full_name}</BodyText> : null}
      <WritePanel write={write} title={ar.phone.confirmTitle} description={write.pending ? ar.phone.confirmBody(ltr(write.pending.phone)) : null} confirmLabel={ar.phone.confirm} />
      {done ? <Notice tone="good" title={ar.phone.done} /> : null}
      <TextInputField
        label={ar.phone.label}
        value={value}
        onChangeText={(next) => {
          setPhone(latinDigits(next).replace(/\s+/g, ''));
          setDone(false);
        }}
        keyboardType="phone-pad"
        ltr
        isDisabled={write.phase !== 'idle'}
        error={value !== '' && !valid ? ar.phone.invalid : null}
      />
    </Screen>
  );
}
