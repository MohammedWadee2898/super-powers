import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import type { MeterReadingRow, ReadingSheetStatus } from '@/api/adminTypes';
import { appApi } from '@/api/appClient';
import { WritePanel } from '@/components/WritePanel';
import { useDebounced } from '@/hooks/useDebounced';
import { useOnlineWrite } from '@/hooks/useOnlineWrite';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { approvalOfSelected, canSelectReading } from '@/readings/approval';
import { formatReading } from '@/readings/rules';
import { BodyText, CheckBox, ChoiceGroup, DataList, EmptyState, ListRow, LoadingState, ltr, Notice, PrimaryKey, Row, Screen, SearchInput, SecondaryKey, StatusPill, Tile } from '@/ui';

const STATUSES: ReadingSheetStatus[] = ['pending', 'unusual', 'missing', 'approved', 'all'];

type ApproveBody = { all: boolean; week?: string; reading_ids?: number[]; confirm_unusual?: boolean; search?: string | null };

/**
 * M05: the week's reading sheet (GET /meter-readings), approving the ticked
 * readings or all pending ones of the very list shown (same search). Online only.
 */
export default function ReadingApprovalScreen() {
  const [status, setStatus] = useState<ReadingSheetStatus>('pending');
  const [search, setSearch] = useState('');
  const term = useDebounced(search.trim(), 300);
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [confirmUnusual, setConfirmUnusual] = useState(false);
  const [done, setDone] = useState<string | null>(null);

  const sheet = usePaged(['meter-readings', status, term], (page, signal) => admin.meterReadings(appApi(), { status, search: term || undefined, page }, signal));
  const write = useOnlineWrite((body: ApproveBody & { operation_id: string }) => admin.approveReadings(appApi(), body), {
    scope: 'readings-approval',
    onDone: async (result) => {
      setDone(ar.approval.done(result.approved, result.held_back));
      setSelected(new Set());
      setConfirmUnusual(false);
      await sheet.query.refetch();
    },
  });

  const first = sheet.first;
  const canApprove = Boolean(first?.abilities.approve);
  const selection = approvalOfSelected(sheet.rows, selected, confirmUnusual);

  function toggle(row: MeterReadingRow, checked: boolean) {
    setDone(null);
    setSelected((current) => {
      const next = new Set(current);
      if (checked) {
        next.add(row.subscription_id);
      } else {
        next.delete(row.subscription_id);
      }
      return next;
    });
  }

  const asked = write.pending;
  const confirmText = asked?.all ? ar.approval.confirmAll(asked.search ?? '') : ar.approval.confirmSelected(asked?.reading_ids?.length ?? 0, selection.unusual);

  return (
    <Screen
      title={ar.approval.title}
      onBack={() => router.back()}
      footer={
        canApprove && write.phase === 'idle' ? (
          <>
            <PrimaryKey onPress={() => write.ask({ all: false, reading_ids: selection.readingIds, confirm_unusual: selection.unusual > 0 ? true : undefined })} isDisabled={selection.blocked}>
              {ar.approval.approveSelected(selection.readingIds.length)}
            </PrimaryKey>
            {status === 'pending' && first && first.summary.pending > 0 ? (
              <SecondaryKey onPress={() => write.ask({ all: true, week: first.week_start, search: term || null })}>{ar.approval.approveAll}</SecondaryKey>
            ) : null}
          </>
        ) : null
      }
    >
      <WritePanel write={write} title={asked?.all ? ar.approval.confirmAllTitle : ar.approval.confirmSelectedTitle} description={confirmText} confirmLabel={ar.approval.confirm} />
      {done ? <Notice tone="good" title={done} /> : null}
      {first ? <BodyText muted small>{ar.approval.week(ltr(first.week_start))}</BodyText> : null}
      {first && !canApprove ? <BodyText muted small>{ar.approval.noAbility}</BodyText> : null}
      <ChoiceGroup
        label={ar.approval.status}
        options={STATUSES.map((value) => ({ value, label: value === 'all' || !first ? ar.approval.statuses[value] : `${ar.approval.statuses[value]} (${first.summary[value]})` }))}
        value={status}
        onChange={(value) => {
          setStatus(value);
          setSelected(new Set());
        }}
      />
      <SearchInput label={ar.approval.search} value={search} onChange={setSearch} />
      {selection.unusual > 0 ? <CheckBox label={ar.approval.confirmUnusual} checked={confirmUnusual} onChange={setConfirmUnusual} /> : null}
      {sheet.query.isError ? <Notice tone="bad" title={errorText(sheet.query.error)} actionLabel={ar.common.retry} onAction={() => void sheet.query.refetch()} /> : null}
      {sheet.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={sheet.rows}
        keyOf={(row) => row.subscription_id}
        empty={sheet.query.isSuccess ? <EmptyState label={ar.approval.empty} /> : undefined}
        footer={sheet.hasMore ? <SecondaryKey onPress={sheet.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item: row }) => (
          <Tile>
            <ListRow
              title={row.full_name}
              detail={`${ltr(row.account_number)}${row.meter_box_number ? ` · ${ltr(row.meter_box_number)}` : ''}\n${ar.approval.reading(ltr(formatReading(row.previous_reading)), ltr(formatReading(row.current_reading)), ltr(formatReading(row.consumption)))}`}
            />
            <Row>
              {row.status ? <StatusPill label={ar.approval.statuses[row.status]} tone={row.status === 'approved' ? 'good' : 'warn'} /> : <StatusPill label={ar.approval.statuses.missing} />}
              {row.unusual_consumption ? <StatusPill label={ar.approval.unusual} tone="bad" /> : null}
            </Row>
            {canApprove && canSelectReading(row) && write.phase === 'idle' ? <CheckBox label={ar.approval.pick(row.full_name)} checked={selected.has(row.subscription_id)} onChange={(checked) => toggle(row, checked)} /> : null}
          </Tile>
        )}
      />
    </Screen>
  );
}
