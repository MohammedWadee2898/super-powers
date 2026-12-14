import type { RecentReading } from '@/api/types';

/**
 * The reading rules the reader sees while typing and before upload, ported
 * from mobile/lib/readings/reading_flow_data.dart and queued_readings.dart.
 */

export type VerdictTone = 'bad' | 'warning' | 'good';

export interface ReadingVerdict {
  text: string;
  tone: VerdictTone;
}

/** At most nine characters and one point while typing (Flutter's keypad). */
export function acceptsReadingInput(input: string): boolean {
  return input.length <= 9 && /^\d*\.?\d*$/.test(input);
}

/** A meter reading without trailing zeros: 1250, not 1250.00. */
export function formatReading(value: string | number | null | undefined): string {
  if (value === null || value === undefined || value === '') {
    return '—';
  }
  const number = Number(value);
  return Number.isFinite(number) ? String(number) : String(value);
}

function hasTooManyDecimals(input: string): boolean {
  return input.includes('.') && (input.split('.').pop() ?? '').length > 2;
}

/** Their usual weekly consumption, from the weeks the server sent. */
export function usualConsumption(recent: RecentReading[]): number | null {
  const weeks = recent.map((week) => Number(week.consumption)).filter((value) => Number.isFinite(value));
  if (weeks.length === 0) {
    return null;
  }
  return weeks.reduce((sum, week) => sum + week, 0) / weeks.length;
}

/** What the typed reading looks like next to the previous one and the usual consumption. */
export function readingVerdict(input: string, previousReading: string | null, recent: RecentReading[]): ReadingVerdict | null {
  const value = Number.parseFloat(input);
  if (input.trim() === '' || !Number.isFinite(value)) {
    return null;
  }
  if (hasTooManyDecimals(input)) {
    return { text: 'القراءة تقبل منزلتين عشريتين كحد أقصى.', tone: 'bad' };
  }
  const previous = Number(previousReading ?? 0) || 0;
  if (value < previous) {
    return { text: `أقل من السابقة (${formatReading(previous)})`, tone: 'bad' };
  }
  const usual = usualConsumption(recent);
  if (usual === null || usual <= 0) {
    return null;
  }
  const consumption = value - previous;
  if (consumption > usual * 2 && consumption - usual >= 10) {
    return { text: `أعلى من المعتاد بكثير (${(consumption / usual).toFixed(1)}×)`, tone: 'warning' };
  }
  if (consumption === 0) {
    return { text: 'لا استهلاك هذا الأسبوع، تأكّد من العداد', tone: 'warning' };
  }
  return { text: 'ضمن المعتاد', tone: 'good' };
}

/** Ready to save: a number of two decimals at most, not below the previous reading. */
export function readingIsReady(input: string, previousReading: string | null): boolean {
  if (hasTooManyDecimals(input) || !/^\d+(\.\d*)?$/.test(input)) {
    return false;
  }
  return Number.parseFloat(input) >= (Number(previousReading ?? 0) || 0);
}

/** The check before upload (queued_readings.dart readingValidation): null when it may go. */
export function readingUploadError(currentReading: string, previousReading: string | null): string | null {
  const value = Number(currentReading);
  if (currentReading.trim() === '' || !Number.isFinite(value) || value < 0 || value > 9_999_999_999.99) {
    return 'أدخل قراءة صحيحة بين صفر و9,999,999,999.99.';
  }
  if (!/^\d+(\.\d{1,2})?$/.test(currentReading)) {
    return 'القراءة تقبل منزلتين عشريتين كحد أقصى.';
  }
  const previous = previousReading === null ? NaN : Number(previousReading);
  if (Number.isFinite(previous) && value < previous) {
    return 'القراءة الحالية أقل من السابقة. صححها قبل الرفع.';
  }
  return null;
}

/** How many readings, worded as Arabic counts them. */
export function readingsCount(count: number): string {
  if (count === 0) {
    return 'لا قراءات';
  }
  if (count === 1) {
    return 'قراءة واحدة';
  }
  if (count === 2) {
    return 'قراءتان';
  }
  return count <= 10 ? `${count} قراءات` : `${count} قراءة`;
}
