import { router } from 'expo-router';
import { useMemo, useState } from 'react';
import { FlatList } from 'react-native';

import { clockIsOff, describeClockOffset, trustedNow } from '@/clock/trustedClock';
import { useQueue, useRoster } from '@/hooks/field';
import { ar } from '@/i18n/ar';
import { readingScheduleMessage, type RosterSubscriber } from '@/readings/roster';
import { EmptyState, ListRow, LoadingState, Notice, Screen, SearchInput, Section, StatusPill, BodyText } from '@/ui';

interface BoxGroup {
  id: number;
  number: string;
  name: string | null;
  area: string | null;
  subscribers: RosterSubscriber[];
}

/** F05, readings: the reader's boxes from the roster saved on the phone; works offline. */
export default function ReadingBoxesScreen() {
  const { roster, isLoading, refreshFailed } = useRoster();
  const queue = useQueue().data ?? [];
  const [search, setSearch] = useState('');

  const boxes = useMemo(() => {
    const groups = new Map<number, BoxGroup>();
    for (const subscriber of roster?.subscribers ?? []) {
      const group = groups.get(subscriber.meter_box_id) ?? { id: subscriber.meter_box_id, number: subscriber.meter_box_number, name: subscriber.meter_box_name, area: subscriber.sub_area_name, subscribers: [] };
      group.subscribers.push(subscriber);
      groups.set(subscriber.meter_box_id, group);
    }
    const term = search.trim();
    return [...groups.values()].filter((box) => term === '' || [box.number, box.name, box.area].some((value) => value?.includes(term)));
  }, [roster, search]);

  if (isLoading) {
    return (
      <Screen title={ar.readings.title} onBack={() => router.back()}>
        <LoadingState />
      </Screen>
    );
  }

  const done = (subscriber: RosterSubscriber) =>
    subscriber.reading_status !== null || queue.some((reading) => reading.subscription_id === subscriber.id && reading.week_start === roster?.week_start);
  const schedule = roster ? readingScheduleMessage(roster, trustedNow()) : null;

  return (
    <Screen title={ar.readings.title} onBack={() => router.back()}>
      {clockIsOff() ? <Notice tone="warn" title={ar.home.clockOffTitle} description={ar.home.clockOff(describeClockOffset())} /> : null}
      {refreshFailed && roster ? <Notice tone="info" title={ar.readings.rosterStale} /> : null}
      {!roster ? <Notice tone="warn" title={ar.readings.noRoster} /> : null}
      {schedule ? <BodyText muted>{schedule}</BodyText> : null}
      {boxes.length > 3 || search !== '' ? <SearchInput label={ar.readings.searchBoxes} value={search} onChange={setSearch} /> : null}
      <FlatList
        data={boxes}
        keyExtractor={(box) => String(box.id)}
        contentContainerClassName="gap-3 pb-6"
        renderItem={({ item: box }) => {
          const count = box.subscribers.filter(done).length;
          return (
            <ListRow
              title={box.name ? `${box.number} · ${box.name}` : box.number}
              detail={box.area}
              trailing={<StatusPill label={ar.readings.boxProgress(count, box.subscribers.length)} tone={count === box.subscribers.length ? 'good' : 'neutral'} />}
              onPress={() => router.push(`/readings/box/${box.id}`)}
            />
          );
        }}
        ListEmptyComponent={
          roster?.next_reading?.boxes.length ? (
            <Section title={ar.readings.nextRound}>
              {roster.next_reading.boxes.map((box) => (
                <BodyText key={box.id}>{box.name ? `${box.number} · ${box.name}` : box.number}</BodyText>
              ))}
            </Section>
          ) : roster ? (
            <EmptyState label={ar.readings.noWork} />
          ) : undefined
        }
      />
    </Screen>
  );
}
