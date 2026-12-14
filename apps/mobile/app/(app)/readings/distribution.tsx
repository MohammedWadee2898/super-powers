import { useQuery } from '@tanstack/react-query';
import { router } from 'expo-router';
import { useState } from 'react';
import { FlatList, View } from 'react-native';

import { appApi } from '@/api/appClient';
import { endpoints } from '@/api/endpoints';
import { ApiError } from '@/api/errors';
import type { Distribution } from '@/api/types';
import { ar } from '@/i18n/ar';
import { newOperationId } from '@/lib/ids';
import { BodyText, CheckBox, ChoiceGroup, EmptyState, LoadingState, Notice, PrimaryKey, Screen, SecondaryKey, Section, StatusPill } from '@/ui';

type Box = Distribution['boxes'][number];

function columnLabel(column: string, readers: Distribution['readers']): string {
  if (column === 'available') {
    return ar.distribution.available;
  }
  if (column === 'paper') {
    return ar.distribution.paper;
  }
  const id = Number(column.replace('reader:', ''));
  return readers.find((reader) => reader.id === id)?.name ?? column;
}

/**
 * F08: move boxes between readers and approve the round. Boxes a reader has
 * already downloaded are moved only after a second, explicit confirmation,
 * sent with a new operation_id.
 */
export default function ReadingDistributionScreen() {
  const query = useQuery({ queryKey: ['reading-distribution'], queryFn: () => endpoints.distribution(appApi()) });
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [target, setTarget] = useState<string>('available');
  const [confirmIds, setConfirmIds] = useState<number[]>([]);
  const [result, setResult] = useState<{ tone: 'good' | 'bad' | 'warn'; text: string; detail?: string } | null>(null);
  const [busy, setBusy] = useState(false);

  const data = query.data;
  if (!data) {
    return (
      <Screen title={ar.distribution.title} onBack={() => router.back()}>
        {query.isError ? <Notice tone="bad" title={query.error instanceof ApiError ? query.error.message : ar.common.offline} actionLabel={ar.common.retry} onAction={() => void query.refetch()} /> : <LoadingState />}
      </Screen>
    );
  }
  const cycle = data.cycle;
  const canManage = Boolean(data.abilities?.manage) && cycle !== null && !cycle.closed;

  async function move(boxIds: number[], confirmDownloaded: boolean) {
    if (!cycle) {
      return;
    }
    setBusy(true);
    setResult(null);
    try {
      const versions = Object.fromEntries((data?.boxes ?? []).filter((box) => boxIds.includes(box.id)).map((box) => [String(box.id), box.version]));
      const response = await endpoints.assignBoxes(appApi(), cycle.id, {
        operation_id: newOperationId(),
        box_ids: boxIds,
        target: target === 'available' ? 'available' : 'mobile',
        user_id: target === 'available' ? null : Number(target),
        versions,
        confirm_downloaded: confirmDownloaded,
      });
      setConfirmIds(response.confirmation_box_ids);
      setResult({
        tone: response.conflicts.length > 0 ? 'warn' : 'good',
        text: ar.distribution.moved(response.moved),
        detail: response.conflicts.map((conflict) => `${conflict.label}: ${conflict.reason}`).join('\n') || undefined,
      });
      setSelected(new Set());
      await query.refetch();
    } catch (caught) {
      setResult({ tone: 'bad', text: caught instanceof ApiError ? caught.message : ar.common.offline });
    } finally {
      setBusy(false);
    }
  }

  async function approve() {
    if (!cycle) {
      return;
    }
    setBusy(true);
    try {
      const response = await endpoints.approveDistribution(appApi(), cycle.id, { operation_id: newOperationId() });
      setResult({ tone: 'good', text: ar.distribution.approved(response.approved) });
      await query.refetch();
    } catch (caught) {
      setResult({ tone: 'bad', text: caught instanceof ApiError ? caught.message : ar.common.offline });
    } finally {
      setBusy(false);
    }
  }

  const toggle = (box: Box, checked: boolean) =>
    setSelected((current) => {
      const next = new Set(current);
      if (checked) {
        next.add(box.id);
      } else {
        next.delete(box.id);
      }
      return next;
    });

  const targets = [{ value: 'available', label: ar.distribution.available }, ...data.readers.map((reader) => ({ value: String(reader.id), label: reader.name }))];

  return (
    <Screen
      title={ar.distribution.title}
      onBack={() => router.back()}
      footer={
        canManage ? (
          <>
            <PrimaryKey onPress={() => void move([...selected], false)} isDisabled={busy || selected.size === 0}>
              {ar.distribution.move(selected.size)}
            </PrimaryKey>
            {data.abilities?.approve ? (
              <SecondaryKey onPress={() => void approve()} isDisabled={busy}>
                {ar.distribution.approve}
              </SecondaryKey>
            ) : null}
          </>
        ) : null
      }
    >
      {!cycle ? <Notice tone="info" title={ar.distribution.noCycle} /> : null}
      {cycle?.closed ? <Notice tone="info" title={ar.distribution.closed} /> : null}
      {result ? <Notice tone={result.tone} title={result.text} description={result.detail} /> : null}
      {confirmIds.length > 0 ? (
        <Notice
          tone="warn"
          title={ar.distribution.confirmDownloadedTitle}
          description={ar.distribution.confirmDownloaded(confirmIds.length)}
          actionLabel={ar.distribution.confirmMove}
          onAction={() => void move(confirmIds, true)}
        />
      ) : null}
      {canManage ? (
        <Section title={ar.distribution.target}>
          <ChoiceGroup label={ar.distribution.target} options={targets} value={target} onChange={setTarget} isDisabled={busy} />
        </Section>
      ) : null}
      <FlatList
        data={data.boxes}
        keyExtractor={(box) => String(box.id)}
        contentContainerClassName="gap-3 pb-6"
        ListEmptyComponent={<EmptyState label={ar.distribution.noCycle} />}
        renderItem={({ item: box }) => (
          <View className="gap-1 rounded-2xl bg-surface px-4 py-3">
            {canManage ? (
              <CheckBox label={box.name ? `${box.number} · ${box.name}` : box.number} checked={selected.has(box.id)} onChange={(checked) => toggle(box, checked)} isDisabled={busy} />
            ) : (
              <BodyText>{box.name ? `${box.number} · ${box.name}` : box.number}</BodyText>
            )}
            <View className="flex-row flex-wrap items-center gap-2">
              <StatusPill label={columnLabel(box.column, data.readers)} tone={box.column === 'available' ? 'neutral' : 'info'} />
              <BodyText muted small>{`${box.sub_area_name} · ${ar.distribution.subscribers(box.subscribers)}`}</BodyText>
            </View>
          </View>
        )}
      />
    </Screen>
  );
}
