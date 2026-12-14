import type { MeterReadingRow } from '@/api/adminTypes';

/** A reading the user may tick: entered, still pending, and approvable by them. */
export function canSelectReading(row: MeterReadingRow): boolean {
  return row.can_approve && row.reading_id !== null && row.status === 'pending';
}

/**
 * What approving the ticked rows sends. An unusual reading is approved only
 * when it was ticked itself and the user confirmed it (confirm_unusual); the
 * server never approves one within "all" (ApproveMeterReadings).
 */
export function approvalOfSelected(rows: MeterReadingRow[], selected: ReadonlySet<number>, confirmUnusual: boolean): { readingIds: number[]; unusual: number; blocked: boolean } {
  const chosen = rows.filter((row) => selected.has(row.subscription_id) && canSelectReading(row));
  const unusual = chosen.filter((row) => row.unusual_consumption).length;
  return { readingIds: chosen.map((row) => row.reading_id as number), unusual, blocked: chosen.length === 0 || (unusual > 0 && !confirmUnusual) };
}
