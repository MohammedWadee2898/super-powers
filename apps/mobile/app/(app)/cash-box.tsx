import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import { appApi } from '@/api/appClient';
import { endpoints } from '@/api/endpoints';
import { ApiError } from '@/api/errors';
import { WritePanel } from '@/components/WritePanel';
import { useOnlineWrite } from '@/hooks/useOnlineWrite';
import { ar } from '@/i18n/ar';
import { localDateTime } from '@/lib/dates';
import { formatMoney } from '@/money/amounts';
import { hasScreen } from '@/screens/catalog';
import { useSessionStore } from '@/store/session';
import { BodyText, EmptyState, Figure, ListRow, LoadingState, ltr, Notice, PrimaryKey, Row, Screen, SecondaryKey, Section, Stack, StatusPill, TextInputField } from '@/ui';

type MyBoxAction = { kind: 'confirm'; boxId: number; label: string } | { kind: 'reply'; noteId: number; body: string };

/**
 * F19 and M08: the collector's cash boxes, their totals and payments; with
 * `cash_boxes.mine_actions`, confirming a received box and answering an audit
 * note, each only where the answer allows it and confirmed first.
 */
export default function CashBoxScreen() {
  const screens = useSessionStore((state) => state.me?.screens);
  const canAct = hasScreen(screens, 'cash_boxes.mine_actions');
  const query = useQuery({ queryKey: ['cash-boxes-mine'], queryFn: () => endpoints.myCashBoxes(appApi()) });
  const [replies, setReplies] = useState<Record<number, string>>({});
  const [saved, setSaved] = useState(false);
  const write = useOnlineWrite<MyBoxAction, unknown>(
    (action) =>
      action.kind === 'confirm'
        ? admin.confirmBox(appApi(), action.boxId, { operation_id: action.operation_id })
        : admin.replyToNote(appApi(), action.noteId, { operation_id: action.operation_id, body: action.body }),
    {
      scope: 'my-boxes',
      onDone: async () => {
        setSaved(true);
        setReplies({});
        await query.refetch();
      },
    },
  );
  const ask = (action: MyBoxAction) => {
    setSaved(false);
    write.ask(action);
  };
  const data = query.data;
  const idle = write.phase === 'idle';

  return (
    <Screen title={ar.cashBox.title} onBack={() => router.back()} scroll>
      <WritePanel
        write={write}
        title={write.pending?.kind === 'reply' ? ar.myBoxes.replyTitle : ar.myBoxes.confirmTitle}
        description={write.pending?.kind === 'confirm' ? ar.myBoxes.confirmBody(write.pending.label) : ar.myBoxes.replyBody}
        confirmLabel={ar.branchBoxes.confirm}
      />
      {saved ? <Notice tone="good" title={ar.myBoxes.saved} /> : null}
      {query.isError ? <Notice tone="bad" title={query.error instanceof ApiError ? query.error.message : ar.common.offline} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : null}
      {query.isLoading ? <LoadingState /> : null}
      {data && !data.started ? <Notice tone="info" title={ar.cashBox.notStarted} /> : null}
      {data && data.started && data.boxes.length === 0 ? <EmptyState label={ar.cashBox.empty} /> : null}
      {data?.boxes.map((box) => (
        <Section key={box.id} title={ar.cashBox.box(ar.cashBox.types[box.type] ?? box.type, ltr(box.number))}>
          <Row gap="wide">
            {Object.entries(box.totals ?? {}).map(([currency, total]) => (
              <Figure key={currency} label={currency} value={formatMoney(total)} tone="pay" />
            ))}
          </Row>
          {canAct && idle && box.can_confirm ? (
            <PrimaryKey onPress={() => ask({ kind: 'confirm', boxId: box.id, label: ar.cashBox.box(ar.cashBox.types[box.type] ?? box.type, ltr(box.number)) })}>{ar.myBoxes.confirm}</PrimaryKey>
          ) : null}
          <BodyText muted small>{ar.cashBox.payments(box.payments?.length ?? 0)}</BodyText>
          {(box.payments ?? []).map((payment) => (
            <ListRow
              key={payment.id}
              title={payment.subscription?.full_name ?? (payment.voucher_number ? ltr(payment.voucher_number) : `#${payment.id}`)}
              detail={ltr(localDateTime(payment.occurred_at))}
              trailing={
                <Stack gap="tight" align="end">
                  <BodyText>{`${ltr(formatMoney(payment.amount))} ${payment.currency}`}</BodyText>
                  {payment.is_late ? <StatusPill label={ar.cashBox.late} tone="warn" /> : null}
                </Stack>
              }
            />
          ))}
        </Section>
      ))}
      {data && data.debts.length > 0 ? (
        <Section title={ar.cashBox.debts}>
          {data.debts.map((debt) => (
            <Figure key={debt.id} label={debt.currency} value={formatMoney(debt.remaining)} tone="owe" />
          ))}
        </Section>
      ) : null}
      {data && data.notes.length > 0 ? (
        <Section title={ar.cashBox.notes}>
          {data.notes.map((note) => (
            <Stack key={note.id}>
              <BodyText>{note.body}</BodyText>
              {canAct && idle && note.can_reply ? (
                <>
                  <TextInputField label={ar.myBoxes.replyLabel} value={replies[note.id] ?? ''} onChangeText={(value) => setReplies((current) => ({ ...current, [note.id]: value }))} multiline />
                  <SecondaryKey onPress={() => ask({ kind: 'reply', noteId: note.id, body: (replies[note.id] ?? '').trim() })} isDisabled={(replies[note.id] ?? '').trim() === ''}>
                    {ar.myBoxes.send}
                  </SecondaryKey>
                </>
              ) : null}
            </Stack>
          ))}
        </Section>
      ) : null}
    </Screen>
  );
}
