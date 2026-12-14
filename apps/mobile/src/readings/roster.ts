import type { AssignmentsResponse, NextReading, ReadingStatus, RecentReading } from '@/api/types';

/** One subscriber of the reader's round, flattened with its box and signed assignment. */
export interface RosterSubscriber {
  id: number;
  full_name: string;
  account_number: string;
  previous_reading: string | null;
  current_reading: string | null;
  reading_status: ReadingStatus | null;
  recent_readings: RecentReading[];
  meter_box_id: number;
  meter_box_name: string | null;
  meter_box_number: string;
  meter_box_location: string | null;
  sub_area_id: number | null;
  sub_area_name: string | null;
  assignment_id: number;
  assignment_version: number;
  authorization: string;
}

/** The round kept on the phone for offline reading (roster + roster_meta in MOBILE-APP.md 6.1). */
export interface Roster {
  assignment_roster_version: 1;
  next_reading: NextReading | null;
  week_start: string | null;
  week_end: string | null;
  reading_date: string | null;
  entry_starts_at: string | null;
  entry_ends_at: string | null;
  can_record_readings_now: boolean;
  subscribers: RosterSubscriber[];
}

/**
 * The one reading round shown on the reader's screen: today's, then the
 * nearest published future round, otherwise the most recent uploadable one
 * (mobile/lib/readings/reading_assignments.dart, assignedReadingRoster).
 */
export function assignedReadingRoster(response: AssignmentsResponse): Roster {
  const assignments = response.assignments ?? [];
  const today = response.business_date;
  const dates = [...new Set(assignments.map((item) => item.cycle.reading_date))].sort();
  const next = response.next_reading ?? null;
  const date = next?.reading_date ?? dates.find((value) => value >= today) ?? dates[dates.length - 1];
  const work = assignments.filter((item) => item.cycle.reading_date === date);
  const cycle = work[0]?.cycle;

  const subscribers = new Map<number, RosterSubscriber>();
  for (const assignment of work) {
    const box = assignment.meter_box;
    for (const subscriber of assignment.subscriptions) {
      subscribers.set(subscriber.id, {
        id: subscriber.id,
        full_name: subscriber.name,
        account_number: subscriber.account_number,
        previous_reading: subscriber.previous_reading ?? null,
        current_reading: subscriber.current_reading ?? null,
        reading_status: subscriber.reading_status ?? null,
        recent_readings: subscriber.recent_readings ?? [],
        meter_box_id: box.id,
        meter_box_name: box.name,
        meter_box_number: box.number,
        meter_box_location: box.location,
        sub_area_id: box.sub_area_id,
        sub_area_name: box.sub_area_name,
        assignment_id: assignment.id,
        assignment_version: assignment.version,
        authorization: assignment.authorization,
      });
    }
  }

  return {
    assignment_roster_version: 1,
    next_reading: next,
    week_start: cycle?.week_start ?? null,
    week_end: cycle?.week_end ?? null,
    reading_date: cycle?.reading_date ?? null,
    entry_starts_at: cycle?.entry_starts_at ?? null,
    entry_ends_at: cycle?.entry_ends_at ?? null,
    can_record_readings_now: cycle?.entry_open === true,
    subscribers: [...subscribers.values()],
  };
}

const DAYS = ['الأحد', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت'];

/** "الخميس 29/10/2026" for a date (YYYY-MM-DD). */
export function readingDayLabel(value: string): string {
  const [year, month, day] = value.slice(0, 10).split('-').map(Number);
  const weekday = new Date(Date.UTC(year, month - 1, day)).getUTCDay();
  return `${DAYS[weekday]} ${String(day).padStart(2, '0')}/${String(month).padStart(2, '0')}/${year}`;
}

type EntryWindow = Pick<Roster, 'entry_starts_at' | 'entry_ends_at' | 'can_record_readings_now'>;

/** Published offline work opens and closes on the server's dated window, by the trusted clock. */
export function readingEntryIsOpen(roster: EntryWindow, now: Date): boolean {
  const starts = roster.entry_starts_at ? Date.parse(roster.entry_starts_at) : NaN;
  const ends = roster.entry_ends_at ? Date.parse(roster.entry_ends_at) : NaN;
  if (!Number.isNaN(starts) && !Number.isNaN(ends)) {
    const time = now.getTime();
    return time >= starts && time <= ends;
  }
  return roster.can_record_readings_now === true;
}

/** The line that tells the reader when reading is open. */
export function readingScheduleMessage(roster: Roster, now: Date): string | null {
  const date = roster.next_reading?.reading_date ?? roster.reading_date;
  if (!date) {
    return null;
  }
  const label = readingDayLabel(date);
  return readingEntryIsOpen(roster, now)
    ? `إدخال القراءات مفتوح اليوم: ${label}.`
    : `موعد إدخال القراءات: ${label}. الإدخال متاح يوم القراءة فقط.`;
}
