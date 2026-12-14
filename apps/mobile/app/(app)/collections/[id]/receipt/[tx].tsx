import { useQuery } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { Share } from 'react-native';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { useTenantStore } from '@/store/tenant';
import { BodyText, CompanyBadge, Figure, LoadingState, ltr, Notice, Screen, SecondaryKey, Section } from '@/ui';

/** M03: a payment's receipt from the server, with the company's name and logo; shared as text. */
export default function ReceiptScreen() {
  const { id, tx } = useLocalSearchParams<{ id: string; tx: string }>();
  const tenant = useTenantStore((state) => state.tenant);
  const query = useQuery({ queryKey: ['receipt', Number(id), Number(tx)], queryFn: () => admin.receipt(appApi(), Number(id), Number(tx)) });
  const data = query.data;

  if (!data) {
    return (
      <Screen title={ar.receipt.title} onBack={() => router.back()}>
        {query.isError ? <Notice tone="bad" title={errorText(query.error)} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : <LoadingState />}
      </Screen>
    );
  }

  const { receipt, subscription } = data;
  const voucher = receipt.voucher_number ?? receipt.manual_voucher_number ?? '—';
  const line = (label: string, value: string | null | undefined) => (value ? <BodyText>{`${label}: ${value}`}</BodyText> : null);
  const share = () =>
    void Share.share({
      message: ar.receipt.shareText(tenant?.name ?? '', subscription.full_name, subscription.account_number ?? '', formatMoney(receipt.amount), receipt.currency_label ?? receipt.currency, receipt.date, voucher),
    });

  return (
    <Screen title={ar.receipt.title} onBack={() => router.back()} scroll footer={<SecondaryKey onPress={share}>{ar.receipt.share}</SecondaryKey>}>
      {receipt.cancellation ? <Notice tone="bad" title={ar.receipt.cancelled} description={[receipt.cancellation.reason_label, receipt.cancellation.by].filter(Boolean).join(' · ')} /> : null}
      <Section>
        {tenant ? <CompanyBadge name={tenant.name} logoUrl={tenant.logoUrl} /> : null}
        <BodyText>{`${subscription.full_name} · ${ltr(subscription.account_number)}`}</BodyText>
        <Figure label={receipt.payment_method_label ?? ar.receipt.title} value={formatMoney(receipt.amount)} unit={receipt.currency_label ?? receipt.currency} tone="pay" large />
        {line(ar.receipt.voucher, ltr(voucher))}
        {line(ar.receipt.date, ltr(`${receipt.date}${receipt.time ? ` ${receipt.time}` : ''}`))}
        {line(ar.receipt.bank, receipt.bank_name)}
        {line(ar.receipt.sender, receipt.sender_name)}
        {line(ar.receipt.reference, receipt.reference_number ? ltr(receipt.reference_number) : null)}
        {line(ar.receipt.recordedBy, receipt.recorded_by)}
        {receipt.balance_after ? <Figure label={ar.receipt.balanceAfter} value={formatMoney(receipt.balance_after)} unit={ar.common.shekel} /> : null}
      </Section>
    </Screen>
  );
}
