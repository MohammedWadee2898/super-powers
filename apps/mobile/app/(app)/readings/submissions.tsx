import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';

import { admin } from '@/api/adminEndpoints';
import type { ReadingSubmission } from '@/api/adminTypes';
import { appApi } from '@/api/appClient';
import { WritePanel } from '@/components/WritePanel';
import { useOnlineWrite } from '@/hooks/useOnlineWrite';
import { usePaged } from '@/hooks/usePaged';
import { ar } from '@/i18n/ar';
import { errorText } from '@/lib/errorText';
import { formatReading } from '@/readings/rules';
import { BodyText, ChoiceGroup, DangerKey, DataList, EmptyState, ListRow, LoadingState, ltr, Notice, PrimaryKey, Row, Screen, SecondaryKey, StatusPill, TextInputField, Tile } from '@/ui';

type Status = 'needs_review' | 'accepted' | 'rejected' | 'all';
type ReviewBody = { submissionId: number; name: string; reading: string; decision: 'accept' | 'reject'; note: string | null };

/**
 * M06: field readings the server held back for review, in the round whose
 * reading day came last (GET /reading-cycles/current, open to the same users
 * as this screen). Accepting or rejecting asks first; online only.
 */
export default function ReadingSubmissionsScreen() {
  const [status, setStatus] = useState<Status>('needs_review');
  const [notes, setNotes] = useState<Record<number, string>>({});
  const cycle = useQuery({ queryKey: ['reading-cycle-current'], queryFn: () => admin.currentCycle(appApi()), retry: false });
  const cycleId = cycle.data?.cycle?.id ?? null;
  const list = usePaged(['submissions', cycleId, status], (page) => admin.submissions(appApi(), cycleId as number, { status, page }), { enabled: cycleId !== null });
  const write = useOnlineWrite(({ submissionId, decision, note, operation_id }: ReviewBody & { operation_id: string }) => admin.reviewSubmission(appApi(), submissionId, { operation_id, decision, note }), {
    scope: 'reading-submissions',
    onDone: async () => {
      await list.query.refetch();
    },
  });

  const review = (item: ReadingSubmission, decision: 'accept' | 'reject') =>
    write.ask({ submissionId: item.id, name: item.full_name ?? `#${item.subscription_id}`, reading: formatReading(item.current_reading), decision, note: notes[item.id]?.trim() || null });

  return (
    <Screen title={ar.submissions.title} onBack={() => router.back()}>
      {cycle.isError ? <Notice tone="bad" title={errorText(cycle.error)} actionLabel={ar.common.retry} onAction={() => void cycle.refetch()} /> : null}
      {cycle.isSuccess && cycleId === null ? <Notice tone="info" title={ar.submissions.noCycle} /> : null}
      {cycle.data?.cycle ? <BodyText muted small>{ar.submissions.cycle(ltr(cycle.data.cycle.reading_date), cycle.data.cycle.needs_review)}</BodyText> : null}
      <WritePanel
        write={write}
        title={write.pending?.decision === 'reject' ? ar.submissions.confirmRejectTitle : ar.submissions.confirmAcceptTitle}
        description={write.pending ? ar.submissions.confirmBody(write.pending.name, ltr(write.pending.reading)) : null}
        confirmLabel={ar.submissions.confirm}
        danger={write.pending?.decision === 'reject'}
      />
      <ChoiceGroup label={ar.approval.status} options={(Object.keys(ar.submissions.statuses) as Status[]).map((value) => ({ value, label: ar.submissions.statuses[value] }))} value={status} onChange={setStatus} />
      {list.query.isError ? <Notice tone="bad" title={errorText(list.query.error)} actionLabel={ar.common.retry} onAction={() => void list.query.refetch()} /> : null}
      {cycle.isLoading || list.query.isLoading ? <LoadingState /> : null}
      <DataList
        data={list.rows}
        keyOf={(item) => item.id}
        empty={list.query.isSuccess ? <EmptyState label={ar.submissions.empty} /> : undefined}
        footer={list.hasMore ? <SecondaryKey onPress={list.loadMore}>{ar.common.more}</SecondaryKey> : undefined}
        render={({ item }) => {
          const reviewable = Boolean(list.first?.can_review) && item.status === 'needs_review' && write.phase === 'idle';
          return (
            <Tile>
              <ListRow
                title={item.full_name ?? `#${item.subscription_id}`}
                detail={ar.submissions.detail(item.reader ?? '—', ltr(formatReading(item.current_reading)), ltr(formatReading(item.previous_reading)))}
                trailing={<StatusPill label={item.status_label ?? ar.submissions.statuses[item.status]} tone={item.status === 'accepted' ? 'good' : item.status === 'rejected' ? 'bad' : 'warn'} />}
              />
              {item.message ? <Notice tone="warn" title={item.message} /> : null}
              {reviewable ? (
                <>
                  <TextInputField label={`${ar.submissions.note} — ${item.full_name ?? item.id}`} value={notes[item.id] ?? ''} onChangeText={(value) => setNotes((current) => ({ ...current, [item.id]: value }))} />
                  <Row>
                    <PrimaryKey onPress={() => review(item, 'accept')}>{ar.submissions.accept}</PrimaryKey>
                    <DangerKey onPress={() => review(item, 'reject')}>{ar.submissions.reject}</DangerKey>
                  </Row>
                </>
              ) : null}
            </Tile>
          );
        }}
      />
    </Screen>
  );
}
