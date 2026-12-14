import { useQueryClient } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';

import type { RecordedAdjustment } from '@/api/adminTypes';
import { WritePanel } from '@/components/WritePanel';
import { useSubscription } from '@/hooks/field';
import { useKeptMoney } from '@/hooks/useKeptMoney';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { adjustmentRequest, allowedAdjustKinds, type AdjustForm, type AdjustKind } from '@/money/adjustment';
import { formatMoney, latinDigits } from '@/money/amounts';
import { useSessionStore } from '@/store/session';
import { BodyText, CheckBox, ChoiceGroup, LoadingState, ltr, Notice, PrimaryKey, Screen, TextInputField } from '@/ui';

/**
 * F14: a charge, a discount or a clearing on one subscriber, only the kinds
 * its page allows. Confirmed first, then kept on the phone until the server
 * records or refuses it, like a payment.
 */
export default function AdjustmentScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const subscriptionId = Number(id);
  const subscription = useSubscription(subscriptionId);
  const meChargeTypes = useSessionStore((state) => state.me?.payment.charge_types);
  const queryClient = useQueryClient();
  const [form, setForm] = useState<AdjustForm | null>(null);
  const [problem, setProblem] = useState<string | null>(null);
  const [done, setDone] = useState<string | null>(null);
  const money = useKeptMoney<Record<string, unknown>, RecordedAdjustment>('adjustment', subscriptionId, {
    onDone: async (result) => {
      setDone(ar.adjust.done(form ? ar.adjust.kinds[form.kind] : '', ltr(formatMoney(result.balance_after))));
      await queryClient.invalidateQueries({ queryKey: ['subscription', subscriptionId] });
    },
  });

  const detail = subscription.data;
  if (!detail) {
    return (
      <Screen title={ar.adjust.title} onBack={() => router.back()}>
        {subscription.isError ? <Notice tone="bad" title={errorText(subscription.error)} /> : <LoadingState />}
      </Screen>
    );
  }

  const kinds = allowedAdjustKinds(detail.permissions);
  const chargeTypes = detail.charge_types ?? meChargeTypes ?? [];
  const current: AdjustForm = form ?? { kind: kinds[0] ?? 'charge', chargeType: chargeTypes[0]?.value ?? null, amount: '', notes: '', voucher: '', confirmOverBalance: false };
  const chosenType = chargeTypes.find((item) => item.value === current.chargeType);
  const minimumPayment = detail.subscription.minimum_payment ?? null;
  const minimumLocked = current.kind === 'charge' && chosenType?.value === 'minimum_charge' && Boolean(minimumPayment);
  const locked = money.phase !== 'idle';
  const edit = (change: Partial<AdjustForm>) => {
    setForm({ ...current, ...change });
    setProblem(null);
    setDone(null);
  };

  function proceed() {
    const built = adjustmentRequest(current, chargeTypes, minimumPayment);
    if ('problem' in built) {
      setProblem(built.problem);
      return;
    }
    const amount = String(built.request.amount ?? built.request.value);
    money.ask({
      path: `subscriptions/${subscriptionId}/${built.path}`,
      request: built.request,
      summary: ar.adjust.summary(ar.adjust.kinds[current.kind], amount, detail?.subscription.full_name ?? ''),
    });
  }

  /** The server's reason for a refused field, under that field. */
  const fieldError = (...fields: string[]) => fields.map((field) => money.fieldErrors[field]?.[0]).find(Boolean) ?? null;

  const pendingAmount = money.pending ? String((money.pending.request as Record<string, unknown>).amount ?? (money.pending.request as Record<string, unknown>).value ?? '') : '';

  return (
    <Screen title={ar.adjust.title} onBack={() => router.back()} scroll footer={money.phase === 'idle' ? <PrimaryKey onPress={proceed}>{ar.adjust.submit}</PrimaryKey> : null}>
      <BodyText>{detail.subscription.full_name}</BodyText>
      <WritePanel
        write={money}
        title={ar.adjust.confirmTitle(ar.adjust.kinds[current.kind])}
        description={ar.adjust.confirmBody(ar.adjust.kinds[current.kind], ltr(pendingAmount), detail.subscription.full_name)}
        confirmLabel={ar.adjust.confirm}
      />
      {done ? <Notice tone="good" title={done} /> : null}
      {problem ? <Notice tone="warn" title={problem} /> : null}
      <ChoiceGroup<AdjustKind> label={ar.adjust.kind} options={kinds.map((kind) => ({ value: kind, label: ar.adjust.kinds[kind] }))} value={current.kind} onChange={(kind) => edit({ kind })} isDisabled={locked} />
      {current.kind === 'charge' ? (
        <ChoiceGroup
          label={ar.adjust.chargeType}
          options={chargeTypes.map((item) => ({ value: item.value, label: item.label }))}
          value={current.chargeType}
          onChange={(chargeType) => edit({ chargeType, amount: chargeTypes.find((item) => item.value === chargeType)?.usual_amount ?? current.amount })}
          isDisabled={locked}
        />
      ) : null}
      <TextInputField
        label={ar.adjust.amount}
        value={minimumLocked ? (minimumPayment ?? '') : current.amount}
        onChangeText={(amount) => edit({ amount: latinDigits(amount) })}
        keyboardType="decimal-pad"
        ltr
        isDisabled={locked || minimumLocked}
        error={fieldError('amount', 'value')}
        description={minimumLocked ? ar.adjust.minimumLocked : chosenType?.usual_amount && current.kind === 'charge' ? ar.adjust.usual(ltr(chosenType.usual_amount)) : null}
      />
      <TextInputField label={ar.adjust.notes} value={current.notes} onChangeText={(notes) => edit({ notes })} multiline isDisabled={locked} error={fieldError('notes')} />
      {current.kind === 'clearing' ? <TextInputField label={ar.adjust.voucher} value={current.voucher} onChangeText={(voucher) => edit({ voucher })} ltr isDisabled={locked} error={fieldError('manual_voucher_number')} /> : null}
      {current.kind === 'clearing' && money.refusedFields.includes('confirm_over_balance') ? (
        <CheckBox label={ar.adjust.confirmOverBalance} checked={current.confirmOverBalance} onChange={(confirmOverBalance) => edit({ confirmOverBalance })} isDisabled={locked} />
      ) : null}
    </Screen>
  );
}
