import type { ApiClient } from '@/api/client';
import { endpoints } from '@/api/endpoints';
import { ApiError } from '@/api/errors';
import type { ReadingSyncResult } from '@/api/types';
import { readCache, writeCache } from '@/db/cache';
import type { Db } from '@/db/types';
import { markError, markUncertain, removeReading, restoreState, type QueuedReading } from '@/readings/queue';
import type { Roster } from '@/readings/roster';
import { readingUploadError, readingsCount } from '@/readings/rules';

/**
 * Sends queued readings when the reader asks, never on its own (MOBILE-APP.md
 * 6.2, ported from field_shell_sync.dart uploadReadings and api_client.dart
 * sendReadings).
 */

/** How many assigned readings one request carries. */
export const READING_BATCH_SIZE = 50;

type Outcome = { ok: true; status: 'pending' | 'approved' | 'needs_review'; message: string | null } | { ok: false; error: ApiError };

/**
 * A failure that refuses the readings after it too, so sending stops: no
 * answer, the server failing, signed out, not allowed, the company locked,
 * too old an app, too many requests, or a send of the same id still running.
 */
export function stopsSending(error: ApiError): boolean {
  return error.status === 0 || error.status >= 500 || [401, 403, 423, 426, 429].includes(error.status) || error.code === 'operation_in_progress';
}

function syncOutcome(result: ReadingSyncResult): Outcome {
  if (result.status === 'rejected') {
    return { ok: false, error: new ApiError({ status: 422, code: 'validation_failed', message: result.message ?? 'رفض الخادم القراءة.' }) };
  }
  return { ok: true, status: result.status === 'accepted' ? 'pending' : 'needs_review', message: result.message ?? null };
}

function toApiError(caught: unknown): ApiError {
  return caught instanceof ApiError ? caught : ApiError.network();
}

function syncItem(reading: QueuedReading, deviceId: string | null) {
  return {
    operation_id: reading.operation_id,
    assignment_id: reading.assignment_id as number,
    authorization: reading.assignment_authorization ?? '',
    subscription_id: reading.subscription_id,
    current_reading: reading.current_reading,
    captured_at: reading.captured_at,
    device_id: deviceId,
    notes: reading.notes,
  };
}

async function sendOne(api: ApiClient, reading: QueuedReading, deviceId: string | null): Promise<Outcome> {
  try {
    if (reading.assignment_id === null) {
      const recorded = await endpoints.recordReading(api, {
        operation_id: reading.operation_id,
        subscription_id: reading.subscription_id,
        week_start: reading.week_start,
        current_reading: reading.current_reading,
        notes: reading.notes,
      });
      return { ok: true, status: recorded.status, message: null };
    }
    const { results } = await endpoints.syncReadings(api, [syncItem(reading, deviceId)]);
    const result = results.find((item) => item.operation_id === reading.operation_id);
    return result ? syncOutcome(result) : { ok: false, error: new ApiError({ status: 200, code: 'server_error', message: 'وصل رد غير مفهوم من الخادم. أعد المحاولة.' }) };
  } catch (caught) {
    return { ok: false, error: toApiError(caught) };
  }
}

/** One request each, stopping at the first failure that would refuse the rest; those after it stay unanswered. */
async function sendOneByOne(api: ApiClient, readings: QueuedReading[], deviceId: string | null, outcomes: Map<string, Outcome>): Promise<void> {
  for (const reading of readings) {
    const outcome = await sendOne(api, reading, deviceId);
    outcomes.set(reading.operation_id, outcome);
    if (!outcome.ok && stopsSending(outcome.error)) {
      return;
    }
  }
}

/**
 * Unassigned readings go one by one to POST /readings, then assigned ones in
 * batches of 50. A 422 (or a 409 operation_conflict) for a whole batch sends that batch one by one, so only
 * the bad reading keeps its error. A reading left without an answer was not sent.
 */
export async function sendReadings(api: ApiClient, readings: QueuedReading[], deviceId: string | null): Promise<Map<string, Outcome>> {
  const outcomes = new Map<string, Outcome>();
  await sendOneByOne(
    api,
    readings.filter((reading) => reading.assignment_id === null),
    deviceId,
    outcomes,
  );
  const assigned = readings.filter((reading) => reading.assignment_id !== null);
  const stopped = () => [...outcomes.values()].some((outcome) => !outcome.ok && stopsSending(outcome.error));
  for (let start = 0; start < assigned.length && !stopped(); start += READING_BATCH_SIZE) {
    const batch = assigned.slice(start, start + READING_BATCH_SIZE);
    try {
      const { results } = await endpoints.syncReadings(
        api,
        batch.map((reading) => syncItem(reading, deviceId)),
      );
      for (const result of results) {
        outcomes.set(result.operation_id, syncOutcome(result));
      }
    } catch (caught) {
      const error = toApiError(caught);
      // 422 or 409 operation_conflict for the batch: one by one, so only the bad reading keeps its error.
      if (error.status === 422 || (error.status === 409 && error.code === 'operation_conflict')) {
        await sendOneByOne(api, batch, deviceId, outcomes);
      } else {
        for (const reading of batch) {
          outcomes.set(reading.operation_id, { ok: false, error });
        }
      }
    }
  }
  return outcomes;
}

export interface UploadReport {
  sent: number;
  held: number;
  failed: number;
  /** Why the upload stopped, for the whole list. */
  message: string | null;
  reviewNotes: string[];
  /** A 401 for the current session: sign in again. */
  signedOut: boolean;
  /** A 426: the update screen. */
  upgrade: ApiError | null;
}

export function reportSummary(report: UploadReport): string {
  return [
    report.sent > 0 ? `تم رفع ${readingsCount(report.sent)}.` : null,
    report.held > 0 ? `${readingsCount(report.held)} تحتاج مراجعة المسؤول.` : null,
    report.failed > 0 ? `${readingsCount(report.failed)} لم تُرفع. راجع التوضيح بجانبها.` : null,
    report.message,
    ...report.reviewNotes,
  ]
    .filter((line): line is string => Boolean(line))
    .join('\n');
}

async function recordInRoster(db: Db, reading: QueuedReading, status: 'pending' | 'approved' | 'needs_review'): Promise<void> {
  const cached = await readCache<Roster>(db, 'roster');
  if (!cached || cached.value.week_start !== reading.week_start) {
    return;
  }
  const roster = cached.value;
  roster.subscribers = roster.subscribers.map((subscriber) =>
    subscriber.id === reading.subscription_id ? { ...subscriber, current_reading: reading.current_reading, reading_status: status } : subscriber,
  );
  await writeCache(db, 'roster', roster);
}

/**
 * Uploads the readings the reader reviewed. Each is marked "uncertain" before
 * it leaves, so an answer lost on the way leaves it to be sent again as it is
 * (same operation_id), never recorded twice.
 */
export async function uploadReadings({ db, api, readings, deviceId }: { db: Db; api: ApiClient; readings: QueuedReading[]; deviceId: string | null }): Promise<UploadReport> {
  const report: UploadReport = { sent: 0, held: 0, failed: 0, message: null, reviewNotes: [], signedOut: false, upgrade: null };
  const sending: QueuedReading[] = [];
  for (const reading of readings) {
    const problem = readingUploadError(reading.current_reading, reading.review?.previous_reading ?? null);
    if (problem) {
      await markError(db, reading.operation_id, problem);
      report.failed++;
      continue;
    }
    sending.push(reading);
  }
  if (sending.length === 0) {
    return report;
  }

  await markUncertain(
    db,
    sending.map((reading) => reading.operation_id),
    true,
  );
  const outcomes = await sendReadings(api, sending, deviceId);

  for (const reading of sending) {
    const id = reading.operation_id;
    const outcome = outcomes.get(id);
    if (!outcome) {
      // Never sent: back as it was (an uncertain reading stays uncertain).
      await restoreState(db, id, reading.state);
      continue;
    }
    if (outcome.ok) {
      await recordInRoster(db, reading, outcome.status);
      await removeReading(db, id);
      report.sent++;
      if (outcome.status === 'needs_review') {
        report.held++;
        report.reviewNotes.push(`${reading.review?.full_name ?? `مشترك #${reading.subscription_id}`}: ${outcome.message ?? 'تحتاج مراجعة المسؤول.'}`);
      }
      continue;
    }
    const { error } = outcome;
    if (error.isUncertain || error.code === 'operation_in_progress') {
      // It may have been recorded: it stays uncertain, to be sent again as it is.
      report.message = error.isUncertain ? 'انقطع الاتصال أو تعذّر معرفة نتيجة الرفع. بقيت القراءات على الجهاز؛ أعد المحاولة بنفسها لتجنب التكرار.' : error.message;
      continue;
    }
    if (error.isDefinitiveRefusal) {
      const details = [...new Set(Object.values(error.fieldErrors).flat())];
      await markError(db, id, details.length > 0 ? details.join('\n') : error.message);
      report.failed++;
      continue;
    }
    // Refused before the reading was looked at (signed out, not allowed,
    // company locked, old app, too many requests): it proves nothing about
    // an earlier send, so the reading goes back as it was.
    await restoreState(db, id, reading.state);
    if (error.status === 401) {
      report.signedOut = true;
      report.message = 'انتهت جلسة الدخول. سجّل الدخول مجددًا ثم راجع القراءات وارفعها.';
    } else if (error.status === 403) {
      report.message = 'لم يعد الرفع مسموحًا لحسابك. تواصل مع المسؤول.';
    } else if (error.status === 426) {
      report.upgrade = error;
      report.message = error.message;
    } else if (error.status === 429) {
      report.message = 'أُرسلت طلبات كثيرة في وقت قصير. بقيت القراءات على الجهاز؛ أعد الرفع بعد دقيقة.';
    } else {
      report.message = error.message;
    }
  }
  return report;
}
