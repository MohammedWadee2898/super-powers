import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { periodToApprove, receivableByType, sendBoxAction, type BoxAction } from '@/cashBoxes/actions';
import { WritePanel } from '@/components/WritePanel';
import { useOnlineWrite } from '@/hooks/useOnlineWrite';
import { ar } from '@/i18n/ar';
import { localDateTime } from '@/lib/dates';
import { errorText } from '@/lib/errorText';
import { formatMoney } from '@/money/amounts';
import { useSessionStore } from '@/store/session';
import { BodyText, ChoiceGroup, EmptyState, Figure, ListRow, LoadingState, ltr, Notice, PrimaryKey, QuietKey, Row, Screen, SecondaryKey, Section, StatusPill, Tile } from '@/ui';

function confirmText(action: BoxAction | null): { title: string; description: string } {
  switch (action?.kind) {
    case 'start':
      return { title: ar.branchBoxes.startTitle, description: ar.branchBoxes.startBody };
    case 'receive':
      return { title: ar.branchBoxes.receiveTitle, description: ar.branchBoxes.receiveBody(action.label) };
    case 'receive-type':
      return { title: ar.branchBoxes.receiveTypeTitle, description: ar.branchBoxes.receiveTypeBody(ar.cashBox.types[action.type] ?? action.type, action.boxIds.length) };
    case 'electronic':
      return { title: ar.branchBoxes.electronicTitle, description: ar.branchBoxes.electronicBody(ar.branchBoxes.electronic[action.status], ltr(action.amount)) };
    case 'audit':
      return { title: ar.branchBoxes.auditTitle, description: ar.branchBoxes.auditBody(action.label) };
    case 'period':
      return { title: ar.branchBoxes.periodTitle, description: '' };
    default:
      return { title: '', description: '' };
  }
}

/**
 * M07 and M09: the work branch's boxes. Receiving, the transfer statuses, the
 * box and period audits each show only when the answer allows them (`access`,
 * `can_receive`, `can_audit`, `can_review_transfers`) and are confirmed first.
 */
export default function BranchCashBoxesScreen() {
  const branchId = useSessionStore((state) => state.me?.work_branch.current?.id ?? null);
  const [place, setPlace] = useState<'open' | 'closed'>('open');
  const [saved, setSaved] = useState(false);
  const query = useQuery({ queryKey: ['branch-boxes', branchId, place], queryFn: () => admin.branchBoxes(appApi(), branchId as number, place), enabled: branchId !== null });
  const write = useOnlineWrite<BoxAction, unknown>((action) => sendBoxAction(appApi(), branchId as number, action), {
    scope: `branch-boxes:${branchId}`,
    onDone: async () => {
      setSaved(true);
      await query.refetch();
    },
  });
  const ask = (action: BoxAction) => {
    setSaved(false);
    write.ask(action);
  };

  if (branchId === null) {
    return (
      <Screen title={ar.branchBoxes.title} onBack={() => router.back()}>
        <Notice tone="info" title={ar.branchBoxes.noBranch} />
      </Screen>
    );
  }

  const data = query.data;
  const idle = write.phase === 'idle';
  const period = data ? periodToApprove(data) : null;
  const text = confirmText(write.pending);

  return (
    <Screen title={data ? `${ar.branchBoxes.title}: ${data.branch.name}` : ar.branchBoxes.title} onBack={() => router.back()} scroll>
      <WritePanel write={write} title={text.title} description={text.description || null} confirmLabel={ar.branchBoxes.confirm} />
      {saved ? <Notice tone="good" title={ar.branchBoxes.saved} /> : null}
      <ChoiceGroup label={ar.branchBoxes.place} options={(['open', 'closed'] as const).map((value) => ({ value, label: ar.branchBoxes.places[value] }))} value={data?.place ?? place} onChange={setPlace} />
      {query.isError ? <Notice tone="bad" title={errorText(query.error)} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : null}
      {query.isLoading ? <LoadingState /> : null}
      {data && !data.started ? <Notice tone="info" title={ar.branchBoxes.notStarted} actionLabel={data.access.manage && idle ? ar.branchBoxes.start : undefined} onAction={() => ask({ kind: 'start' })} /> : null}
      {period && period.kind === 'period' && data?.period_audit && idle ? (
        <Section title={ar.branchBoxes.periodTitle}>
          <BodyText>{ar.branchBoxes.periodBody(data.period_audit.boxes, data.period_audit.transfers, data.period_audit.exceptions)}</BodyText>
          <PrimaryKey onPress={() => ask(period)}>{ar.branchBoxes.periodApprove}</PrimaryKey>
        </Section>
      ) : null}
      {data && idle
        ? receivableByType(data.boxes).map((group) => (
            <SecondaryKey key={group.type} onPress={() => ask({ kind: 'receive-type', type: group.type, boxIds: group.boxIds })}>
              {ar.branchBoxes.receiveType(ar.cashBox.types[group.type] ?? group.type, group.boxIds.length)}
            </SecondaryKey>
          ))
        : null}
      {data && data.boxes.length === 0 ? <EmptyState label={ar.branchBoxes.empty} /> : null}
      {data?.boxes.map((box) => {
        const label = ar.cashBox.box(ar.cashBox.types[box.type] ?? box.type, ltr(box.number));
        return (
          <Tile key={box.id}>
            <ListRow title={label} detail={box.person ? ar.branchBoxes.person(box.person) : null} trailing={<StatusPill label={box.audited ? ar.branchBoxes.audited : box.stage} tone={box.audited ? 'good' : 'neutral'} />} />
            <Row gap="wide">
              {Object.entries(box.totals).map(([currency, total]) => (
                <Figure key={currency} label={currency} value={formatMoney(total)} tone="pay" />
              ))}
            </Row>
            {idle && box.can_receive ? <PrimaryKey onPress={() => ask({ kind: 'receive', boxId: box.id, label })}>{ar.branchBoxes.receive}</PrimaryKey> : null}
            {idle && box.can_audit && !box.audited ? <SecondaryKey onPress={() => ask({ kind: 'audit', boxId: box.id, label })}>{ar.branchBoxes.audit}</SecondaryKey> : null}
            {box.payments.map((payment) => (
              <Tile key={payment.id}>
                <ListRow
                  title={payment.subscription?.full_name ?? (payment.voucher_number ? ltr(payment.voucher_number) : `#${payment.id}`)}
                  detail={[payment.occurred_at ? ltr(localDateTime(payment.occurred_at)) : null, payment.bank_name, payment.reference_number ? ltr(payment.reference_number) : null].filter(Boolean).join(' · ')}
                  trailing={<BodyText>{`${ltr(formatMoney(payment.amount))} ${payment.currency}`}</BodyText>}
                />
                {idle && box.type === 'bank_transfer' && box.can_receive ? (
                  <Row>
                    {(['confirmed', 'missing', 'rejected'] as const).map((status) => (
                      <QuietKey key={status} onPress={() => ask({ kind: 'electronic', entryId: payment.id, status, amount: formatMoney(payment.amount) })}>
                        {ar.branchBoxes.electronic[status]}
                      </QuietKey>
                    ))}
                  </Row>
                ) : null}
                {box.can_review_transfers && box.type === 'bank_transfer' ? <QuietKey onPress={() => router.push(`/cash-boxes/entries/${payment.id}`)}>{ar.branchBoxes.reviewTransfer}</QuietKey> : null}
              </Tile>
            ))}
          </Tile>
        );
      })}
    </Screen>
  );
}
