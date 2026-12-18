import { useQueryClient } from '@tanstack/react-query';
import { router, useLocalSearchParams } from 'expo-router';
import { useCallback, useEffect, useRef, useState } from 'react';

import { trustedNow } from '@/clock/trustedClock';
import { openDatabase } from '@/db/database';
import { localKeys, useQueue, useRoster, useUserId } from '@/hooks/field';
import { useOneAtATime } from '@/hooks/useOneAtATime';
import { ar } from '@/i18n/ar';
import { latinDigits } from '@/money/amounts';
import { neighbourOpen, resolvePosition } from '@/readings/navigation';
import { loadDrafts, saveDraft, saveReadings } from '@/readings/queue';
import { readingEntryIsOpen, type RosterSubscriber } from '@/readings/roster';
import { acceptsReadingInput, formatReading, readingIsReady, readingVerdict, readingsCount } from '@/readings/rules';
import { DataList, type DotState, ListRow, ltr, Notice, PrimaryKey, ProgressDots, QuietKey, ReadingCard, Row, Screen, StatusPill } from '@/ui';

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

  const [index, setIndex] = useState<number | null>(null);
  // The card starts on the first subscriber still to be read, and never rests on one already read or queued.
  const openFlags = subscribers.map((subscriber) => editable(subscriber));
  const position = resolvePosition(openFlags, index ?? Math.max(0, openFlags.indexOf(true)));
  const previousOpen = neighbourOpen(openFlags, position, -1);
  const nextOpen = neighbourOpen(openFlags, position, 1);
  const current = subscribers[position];
  const dotState = (subscriber: RosterSubscriber): DotState => {
    if (subscriber.id === current?.id && editable(subscriber)) {
      return 'current';
    }
    if (!editable(subscriber)) {
      return 'done';
    }
    return readingIsReady(drafts[subscriber.id] ?? '', subscriber.previous_reading) ? 'ready' : 'empty';
  };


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
      {entryOpen && subscribers.length > 0 && !openFlags.includes(true) ? <Notice tone="info" title={ar.readings.noneOpen} /> : null}
      {current && editable(current) ? (
        <ReadingCard
          title={current.full_name}
          detail={`${ltr(current.account_number)}${current.meter_box_location ? ` · ${current.meter_box_location}` : ''}`}
          previous={{ label: ar.readings.previousLabel, value: ltr(formatReading(current.previous_reading)) }}
          inputLabel={`${ar.readings.current} — ${current.full_name}`}
          value={drafts[current.id] ?? ''}
          onChangeText={(value) => type(current, value)}
          verdict={readingVerdict(drafts[current.id] ?? '', current.previous_reading, current.recent_readings)}
          footer={
            <Row spread>
              <QuietKey onPress={() => setIndex(previousOpen)} isDisabled={previousOpen === null}>
                {ar.readings.previousOne}
              </QuietKey>
              <QuietKey onPress={() => setIndex(nextOpen)} isDisabled={nextOpen === null}>
                {ar.readings.nextOne}
              </QuietKey>
            </Row>
          }
        />
      ) : null}
      {subscribers.length > 1 ? <ProgressDots states={subscribers.map(dotState)} label={ar.readings.progress(subscribers.filter((item) => dotState(item) === 'done').length, subscribers.length)} /> : null}
      <DataList
        data={subscribers}
        keyOf={(subscriber) => subscriber.id}
        render={({ item: subscriber, index: rowIndex }) => {
          const queued = queuedFor(subscriber);
          const detail = `${ltr(subscriber.account_number)} · ${ar.readings.previous(ltr(formatReading(subscriber.previous_reading)))}`;
          const label = queued ? ar.readings.queued : subscriber.reading_status ? STATUS_LABEL[subscriber.reading_status] : editable(subscriber) ? null : ar.readings.closed;
          const value = queued?.current_reading ?? subscriber.current_reading ?? drafts[subscriber.id];
          return (
            <ListRow
              title={subscriber.full_name}
              detail={value ? `${detail} · ${ltr(formatReading(value))}` : detail}
              trailing={label ? <StatusPill label={label} tone={queued || subscriber.reading_status ? 'good' : 'neutral'} /> : undefined}
              onPress={editable(subscriber) ? () => setIndex(rowIndex) : undefined}
              accessibilityLabel={`${ar.readings.open} ${subscriber.full_name}`}
            />
          );
        }}
      />
    </Screen>
  );
}
