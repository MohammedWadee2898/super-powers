import { useQuery, useQueryClient } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useEffect, useState } from 'react';
import { View } from 'react-native';

import { appApi } from '@/api/appClient';
import { endpoints } from '@/api/endpoints';
import type { RecordedSplitPayment, SplitPaymentInput } from '@/api/types';
import { trustedNow } from '@/clock/trustedClock';
import { openDatabase } from '@/db/database';
import { localKeys, useSubscription, useUserId } from '@/hooks/field';
import { useDebounced } from '@/hooks/useDebounced';
import { useOneAtATime } from '@/hooks/useOneAtATime';
import { ar } from '@/i18n/ar';
import { newOperationId } from '@/lib/ids';
import { amountCents, centsToAmount, formatMoney, latinDigits } from '@/money/amounts';
import { localDate } from '@/money/paymentForm';
import { EMPTY_SPLIT_FORM, splitProblem, type SplitForm, type SplitPart as Part } from '@/money/splitForm';
import { useSessionStore } from '@/store/session';
import { findPendingMoney, forgetPendingMoney, submitMoney, type PendingMoney } from '@/sync/moneySubmitter';
import { BodyText, CheckBox, ChoiceGroup, DangerKey, Figure, ListRow, ltr, Notice, PrimaryKey, QuietKey, Screen, SearchInput, SecondaryKey, Section, TextInputField } from '@/ui';

/** F13: one bank transfer shared between subscribers, added up in exact agorot. */
export default function SplitPaymentScreen() {
  const { id } = useLocalSearchParams<{ id: string }>();
  const subscriptionId = Number(id);
  const detail = useSubscription(subscriptionId).data;
  const me = useSessionStore((state) => state.me);
  const userId = useUserId();
  const queryClient = useQueryClient();

  const [form, setForm] = useState<SplitForm>(EMPTY_SPLIT_FORM);
  const [editedParts, setParts] = useState<Part[] | null>(null);
  const [search, setSearch] = useState('');
  const term = useDebounced(search.trim(), 300);
  const [collectorConfirmed, setCollectorConfirmed] = useState(false);
  const [needsOverpayment, setNeedsOverpayment] = useState(false);
  const [overpaymentConfirmed, setOverpaymentConfirmed] = useState(false);
  const [needsDuplicate, setNeedsDuplicate] = useState(false);
  const [duplicateConfirmed, setDuplicateConfirmed] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);
  const [unconfirmed, setUnconfirmed] = useState(false);
  const [discarding, setDiscarding] = useState(false);
  const [recorded, setRecorded] = useState<RecordedSplitPayment | null>(null);
  /** The request built once and kept until the server settles it. */
  /** A second tap never makes a second operation_id. */
  const oneAtATime = useOneAtATime();
  const [submission, setSubmission] = useState<PendingMoney<SplitPaymentInput> | null>(null);

  const results = useQuery({ queryKey: ['subscriptions', term], queryFn: ({ signal }) => endpoints.searchSubscriptions(appApi(), { search: term }, signal), enabled: term.length >= 2 });

  // A transfer sent before without an answer comes back with its subscribers.
  useEffect(() => {
    if (userId === null) {
      return;
    }
    void openDatabase()
      .then((db) => findPendingMoney(db, userId, 'split', subscriptionId))
      .then((pending) => {
        if (!pending) {
          return;
        }
        const request = pending.request as SplitPaymentInput;
        const known = (pending.context?.parts ?? []) as Omit<Part, 'amount'>[];
        setSubmission(pending as PendingMoney<SplitPaymentInput>);
        setParts(request.parts.map((part) => ({ ...(known.find((item) => item.id === part.subscription_id) ?? { id: part.subscription_id, full_name: `#${part.subscription_id}`, account_number: '' }), amount: part.amount })));
        setForm({
          total: request.total_amount,
          bank: request.bank_name,
          senderBank: request.sender_bank_name ?? null,
          senderName: request.sender_name,
          reference: request.reference_number,
          receivedOn: request.bank_received_on ?? '',
          notes: request.notes ?? '',
        });
        setCollectorConfirmed(true);
        setUnconfirmed(true);
        setError(ar.split.unconfirmed);
      });
  }, [userId, subscriptionId]);

  const parts = editedParts ?? (detail ? [{ id: detail.subscription.id, full_name: detail.subscription.full_name, account_number: detail.subscription.account_number, amount: '' }] : []);
  const locked = busy || submission !== null;
  const totalCents = amountCents(form.total) ?? 0;
  const allocated = parts.reduce((sum, part) => sum + (amountCents(part.amount) ?? 0), 0);
  const problem = splitProblem(form, parts, localDate(trustedNow()));
  const ready = collectorConfirmed && (!needsOverpayment || overpaymentConfirmed) && (!needsDuplicate || duplicateConfirmed);

  function changed() {
    setCollectorConfirmed(false);
    setOverpaymentConfirmed(false);
    setDuplicateConfirmed(false);
    setNeedsOverpayment(false);
    setNeedsDuplicate(false);
    setError(null);
  }

  function edit(change: Partial<SplitForm>) {
    if (!locked) {
      setForm((current) => ({ ...current, ...change }));
      changed();
    }
  }

  function setPartAmount(partId: number, amount: string) {
    if (!locked) {
      setParts(parts.map((part) => (part.id === partId ? { ...part, amount: latinDigits(amount) } : part)));
      changed();
    }
  }

  function send() {
    return oneAtATime.run(sendOnce);
  }

  async function sendOnce(): Promise<boolean> {
    if ((unconfirmed && !submission) || userId === null || busy) {
      return false;
    }
    if (!submission && problem) {
      setError(problem);
      return false;
    }
    setBusy(true);
    setError(null);
    const operationId = newOperationId();
    const pending: PendingMoney<SplitPaymentInput> = submission ?? {
      operation_id: operationId,
      user_id: userId,
      kind: 'split',
      subscription_id: subscriptionId,
      path: 'split-payments',
      request: {
        operation_id: operationId,
        collector_confirmed: true,
        total_amount: form.total.replace(/\.$/, ''),
        bank_name: form.bank ?? '',
        sender_bank_name: form.senderBank,
        bank_received_on: form.receivedOn || null,
        sender_name: form.senderName.trim(),
        reference_number: form.reference.trim(),
        notes: form.notes.trim() || null,
        confirm_overpayment: overpaymentConfirmed,
        confirm_duplicate_reference: duplicateConfirmed,
        parts: parts.map((part) => ({ subscription_id: part.id, amount: part.amount.replace(/\.$/, '') })),
      },
      summary: `حوالة موزّعة ${form.total} ₪ (${parts.map((part) => part.full_name).join('، ')})`,
      context: { parts: parts.map(({ id: partId, full_name, account_number }) => ({ id: partId, full_name, account_number })) },
      saved_at: new Date().toISOString(),
    };
    useSessionStore.getState().setBusy(true);
    let recorded = false;
    try {
      setSubmission(pending);
      const outcome = await submitMoney<RecordedSplitPayment>(await openDatabase(), appApi(), pending);
      if (outcome.status === 'recorded') {
        setSubmission(null);
        setUnconfirmed(false);
        setRecorded(outcome.result);
        recorded = true;
      } else if (outcome.status === 'unconfirmed') {
        setUnconfirmed(true);
        setError(outcome.error ? `${outcome.error.message}\n${ar.split.unconfirmed}` : ar.split.unconfirmed);
      } else {
        setSubmission(null);
        setUnconfirmed(false);
        setNeedsOverpayment('confirm_overpayment' in outcome.error.fieldErrors);
        setNeedsDuplicate('confirm_duplicate_reference' in outcome.error.fieldErrors);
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
    changed();
    await queryClient.invalidateQueries({ queryKey: localKeys.pendingMoney });
  }

  if (recorded) {
    return (
      <Screen title={ar.split.recordedTitle} scroll footer={<PrimaryKey onPress={() => router.back()}>{ar.payment.done}</PrimaryKey>}>
        <Section>
          <Figure label={ar.split.total} value={formatMoney(recorded.total_amount)} unit={ar.common.shekel} tone="pay" large />
          <BodyText>{`${ar.payment.reference}: ${ltr(recorded.reference_number)}`}</BodyText>
        </Section>
        {recorded.parts.map((part) => (
          <ListRow
            key={part.id}
            title={part.subscription}
            detail={`${ar.payment.balanceAfter}: ${ltr(formatMoney(part.balance_after))}${part.voucher_number ? ` · ${ltr(part.voucher_number)}` : ''}`}
            trailing={<BodyText>{`${ltr(formatMoney(part.amount))} ${ar.common.shekel}`}</BodyText>}
          />
        ))}
      </Screen>
    );
  }

  return (
    <Screen
      title={ar.split.title}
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
            {busy ? ar.payment.sending : ar.split.submit}
          </PrimaryKey>
        )
      }
    >
      {error ? <Notice tone={unconfirmed ? 'bad' : 'warn'} title={unconfirmed ? ar.payment.unconfirmedTitle : error} description={unconfirmed ? error : null} /> : null}
      {discarding ? <Notice tone="warn" title={ar.payment.discardWarning} /> : null}
      <TextInputField label={ar.split.total} value={form.total} onChangeText={(total) => edit({ total: latinDigits(total) })} keyboardType="decimal-pad" ltr isDisabled={locked} />
      <Section title={ar.split.parts}>
        {parts.map((part, index) => (
          <View key={part.id} className="gap-2">
            <TextInputField label={ar.split.partAmount(part.full_name)} value={part.amount} onChangeText={(amount) => setPartAmount(part.id, amount)} keyboardType="decimal-pad" ltr isDisabled={locked} />
            {index > 0 && !locked ? (
              <QuietKey
                onPress={() => {
                  setParts(parts.filter((item) => item.id !== part.id));
                  changed();
                }}
              >
                {ar.split.remove}
              </QuietKey>
            ) : null}
          </View>
        ))}
        <BodyText muted>{ar.split.remaining(ltr(formatMoney(centsToAmount(allocated))), ltr(formatMoney(centsToAmount(totalCents - allocated))))}</BodyText>
        {!locked ? <SearchInput label={ar.split.addSubscriber} value={search} onChange={setSearch} /> : null}
        {!locked && term.length >= 2
          ? (results.data?.data ?? [])
              .filter((item) => !parts.some((part) => part.id === item.id))
              .slice(0, 5)
              .map((item) => (
                <ListRow
                  key={item.id}
                  title={item.full_name}
                  detail={ltr(item.account_number)}
                  onPress={() => {
                    setParts([...parts, { id: item.id, full_name: item.full_name, account_number: item.account_number, amount: '' }]);
                    setSearch('');
                    changed();
                  }}
                />
              ))
          : null}
      </Section>
      <ChoiceGroup label={ar.payment.bank} options={(me?.payment.transfer_banks ?? []).map((bank) => ({ value: bank.name, label: bank.name }))} value={form.bank} onChange={(bank) => edit({ bank })} isDisabled={locked} />
      {(me?.payment.sender_banks ?? []).length > 0 ? (
        <ChoiceGroup label={ar.payment.senderBank} options={(me?.payment.sender_banks ?? []).map((bank) => ({ value: bank.name, label: bank.name }))} value={form.senderBank} onChange={(senderBank) => edit({ senderBank })} isDisabled={locked} />
      ) : null}
      <TextInputField label={ar.payment.senderName} value={form.senderName} onChangeText={(senderName) => edit({ senderName })} isDisabled={locked} />
      <TextInputField label={ar.payment.reference} value={form.reference} onChangeText={(reference) => edit({ reference: latinDigits(reference) })} ltr isDisabled={locked} />
      <TextInputField label={ar.payment.receivedOn} value={form.receivedOn} onChangeText={(receivedOn) => edit({ receivedOn: latinDigits(receivedOn) })} ltr keyboardType="numbers-and-punctuation" isDisabled={locked} />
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
