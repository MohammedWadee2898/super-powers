import { useQueryClient } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';
import { FlatList, View } from 'react-native';

import { appApi, endSession } from '@/api/appClient';
import { openDatabase } from '@/db/database';
import { localKeys, useQueue, useRoster } from '@/hooks/field';
import { ar } from '@/i18n/ar';
import { deleteRefusedReading, reenterReading, reentryRefusal, type QueuedReading } from '@/readings/queue';
import { formatReading, readingsCount } from '@/readings/rules';
import { useSessionStore } from '@/store/session';
import { reportSummary, uploadReadings } from '@/sync/readingUploader';
import { BodyText, CheckBox, DangerKey, EmptyState, ListRow, ltr, Notice, PrimaryKey, QuietKey, Screen, SecondaryKey, Section, StatusPill } from '@/ui';

const STATE = {
  ready: { label: ar.queue.stateReady, tone: 'neutral' },
  uncertain: { label: ar.queue.stateUncertain, tone: 'warn' },
  error: { label: ar.queue.stateError, tone: 'bad' },
} as const;

/**
 * F06: the readings saved on the phone. Nothing is sent on its own: the reader
 * picks readings, confirms, and only then are they sent.
 */
export default function ReadingQueueScreen() {
  const queue = useQueue().data ?? [];
  const { roster } = useRoster();
  const queryClient = useQueryClient();
  const deviceId = useSessionStore((state) => state.deviceId);
  const [excluded, setExcluded] = useState<Set<string>>(new Set());
  const [confirming, setConfirming] = useState(false);
  const [uploading, setUploading] = useState(false);
  const [report, setReport] = useState<{ text: string; warning: boolean } | null>(null);
  const [message, setMessage] = useState<string | null>(null);
  const [deleting, setDeleting] = useState<string | null>(null);

  const selected = queue.filter((reading) => !excluded.has(reading.operation_id));

  async function refresh() {
    await queryClient.invalidateQueries({ queryKey: localKeys.queue });
    await queryClient.invalidateQueries({ queryKey: localKeys.roster });
  }

  async function upload() {
    setConfirming(false);
    setUploading(true);
    useSessionStore.getState().setBusy(true);
    try {
      const result = await uploadReadings({ db: await openDatabase(), api: appApi(), readings: selected, deviceId });
      setReport({ text: reportSummary(result), warning: result.failed > 0 || result.held > 0 || result.message !== null });
      if (result.upgrade) {
        useSessionStore.getState().requireUpgrade(result.upgrade.message, result.upgrade.update);
      } else if (result.signedOut) {
        await endSession(result.message);
      }
    } finally {
      useSessionStore.getState().setBusy(false);
      setUploading(false);
      await refresh();
    }
  }

  async function reenter(reading: QueuedReading) {
    const refusal = reentryRefusal(reading, roster, uploading);
    if (refusal) {
      setMessage(refusal);
      return;
    }
    await reenterReading(await openDatabase(), reading);
    await refresh();
    router.push(`/readings/box/${roster?.subscribers.find((item) => item.id === reading.subscription_id)?.meter_box_id}`);
  }

  async function remove(reading: QueuedReading) {
    setDeleting(null);
    await deleteRefusedReading(await openDatabase(), reading.operation_id);
    await refresh();
  }

  function toggle(reading: QueuedReading, checked: boolean) {
    setExcluded((current) => {
      const next = new Set(current);
      if (checked) {
        next.delete(reading.operation_id);
      } else {
        next.add(reading.operation_id);
      }
      return next;
    });
  }

  return (
    <Screen
      title={ar.queue.title}
      onBack={() => router.back()}
      footer={
        queue.length > 0 && !confirming ? (
          <PrimaryKey onPress={() => setConfirming(true)} isDisabled={selected.length === 0 || uploading}>
            {uploading ? ar.queue.uploading : ar.queue.upload(selected.length)}
          </PrimaryKey>
        ) : null
      }
    >
      <BodyText muted small>
        {ar.queue.noAutoUpload}
      </BodyText>
      {report ? <Notice tone={report.warning ? 'warn' : 'good'} title={ar.queue.reportTitle} description={report.text} /> : null}
      {message ? <Notice tone="warn" title={message} /> : null}
      {confirming ? (
        <Section title={ar.queue.confirmTitle}>
          <BodyText>{ar.queue.confirmBody(readingsCount(selected.length))}</BodyText>
          <PrimaryKey onPress={() => void upload()}>{ar.queue.confirm}</PrimaryKey>
          <SecondaryKey onPress={() => setConfirming(false)}>{ar.common.cancel}</SecondaryKey>
        </Section>
      ) : null}
      <FlatList
        data={queue}
        keyExtractor={(reading) => reading.operation_id}
        contentContainerClassName="gap-3 pb-6"
        ListEmptyComponent={<EmptyState label={ar.queue.empty} />}
        renderItem={({ item: reading }) => (
          <View className="gap-2 rounded-2xl bg-surface px-4 py-3">
            <ListRow
              title={reading.review?.full_name ?? `#${reading.subscription_id}`}
              detail={ar.queue.reading(ltr(formatReading(reading.current_reading)), ltr(formatReading(reading.review?.previous_reading)))}
              trailing={<StatusPill label={STATE[reading.state].label} tone={STATE[reading.state].tone} />}
            />
            {reading.state === 'error' && reading.sync_error ? <Notice tone="bad" title={reading.sync_error} /> : null}
            <CheckBox
              label={ar.queue.include(reading.review?.full_name ?? `#${reading.subscription_id}`)}
              checked={!excluded.has(reading.operation_id)}
              onChange={(checked) => toggle(reading, checked)}
              isDisabled={uploading}
            />
            {reading.state !== 'uncertain' && !uploading ? <QuietKey onPress={() => void reenter(reading)}>{ar.queue.reenter}</QuietKey> : null}
            {reading.state === 'error' ? (
              deleting === reading.operation_id ? (
                <DangerKey onPress={() => void remove(reading)}>{ar.queue.confirmDelete}</DangerKey>
              ) : (
                <QuietKey onPress={() => setDeleting(reading.operation_id)}>{ar.queue.delete}</QuietKey>
              )
            ) : null}
          </View>
        )}
      />
    </Screen>
  );
}
