import { useQueryClient } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';

import { appApi } from '@/api/appClient';
import type { CurrencyCode, PaymentInput, PaymentMethod, RecordedPayment } from '@/api/types';
import { trustedNow } from '@/clock/trustedClock';
import { openDatabase } from '@/db/database';
import { localKeys, useSubscription, useUserId } from '@/hooks/field';
import { useOneAtATime } from '@/hooks/useOneAtATime';
import { ar } from '@/i18n/ar';
import { localDateTime } from '@/lib/dates';
import { newOperationId } from '@/lib/ids';
import { centsToAmount, enterAmountKey, exchangeRatesFrom, formatMoney, latinDigits } from '@/money/amounts';
import { quickAmounts } from '@/money/quickAmounts';
import { emptyPaymentForm, formFromRequest, localDate, paymentInShekelsCents, paymentProblem, paymentRequest, type PaymentFormState } from '@/money/paymentForm';
import { useSessionStore } from '@/store/session';
import { useTenantStore } from '@/store/tenant';
import { findPendingMoney, forgetPendingMoney, submitMoney, UNCONFIRMED_PAYMENT_MESSAGE, type PendingMoney } from '@/sync/moneySubmitter';
import { AmountPad, BodyText, CheckBox, ChoiceGroup, CompanyBadge, DangerKey, Figure, LoadingState, ltr, Notice, PrimaryKey, QuietKey, Screen, SecondaryKey, Section, TextInputField } from '@/ui';

const CURRENCY_LABEL: Record<CurrencyCode, string> = { ILS: 'شيكل', USD: 'دولار', JOD: 'دينار', EUR: 'يورو' };

/**
 * F11: record one payment, then its receipt. The request is saved on the
 * phone before it is sent; an answer lost on the way leaves it "unconfirmed",
 * the form frozen, to be sent again with the same operation_id or discarded
 * after checking today's payments (MOBILE-APP.md 6.3).
 */
export default function PaymentScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const subscriptionId = Number(id);
  const subscription = useSubscription(subscriptionId);
  const detail = subscription.data;
  const me = useSessionStore((state) => state.me);
  const tenant = useTenantStore((state) => state.tenant);
  const userId = useUserId();
  const queryClient = useQueryClient();

  const [restoredName, setRestoredName] = useState<string | null>(null);
  const subscriberName = detail?.subscription.full_name ?? restoredName ?? '';
  const methods: PaymentMethod[] = (detail?.permissions.payment_methods ?? me?.payment.methods ?? []).filter((method) => (me?.payment.methods ?? [method]).includes(method));
  const rates = exchangeRatesFrom(me?.payment.currencies);

  const [editedForm, setForm] = useState<PaymentFormState | null>(null);
  const [pendingChecked, setPendingChecked] = useState(false);
  const [collectorConfirmed, setCollectorConfirmed] = useState(false);
  const [needsOverpayment, setNeedsOverpayment] = useState(false);
  const [overpaymentConfirmed, setOverpaymentConfirmed] = useState(false);
  const [needsDuplicate, setNeedsDuplicate] = useState(false);
  const [duplicateConfirmed, setDuplicateConfirmed] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [unconfirmed, setUnconfirmed] = useState(false);
  const [discarding, setDiscarding] = useState(false);
  const [receipt, setReceipt] = useState<RecordedPayment | null>(null);
  /** The request built once and kept until the server settles it. */
  /** A second tap never makes a second operation_id. */
  const oneAtATime = useOneAtATime();
  const [submission, setSubmission] = useState<PendingMoney<PaymentInput> | null>(null);

  // A payment sent before without an answer comes back exactly as it was sent.
  useEffect(() => {
    if (userId === null) {
      return;
    }
    let cancelled = false;
    void openDatabase()
      .then((db) => findPendingMoney(db, userId, 'payment', subscriptionId))
      .then((pending) => {
        if (cancelled) {
          return;
        }
        if (pending) {
          const name = String(pending.context?.full_name ?? '');
          setSubmission(pending as PendingMoney<PaymentInput>);
          setRestoredName(name);
          setForm(formFromRequest(pending.request as PaymentInput, name));
          setCollectorConfirmed(true);
          setUnconfirmed(true);
          setError(UNCONFIRMED_PAYMENT_MESSAGE);
        }
        setPendingChecked(true);
      });
    return () => {
      cancelled = true;
    };
  }, [userId, subscriptionId]);

  const form = editedForm ?? (pendingChecked && detail ? emptyPaymentForm(methods, detail.subscription.full_name) : null);

  if (!form) {
    return (
      <Screen title={ar.payment.title} onBack={() => router.back()}>
        {subscription.isError ? <Notice tone="bad" title={ar.common.offline} actionLabel={ar.common.retry} onAction={() => void subscription.refetch()} /> : <LoadingState />}
      </Screen>
    );
  }

  const locked = busy || submission !== null;
  const shekels = paymentInShekelsCents(form, rates);
  const problem = paymentProblem(form, { methods, rates, today: localDate(trustedNow()) });

  function edit(change: Partial<PaymentFormState>) {
    if (locked || !form) {
      return;
    }
    // Any change asks for the confirmations again.
    setForm({ ...form, ...change });
    setCollectorConfirmed(false);
    setOverpaymentConfirmed(false);
    setDuplicateConfirmed(false);
    setError(null);
  }

  function send() {
    return oneAtATime.run(sendOnce);
  }

  async function sendOnce(): Promise<boolean> {
    if ((unconfirmed && !submission) || !form || userId === null || busy) {
      return false;
    }
    if (!submission && problem) {
      setError(problem);
      return false;
    }
    setBusy(true);
    setError(null);
    const operationId = newOperationId();
    const pending: PendingMoney<PaymentInput> = submission ?? {
      operation_id: operationId,
      user_id: userId,
      kind: 'payment',
      subscription_id: subscriptionId,
      path: `subscriptions/${subscriptionId}/payments`,
      request: paymentRequest(form, operationId, { overpayment: overpaymentConfirmed, duplicateReference: duplicateConfirmed }),
      summary: `دفعة ${form.amount} ${form.currency} من ${subscriberName}`,
      context: { full_name: subscriberName },
      saved_at: new Date().toISOString(),
    };
    useSessionStore.getState().setBusy(true);
    let recorded = false;
    try {
      setSubmission(pending);
      const outcome = await submitMoney<RecordedPayment>(await openDatabase(), appApi(), pending);
      if (outcome.status === 'recorded') {
        setSubmission(null);
        setUnconfirmed(false);
        setReceipt(outcome.result);
        recorded = true;
        await queryClient.invalidateQueries({ queryKey: ['subscription', subscriptionId] });
      } else if (outcome.status === 'unconfirmed') {
        setUnconfirmed(true);
        setError(outcome.error ? `${outcome.error.message}\n${UNCONFIRMED_PAYMENT_MESSAGE}` : UNCONFIRMED_PAYMENT_MESSAGE);
      } else {
        setSubmission(null);
        setUnconfirmed(false);
        setNeedsOverpayment((current) => current || 'confirm_overpayment' in outcome.error.fieldErrors);
        setNeedsDuplicate((current) => current || 'confirm_duplicate_reference' in outcome.error.fieldErrors);
        setCollectorConfirmed(false);
        setError(outcome.error.message);
      }
    } finally {
      useSessionStore.getState().setBusy(false);
      setBusy(false);
      await queryClient.invalidateQueries({ queryKey: localKeys.pendingMoney });
    }
    return recorded;
  }

  async function discard() {
    if (submission) {
      await forgetPendingMoney(await openDatabase(), submission.operation_id);
    }
    setSubmission(null);
    setUnconfirmed(false);
    setDiscarding(false);
    setCollectorConfirmed(false);
    setError(null);
    await queryClient.invalidateQueries({ queryKey: localKeys.pendingMoney });
  }

  function startAnother() {
    oneAtATime.release();
    setReceipt(null);
    setForm(emptyPaymentForm(methods, subscriberName));
    setCollectorConfirmed(false);
    setNeedsOverpayment(false);
    setNeedsDuplicate(false);
  }

  if (receipt) {
    return (
      <Screen
        title={ar.payment.receiptTitle}
        scroll
        footer={
          <>
            <PrimaryKey onPress={startAnother}>{ar.payment.another}</PrimaryKey>
            <SecondaryKey onPress={() => router.back()}>{ar.payment.done}</SecondaryKey>
          </>
        }
      >
        <Section>
          {tenant ? <CompanyBadge name={tenant.name} logoUrl={tenant.logoUrl} /> : null}
          <BodyText>{subscriberName}</BodyText>
          <Figure label={ar.payment.amount} value={formatMoney(receipt.amount)} unit={receipt.currency} tone="pay" large />
          {receipt.currency !== 'ILS' ? <BodyText muted>{ar.payment.inShekels(ltr(formatMoney(receipt.amount_in_shekels)))}</BodyText> : null}
          <BodyText>{receipt.payment_method === 'cash' ? ar.payment.cash : [ar.payment.transfer, receipt.bank_name].filter(Boolean).join(' · ')}</BodyText>
          {receipt.voucher_number ? <BodyText>{`${ar.payment.voucherNumber}: ${ltr(receipt.voucher_number)}`}</BodyText> : null}
          {receipt.reference_number ? <BodyText>{`${ar.payment.reference}: ${ltr(receipt.reference_number)}`}</BodyText> : null}
          <BodyText muted>{`${ar.payment.recordedAt}: ${ltr(localDateTime(receipt.recorded_at))}`}</BodyText>
          <Figure label={ar.payment.balanceAfter} value={formatMoney(receipt.balance_after)} unit={ar.common.shekel} tone={Number(receipt.balance_after) > 0 ? 'owe' : 'pay'} />
        </Section>
      </Screen>
    );
  }

  const transfer = form.method === 'bank_transfer';
  const currencies: CurrencyCode[] = ['ILS', ...(Object.keys(rates) as CurrencyCode[]).filter((code) => code !== 'ILS')];
  const ready = collectorConfirmed && (!needsOverpayment || overpaymentConfirmed) && (!needsDuplicate || duplicateConfirmed);

  return (
    <Screen
      title={ar.payment.title}
      onBack={() => router.back()}
      scroll
      footer={
        unconfirmed ? (
          <>
            <PrimaryKey onPress={() => void send()} isDisabled={busy}>
              {busy ? ar.payment.sending : ar.payment.resend}
            </PrimaryKey>
            <SecondaryKey onPress={() => router.push('/collections/today')}>{ar.payment.checkToday}</SecondaryKey>
            {discarding ? <DangerKey onPress={() => void discard()}>{ar.payment.confirmDiscard}</DangerKey> : <QuietKey onPress={() => setDiscarding(true)}>{ar.payment.discard}</QuietKey>}
          </>
        ) : (
          <PrimaryKey onPress={() => void send()} isDisabled={busy || !ready}>
            {busy ? ar.payment.sending : ar.payment.submit}
          </PrimaryKey>
        )
      }
    >
      <BodyText>{subscriberName}</BodyText>
      {error ? <Notice tone={unconfirmed ? 'bad' : 'warn'} title={unconfirmed ? ar.payment.unconfirmedTitle : error} description={unconfirmed ? error : null} /> : null}
      {discarding ? <Notice tone="warn" title={ar.payment.discardWarning} /> : null}
      <ChoiceGroup
        label={ar.payment.method}
        options={methods.map((method) => ({ value: method, label: method === 'cash' ? ar.payment.cash : ar.payment.transfer }))}
        value={form.method}
        onChange={(method) => edit({ method })}
        isDisabled={locked}
      />
      {currencies.length > 1 ? (
        <ChoiceGroup label={ar.payment.currency} options={currencies.map((code) => ({ value: code, label: CURRENCY_LABEL[code] }))} value={form.currency} onChange={(currency) => edit({ currency })} isDisabled={locked} />
      ) : null}
      <AmountPad
        label={ar.payment.amount}
        value={form.amount}
        unit={form.currency === 'ILS' ? ar.common.shekel : CURRENCY_LABEL[form.currency]}
        onKey={(key) => edit({ amount: enterAmountKey(form.amount, key) })}
        isDisabled={locked}
        deleteLabel={ar.payment.deleteDigit}
        pointLabel={ar.payment.point}
        chips={
          form.currency === 'ILS' && detail
            ? quickAmounts(detail.subscription.balance, detail.subscription.minimum_payment).map((quick) => ({
                label: `${ar.payment.quick[quick.key]} (${formatMoney(quick.amount)})`,
                onPress: () => edit({ amount: quick.amount }),
              }))
            : []
        }
      />
      {form.currency !== 'ILS' && shekels !== null ? <BodyText muted small>{ar.payment.inShekels(ltr(formatMoney(centsToAmount(shekels))))}</BodyText> : null}
      {transfer ? (
        <>
          <ChoiceGroup label={ar.payment.bank} options={(me?.payment.transfer_banks ?? []).map((bank) => ({ value: bank.name, label: bank.name }))} value={form.bank} onChange={(bank) => edit({ bank })} isDisabled={locked} />
          {(me?.payment.sender_banks ?? []).length > 0 ? (
            <ChoiceGroup label={ar.payment.senderBank} options={(me?.payment.sender_banks ?? []).map((bank) => ({ value: bank.name, label: bank.name }))} value={form.senderBank} onChange={(senderBank) => edit({ senderBank })} isDisabled={locked} />
          ) : null}
          <CheckBox
            label={ar.payment.senderIsSubscriber}
            checked={form.senderIsSubscriber}
            onChange={(checked) => edit({ senderIsSubscriber: checked, senderName: checked ? subscriberName : '' })}
            isDisabled={locked}
          />
          {!form.senderIsSubscriber ? <TextInputField label={ar.payment.senderName} value={form.senderName} onChangeText={(senderName) => edit({ senderName })} isDisabled={locked} /> : null}
          <TextInputField label={ar.payment.reference} value={form.reference} onChangeText={(reference) => edit({ reference: latinDigits(reference) })} ltr isDisabled={locked} />
          <TextInputField label={ar.payment.receivedOn} value={form.receivedOn} onChangeText={(receivedOn) => edit({ receivedOn: latinDigits(receivedOn) })} ltr keyboardType="numbers-and-punctuation" isDisabled={locked} />
        </>
      ) : (
        <TextInputField label={ar.payment.voucher} value={form.voucher} onChangeText={(voucher) => edit({ voucher })} ltr isDisabled={locked} />
      )}
      <TextInputField label={ar.payment.notes} value={form.notes} onChangeText={(notes) => edit({ notes })} multiline isDisabled={locked} />
      {!unconfirmed ? (
        <>
          {needsOverpayment ? <CheckBox label={ar.payment.confirmOverpayment} checked={overpaymentConfirmed} onChange={setOverpaymentConfirmed} isDisabled={busy} /> : null}
          {needsDuplicate ? <CheckBox label={ar.payment.confirmDuplicate} checked={duplicateConfirmed} onChange={setDuplicateConfirmed} isDisabled={busy} /> : null}
          <CheckBox label={ar.payment.collectorConfirmed} checked={collectorConfirmed} onChange={setCollectorConfirmed} isDisabled={busy} />
          {problem ? <BodyText muted small>{problem}</BodyText> : null}
        </>
      ) : null}
    </Screen>
  );
}
