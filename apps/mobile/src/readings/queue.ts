import { newOperationId } from '@/lib/ids';
import type { Db } from '@/db/types';

import type { Roster, RosterSubscriber } from './roster';

/** What the review sheet shows for a queued reading, saved with it. */
export interface ReadingReview {
  full_name: string;
  account_number: string;
  meter_box_number: string;
  previous_reading: string | null;
}

export type QueueState = 'ready' | 'uncertain' | 'error';

/** A reading waiting on the phone to be sent (reading_queue, MOBILE-APP.md 6.2). */
export interface QueuedReading {
  operation_id: string;
  user_id: number;
  subscription_id: number;
  week_start: string;
  current_reading: string;
  notes: string | null;
  assignment_id: number | null;
  assignment_authorization: string | null;
  captured_at: string;
  review: ReadingReview | null;
  state: QueueState;
  sync_error: string | null;
  created_at: string;
}

type Row = Omit<QueuedReading, 'review'> & { review: string | null };

function fromRow(row: Row): QueuedReading {
  return { ...row, review: row.review ? (JSON.parse(row.review) as ReadingReview) : null };
}

/** The queue of one user (the queue of another user stays but is not shown). */
export async function listQueue(db: Db, userId: number): Promise<QueuedReading[]> {
  const rows = await db.getAllAsync<Row>('SELECT * FROM reading_queue WHERE user_id = ? ORDER BY created_at, rowid', userId);
  return rows.map(fromRow);
}

/** Any reading on the phone, whoever saved it: blocks sign-out and switching account or company. */
export async function queuedReadingCount(db: Db): Promise<number> {
  const row = await db.getFirstAsync<{ count: number }>('SELECT COUNT(*) AS count FROM reading_queue');
  return row?.count ?? 0;
}

/**
 * Saves typed readings to the queue, each with a new operation_id made now,
 * and drops those subscribers' drafts, in one transaction.
 */
export async function saveReadings(
  db: Db,
  { userId, weekStart, capturedAt, readings }: { userId: number; weekStart: string; capturedAt: Date; readings: { subscriber: RosterSubscriber; value: string; notes?: string | null }[] },
): Promise<string[]> {
  const ids: string[] = [];
  await db.withTransactionAsync(async () => {
    for (const { subscriber, value, notes } of readings) {
      const id = newOperationId();
      const review: ReadingReview = {
        full_name: subscriber.full_name,
        account_number: subscriber.account_number,
        meter_box_number: subscriber.meter_box_number,
        previous_reading: subscriber.previous_reading,
      };
      await db.runAsync(
        `INSERT INTO reading_queue (operation_id, user_id, subscription_id, week_start, current_reading, notes, assignment_id, assignment_authorization, captured_at, review, state, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'ready', ?)`,
        id,
        userId,
        subscriber.id,
        weekStart,
        value.replace(/\.$/, ''),
        notes ?? null,
        subscriber.assignment_id,
        subscriber.authorization,
        capturedAt.toISOString(),
        JSON.stringify(review),
        new Date().toISOString(),
      );
      await db.runAsync('DELETE FROM reading_drafts WHERE subscription_id = ?', subscriber.id);
      ids.push(id);
    }
  });
  return ids;
}

export async function markUncertain(db: Db, operationIds: string[], uncertain: boolean): Promise<void> {
  await db.withTransactionAsync(async () => {
    for (const id of operationIds) {
      await db.runAsync(
        uncertain ? "UPDATE reading_queue SET state = 'uncertain' WHERE operation_id = ?" : "UPDATE reading_queue SET state = 'ready' WHERE operation_id = ? AND state = 'uncertain'",
        id,
      );
    }
  });
}

export async function markError(db: Db, operationId: string, message: string): Promise<void> {
  await db.runAsync("UPDATE reading_queue SET state = 'error', sync_error = ? WHERE operation_id = ?", message, operationId);
}

export async function removeReading(db: Db, operationId: string): Promise<void> {
  await db.runAsync('DELETE FROM reading_queue WHERE operation_id = ?', operationId);
}

/** Only a reading the server refused may be deleted (after the reader confirms). */
export async function deleteRefusedReading(db: Db, operationId: string): Promise<boolean> {
  const result = (await db.runAsync("DELETE FROM reading_queue WHERE operation_id = ? AND state = 'error'", operationId)) as { changes?: number };
  return (result?.changes ?? 0) > 0;
}

/** Why a queued reading cannot go back to be typed again, or null when it can. */
export function reentryRefusal(reading: QueuedReading, roster: Roster | null, uploading: boolean): string | null {
  if (uploading || reading.state === 'uncertain') {
    return 'لا يمكن تعديل قراءة أثناء رفعها أو قبل معرفة نتيجة رفعها.';
  }
  if (!roster || roster.week_start !== reading.week_start || !roster.subscribers.some((item) => item.id === reading.subscription_id)) {
    return 'تغيّر جدول القراءات ولم يعد هذا المشترك فيه.';
  }
  return null;
}

/**
 * Takes a queued reading back to be typed again: the entry is removed and its
 * value becomes the draft; saving it again makes a new operation_id
 * (reading_flow_reentry.dart).
 */
export async function reenterReading(db: Db, reading: QueuedReading): Promise<void> {
  await db.withTransactionAsync(async () => {
    await db.runAsync("DELETE FROM reading_queue WHERE operation_id = ? AND state != 'uncertain'", reading.operation_id);
    await saveDraft(db, reading.subscription_id, reading.week_start, reading.current_reading);
  });
}

/** A typed value kept while the reader moves on; an empty value removes it. */
export async function saveDraft(db: Db, subscriptionId: number, weekStart: string, value: string): Promise<void> {
  if (value === '') {
    await db.runAsync('DELETE FROM reading_drafts WHERE subscription_id = ? AND week_start = ?', subscriptionId, weekStart);
    return;
  }
  await db.runAsync(
    'INSERT INTO reading_drafts (subscription_id, week_start, value) VALUES (?, ?, ?) ON CONFLICT(subscription_id, week_start) DO UPDATE SET value = excluded.value',
    subscriptionId,
    weekStart,
    value,
  );
}

/** The drafts of the roster's week; drafts of another week are ignored. */
export async function loadDrafts(db: Db, weekStart: string): Promise<Record<number, string>> {
  const rows = await db.getAllAsync<{ subscription_id: number; value: string }>('SELECT subscription_id, value FROM reading_drafts WHERE week_start = ?', weekStart);
  return Object.fromEntries(rows.map((row) => [row.subscription_id, row.value]));
}
