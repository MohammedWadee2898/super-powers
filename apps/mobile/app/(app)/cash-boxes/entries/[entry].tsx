import { useQuery } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { WritePanel } from '@/components/WritePanel';
import { useOnlineWrite } from '@/hooks/useOnlineWrite';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { amountCents, formatMoney, latinDigits } from '@/money/amounts';
import { BodyText, Figure, LoadingState, ltr, Notice, PrimaryKey, Screen, Section, TextInputField } from '@/ui';

type AuditBody = { bank_amount: string; reason: string | null; revision: string | null; parts?: { transaction_id: number; bank_amount: string }[] };

/** M09: the auditor's check of one bank transfer: what reached the bank, and why it differs. */
export default function BankAuditScreen() {
  const { entry } = useLocalSearchParams<{ entry: string }>();
  const entryId = Number(entry);
  const query = useQuery({ queryKey: ['bank-audit', entryId], queryFn: () => admin.bankAudit(appApi(), entryId) });
  const [amount, setAmount] = useState<string | null>(null);
  const [reason, setReason] = useState<string | null>(null);
  const [parts, setParts] = useState<Record<number, string>>({});
  const [saved, setSaved] = useState<string | null>(null);
  const write = useOnlineWrite<AuditBody, { difference: string }>((body) => admin.saveBankAudit(appApi(), entryId, body), {
    scope: `bank-audit:${entryId}`,
    onDone: async (result) => {
      setSaved(ar.bankAudit.saved(ltr(formatMoney(result.difference))));
      await query.refetch();
    },
  });

  const data = query.data;
  if (!data) {
    return (
      <Screen title={ar.bankAudit.title} onBack={() => router.back()}>
        {query.isError ? <Notice tone="bad" title={errorText(query.error)} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : <LoadingState />}
      </Screen>
    );
  }

  const bankAmount = amount ?? data.bank_amount ?? '';
  const editable = data.can_save && !data.posted && write.phase === 'idle';
  const splitParts = data.split?.parts ?? [];
  const valid = amountCents(bankAmount) !== null && splitParts.every((part) => amountCents(parts[part.transaction_id] ?? part.bank_amount ?? '') !== null);

  return (
    <Screen
      title={ar.bankAudit.title}
      onBack={() => router.back()}
      scroll
      footer={
        editable ? (
          <PrimaryKey
            onPress={() =>
              write.ask({
                bank_amount: bankAmount,
                reason: (reason ?? data.reason ?? '').trim() || null,
                revision: data.split?.revision ?? null,
                ...(splitParts.length > 0 ? { parts: splitParts.map((part) => ({ transaction_id: part.transaction_id, bank_amount: parts[part.transaction_id] ?? part.bank_amount ?? '' })) } : {}),
              })
            }
            isDisabled={!valid}
          >
            {ar.bankAudit.save}
          </PrimaryKey>
        ) : null
      }
    >
      <WritePanel write={write} title={ar.bankAudit.confirmTitle} description={write.pending ? ar.bankAudit.confirmBody(ltr(write.pending.bank_amount)) : null} confirmLabel={ar.branchBoxes.confirm} />
      {saved ? <Notice tone="good" title={saved} /> : null}
      {data.posted ? <Notice tone="info" title={ar.bankAudit.posted} /> : !data.can_save ? <BodyText muted small>{ar.bankAudit.readOnly}</BodyText> : null}
      <Section>
        <BodyText>{`${data.subscription.full_name} · ${ltr(data.subscription.account_number)}`}</BodyText>
        <Figure label={ar.bankAudit.recorded} value={formatMoney(data.recorded_amount)} unit={data.currency} />
        {data.bank_name || data.reference_number ? <BodyText muted>{[data.bank_name, data.reference_number ? ltr(data.reference_number) : null].filter(Boolean).join(' · ')}</BodyText> : null}
      </Section>
      <TextInputField label={ar.bankAudit.bankAmount} value={bankAmount} onChangeText={(value) => setAmount(latinDigits(value))} keyboardType="decimal-pad" ltr isDisabled={!editable} />
      {splitParts.map((part) => (
        <TextInputField
          key={part.transaction_id}
          label={ar.bankAudit.part(part.subscription)}
          value={parts[part.transaction_id] ?? part.bank_amount ?? ''}
          onChangeText={(value) => setParts((current) => ({ ...current, [part.transaction_id]: latinDigits(value) }))}
          keyboardType="decimal-pad"
          ltr
          isDisabled={!editable}
          description={`${ar.bankAudit.recorded}: ${ltr(formatMoney(part.recorded))}`}
        />
      ))}
      <TextInputField label={ar.bankAudit.reason} value={reason ?? data.reason ?? ''} onChangeText={setReason} multiline isDisabled={!editable} />
    </Screen>
  );
}
