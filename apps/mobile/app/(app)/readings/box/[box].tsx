import { useQueryClient } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';
import { FlatList, View } from 'react-native';

import { trustedNow } from '@/clock/trustedClock';
import { openDatabase } from '@/db/database';
import { localKeys, useQueue, useRoster, useUserId } from '@/hooks/field';
import { useOneAtATime } from '@/hooks/useOneAtATime';
import { ar } from '@/i18n/ar';
import { latinDigits } from '@/money/amounts';
import { loadDrafts, saveDraft, saveReadings } from '@/readings/queue';
import { readingEntryIsOpen, type RosterSubscriber } from '@/readings/roster';
import { acceptsReadingInput, formatReading, readingIsReady, readingVerdict, readingsCount } from '@/readings/rules';
import { ltr, ListRow, Notice, PrimaryKey, Screen, StatusPill, TextInputField } from '@/ui';

/** How long a typed value waits before it is kept as a draft (Flutter: 400 ms). */
const DRAFT_DELAY_MS = 400;

const STATUS_LABEL = { pending: ar.readings.statusPending, approved: ar.readings.statusApproved, needs_review: ar.readings.statusNeedsReview } as const;

/** F05, one box: type each subscriber's reading; ready ones are saved to the queue on the phone. */
export default function ReadingBoxScreen() {
  const { box } = useLocalSearchParams<{ box: string }>();
  const { roster } = useRoster();
  const queue = useQueue().data ?? [];
  const userId = useUserId();
  const queryClient = useQueryClient();
  const [drafts, setDrafts] = useState<Record<number, string>>({});
  const [saved, setSaved] = useState<string | null>(null);
  const unsaved = useRef(new Set<number>());

  const weekStart = roster?.week_start ?? null;
  const subscribers = (roster?.subscribers ?? []).filter((subscriber) => String(subscriber.meter_box_id) === box);
  const entryOpen = roster ? readingEntryIsOpen(roster, trustedNow()) : false;

  useEffect(() => {
    if (!weekStart || userId === null) {
      return;
    }
    void openDatabase()
      .then((db) => loadDrafts(db, userId, weekStart))
      .then(setDrafts);
  }, [weekStart, userId]);

  // Drafts are kept a moment after typing stops, and when the screen closes.
  const latestDrafts = useRef(drafts);
  useEffect(() => {
    latestDrafts.current = drafts;
  });
  const flushDrafts = useCallback(() => {
    if (!weekStart || userId === null || unsaved.current.size === 0) {
      return;
    }
    const ids = [...unsaved.current];
    unsaved.current.clear();
    const values = latestDrafts.current;
    void openDatabase().then(async (db) => {
      for (const id of ids) {
        await saveDraft(db, userId, id, weekStart, values[id] ?? '');
      }
    });
  }, [weekStart, userId]);
  useEffect(() => {
    const timer = setTimeout(flushDrafts, DRAFT_DELAY_MS);
    return () => clearTimeout(timer);
  }, [drafts, flushDrafts]);
  useEffect(() => flushDrafts, [flushDrafts]);

  const queuedFor = (subscriber: RosterSubscriber) => queue.find((reading) => reading.subscription_id === subscriber.id && reading.week_start === weekStart);
  const editable = (subscriber: RosterSubscriber) => entryOpen && subscriber.reading_status === null && !queuedFor(subscriber);
  const ready = subscribers.filter((subscriber) => editable(subscriber) && readingIsReady(drafts[subscriber.id] ?? '', subscriber.previous_reading));

  function type(subscriber: RosterSubscriber, value: string) {
    const input = latinDigits(value);
    if (!acceptsReadingInput(input)) {
      return;
    }
    unsaved.current.add(subscriber.id);
    setSaved(null);
    setDrafts((current) => ({ ...current, [subscriber.id]: input }));
  }

  /** A second tap while saving would queue the same readings twice. */
  const oneAtATime = useOneAtATime();

  function saveReady() {
    return oneAtATime.run(async () => {
      if (weekStart && userId !== null && ready.length > 0) {
        await saveReadyOnce(weekStart, userId);
      }
    });
  }

  async function saveReadyOnce(weekStart: string, userId: number) {
    unsaved.current.clear();
    await saveReadings(await openDatabase(), {
      userId,
      weekStart,
      capturedAt: trustedNow(),
      readings: ready.map((subscriber) => ({ subscriber, value: drafts[subscriber.id] })),
    });
    setDrafts((current) => {
      const next = { ...current };
      for (const subscriber of ready) {
        delete next[subscriber.id];
      }
      return next;
    });
    setSaved(ar.readings.saved(readingsCount(ready.length)));
    await queryClient.invalidateQueries({ queryKey: localKeys.queue });
  }

  const first = subscribers[0];
  return (
    <Screen
      title={first ? first.meter_box_number : ar.readings.title}
      onBack={() => router.back()}
      footer={
        entryOpen ? (
          <PrimaryKey onPress={() => void saveReady()} isDisabled={ready.length === 0}>
            {ar.readings.saveReady(ready.length)}
          </PrimaryKey>
        ) : null
      }
    >
      {!entryOpen ? <Notice tone="warn" title={ar.readings.closed} /> : null}
      {saved ? <Notice tone="good" title={saved} /> : null}
      <FlatList
        data={subscribers}
        keyExtractor={(subscriber) => String(subscriber.id)}
        contentContainerClassName="gap-3 pb-6"
        keyboardShouldPersistTaps="handled"
        renderItem={({ item: subscriber }) => {
          const queued = queuedFor(subscriber);
          const detail = `${ltr(subscriber.account_number)} · ${ar.readings.previous(ltr(formatReading(subscriber.previous_reading)))}`;
          if (!editable(subscriber)) {
            const label = queued ? ar.readings.queued : subscriber.reading_status ? STATUS_LABEL[subscriber.reading_status] : ar.readings.closed;
            const value = queued?.current_reading ?? subscriber.current_reading;
            return (
              <ListRow
                title={subscriber.full_name}
                detail={value ? `${detail} · ${ltr(formatReading(value))}` : detail}
                trailing={<StatusPill label={label} tone={queued || subscriber.reading_status ? 'good' : 'neutral'} />}
              />
            );
          }
          const input = drafts[subscriber.id] ?? '';
          const verdict = readingVerdict(input, subscriber.previous_reading, subscriber.recent_readings);
          return (
            <View className="gap-2 rounded-2xl bg-surface px-4 py-3">
              <ListRow title={subscriber.full_name} detail={detail} />
              <TextInputField
                label={`${ar.readings.current} — ${subscriber.full_name}`}
                value={input}
                onChangeText={(value) => type(subscriber, value)}
                keyboardType="decimal-pad"
                ltr
                error={verdict?.tone === 'bad' ? verdict.text : null}
                description={verdict && verdict.tone !== 'bad' ? verdict.text : null}
              />
            </View>
          );
        }}
      />
    </Screen>
  );
}
