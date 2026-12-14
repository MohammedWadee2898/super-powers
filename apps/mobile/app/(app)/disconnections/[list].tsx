import { router, useLocalSearchParams } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import type { BulkResult, DisconnectionItem } from '@/api/adminTypes';
import { appApi } from '@/api/appClient';
import { WritePanel } from '@/components/WritePanel';
import { canActOn, disconnectionFees } from '@/disconnections/fees';
import { useOnlineWrite } from '@/hooks/useOnlineWrite';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { formatMoney, latinDigits } from '@/money/amounts';
import { BodyText, CheckBox, ChoiceGroup, DangerKey, DataList, EmptyState, ListRow, LoadingState, ltr, Notice, PrimaryKey, Row, Screen, SecondaryKey, StatusPill, TextInputField, Tile } from '@/ui';

type ListAction = { kind: 'warn'; ids: number[]; body: string } | { kind: 'execute'; ids: number[]; fees: Record<string, string>; total: string };
type Timing = 'all' | 'overdue' | 'today' | 'upcoming';

/**
 * M16: one disconnection list. Only warning (SMS) and confirming a
 * disconnection, each for the ticked subscribers, confirmed first and online
 * only; editing the list stays on the website.
 */
export default function DisconnectionListScreen() {
  const { list } = useLocalSearchParams<{ list: string }>();
  const listId = Number(list);
  const [status, setStatus] = useState<'scheduled' | 'disconnected' | 'removed'>('scheduled');
  const [timing, setTiming] = useState<Timing>('all');
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [message, setMessage] = useState<string | null>(null);
  const [fee, setFee] = useState<string | null>(null);
  const [result, setResult] = useState<BulkResult | null>(null);

  const items = usePaged(['disconnection-list', listId, status, timing], (page) => admin.disconnectionList(appApi(), listId, { status, timing: timing === 'all' ? undefined : timing, page }));
  const write = useOnlineWrite<ListAction, BulkResult>(
    (action) =>
      action.kind === 'warn'
        ? admin.warnDisconnections(appApi(), listId, { operation_id: action.operation_id, ids: action.ids, channel: 'sms', body: action.body })
        : admin.confirmDisconnections(appApi(), listId, { operation_id: action.operation_id, ids: action.ids, fees: action.fees, confirmed: true }),
    {
      scope: `disconnection:${listId}`,
      onDone: async (outcome) => {
        setResult(outcome);
        setSelected(new Set());
        await items.query.refetch();
      },
    },
  );

  const first = items.first;
  const abilities = first?.abilities ?? {};
  const idle = write.phase === 'idle';
  const canPick = (abilities.warn || abilities.execute) && idle;
  const body = message ?? first?.default_warning ?? '';
  const fees = first ? disconnectionFees(items.rows, selected, abilities.change_fee ? fee : null, first.usual_fee) : null;
  const ids = items.rows.filter((item) => selected.has(item.id) && canActOn(item)).map((item) => item.id);

  function toggle(item: DisconnectionItem, checked: boolean) {
    setResult(null);
    setSelected((current) => {
      const next = new Set(current);
      if (checked) {
        next.add(item.id);
      } else {
        next.delete(item.id);
      }
      return next;
    });
  }

  const pending = write.pending;
  return (
    <Screen
      title={first?.list.title ?? ar.disconnections.title}
      onBack={() => router.back()}
      footer={
        canPick && ids.length > 0 ? (
          <>
            {abilities.warn && first?.sms_available ? (
              <PrimaryKey onPress={() => write.ask({ kind: 'warn', ids, body: body.trim() })} isDisabled={body.trim() === ''}>
                {ar.disconnections.warn(ids.length)}
              </PrimaryKey>
            ) : null}
            {abilities.execute ? (
              <DangerKey onPress={() => fees && write.ask({ kind: 'execute', ids, fees: fees.fees, total: fees.total })} isDisabled={fees === null}>
                {ar.disconnections.execute(ids.length)}
              </DangerKey>
            ) : null}
          </>
        ) : null
      }
    >
      <WritePanel
        write={write}
        title={pending?.kind === 'execute' ? ar.disconnections.executeTitle : ar.disconnections.warnTitle}
        description={pending?.kind === 'execute' ? ar.disconnections.executeBody(pending.ids.length, ltr(formatMoney(pending.total))) : ar.disconnections.warnBody(pending?.ids.length ?? 0)}
        confirmLabel={ar.disconnections.confirm}
        danger={pending?.kind === 'execute'}
      />
      {result ? (
        <Notice tone={result.failed.length > 0 ? 'warn' : 'good'} title={ar.disconnections.result(result.succeeded)} description={result.failed.map((failure) => ar.disconnections.failed(failure.name, failure.reason)).join('\n') || null} />
      ) : null}
      {first && !abilities.warn && !abilities.execute ? <BodyText muted small>{ar.disconnections.readOnly}</BodyText> : null}
      {first && abilities.warn && !first.sms_available ? <Notice tone="info" title={ar.disconnections.noSms} /> : null}
      <ChoiceGroup label={ar.disconnections.status} options={(['scheduled', 'disconnected', 'removed'] as const).map((value) => ({ value, label: ar.disconnections.statuses[value] }))} value={status} onChange={setStatus} />
      <ChoiceGroup<Timing> label={ar.disconnections.timing} options={(['all', 'overdue', 'today', 'upcoming'] as const).map((value) => ({ value, label: ar.disconnections.timings[value] }))} value={timing} onChange={setTiming} />
      {canPick && ids.length > 0 && abilities.warn && first?.sms_available ? (
        <>
          <TextInputField label={ar.disconnections.message} value={body} onChangeText={setMessage} multiline />
          <BodyText muted small>{ar.disconnections.placeholders}</BodyText>
        </>
      ) : null}
      {canPick && ids.length > 0 && abilities.execute ? (
        abilities.change_fee ? (
          <TextInputField label={ar.disconnections.fee} value={fee ?? first?.usual_fee ?? ''} onChangeText={(value) => setFee(latinDigits(value))} keyboardType="decimal-pad" ltr error={fees === null ? ar.disconnections.invalidFee : null} />
        ) : (
          <BodyText muted small>{ar.disconnections.feeFixed(ltr(formatMoney(first?.usual_fee)))}</BodyText>
        )
      ) : null}
      {items.query.isError ? <Notice tone="bad" title={errorText(items.query.error)} actionLabel={ar.common.retry} onAction={() => void items.query.refetch()} /> : null}
      {items.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={items.rows}
        keyOf={(item) => item.id}
        empty={items.query.isSuccess ? <EmptyState label={ar.disconnections.empty} /> : undefined}
        footer={items.hasMore ? <SecondaryKey onPress={items.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item }) => (
          <Tile>
            <ListRow title={item.name} detail={ar.disconnections.item(ltr(item.account_number), ltr(item.scheduled_for), item.reason_label)} trailing={<StatusPill label={item.status_label} tone={item.status === 'disconnected' ? 'bad' : 'neutral'} />} />
            <Row>
              <BodyText small>{ar.disconnections.balance(ltr(formatMoney(item.balance)))}</BodyText>
              {item.is_paid ? <StatusPill label={ar.disconnections.paid} tone="good" /> : null}
              {item.is_overdue ? <StatusPill label={ar.disconnections.overdue} tone="bad" /> : null}
              {item.warnings_count > 0 ? <StatusPill label={ar.disconnections.warnings(item.warnings_count)} tone="warn" /> : null}
            </Row>
            {canPick && canActOn(item) ? <CheckBox label={ar.disconnections.pick(item.name)} checked={selected.has(item.id)} onChange={(checked) => toggle(item, checked)} /> : null}
          </Tile>
        )}
      />
    </Screen>
  );
}
