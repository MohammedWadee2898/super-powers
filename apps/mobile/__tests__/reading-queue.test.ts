import { describe, expect, it } from '@jest/globals';

import { ApiError } from '@/api/errors';
import type { QueuedReadingInput } from '@/api/types';
import { readCache, writeCache } from '@/db/cache';
import { migrate } from '@/db/database';
import { MIGRATIONS } from '@/db/migrations';
import type { Db } from '@/db/types';
import { clearDrafts, deleteRefusedReading, listQueue, loadDrafts, queuedReadingCount, reenterReading, reentryRefusal, saveDraft, saveReadings } from '@/readings/queue';
import type { Roster, RosterSubscriber } from '@/readings/roster';
import { uploadReadings } from '@/sync/readingUploader';

import { fakeApi } from './support/fakeApi';
import { memoryDb } from './support/memoryDb';

const WEEK = '2026-12-10';

function subscriber(id: number, previous = '100'): RosterSubscriber {
  return {
    id,
    full_name: `مشترك ${id}`,
    account_number: `A${id}`,
    previous_reading: previous,
    current_reading: null,
    reading_status: null,
    recent_readings: [],
    meter_box_id: 1,
    meter_box_name: 'طبلون 1',
    meter_box_number: 'B1',
    meter_box_location: null,
    sub_area_id: null,
    sub_area_name: null,
    assignment_id: 9,
    assignment_version: 1,
    authorization: 'payload.sig',
  };
}

function roster(subscribers: RosterSubscriber[]): Roster {
  return {
    assignment_roster_version: 1,
    next_reading: null,
    week_start: WEEK,
    week_end: WEEK,
    reading_date: WEEK,
    entry_starts_at: null,
    entry_ends_at: null,
    can_record_readings_now: true,
    subscribers,
  };
}

async function queueReadings(db: Db, values: Record<number, string>) {
  const subscribers = Object.keys(values).map((id) => subscriber(Number(id)));
  await writeCache(db, 'roster', roster(subscribers));
  await saveReadings(db, {
    userId: 5,
    weekStart: WEEK,
    capturedAt: new Date('2026-12-10T08:00:00Z'),
    readings: subscribers.map((item) => ({ subscriber: item, value: values[item.id] })),
  });
  return listQueue(db, 5);
}

type SyncBody = { readings: QueuedReadingInput[] };

describe('the offline reading queue', () => {
  it('saves with an operation_id made at save time, and drops the draft in the same transaction', async () => {
    const db = await memoryDb();
    await saveDraft(db, 5, 1, WEEK, '12');
    await saveDraft(db, 5, 1, '2026-12-03', 'old week');

    const [reading] = await queueReadings(db, { 1: '120.5' });

    expect(reading.operation_id).toMatch(/^[0-9a-f-]{36}$/);
    expect(reading).toMatchObject({ subscription_id: 1, current_reading: '120.5', state: 'ready', assignment_id: 9, captured_at: '2026-12-10T08:00:00.000Z' });
    expect(await loadDrafts(db, 5, WEEK)).toEqual({});
    expect(await queuedReadingCount(db)).toBe(1);
  });

  it('sends on request, removes what the server took and records it in the roster', async () => {
    const db = await memoryDb();
    const queue = await queueReadings(db, { 1: '120', 2: '130' });
    const { api, request } = fakeApi((path, { body }) => ({
      results: (body as SyncBody).readings.map((reading) => ({
        operation_id: reading.operation_id,
        status: reading.subscription_id === 1 ? 'accepted' : 'needs_review',
        message: reading.subscription_id === 2 ? 'استهلاك غير معتاد.' : null,
      })),
    }));

    const report = await uploadReadings({ db, api, readings: queue, deviceId: 'device-1' });

    expect(request).toHaveBeenCalledTimes(1);
    const [path, { body }] = request.mock.calls[0];
    expect(path).toBe('reading-assignments/sync');
    expect((body as SyncBody).readings[0]).toMatchObject({ operation_id: queue[0].operation_id, assignment_id: 9, authorization: 'payload.sig', device_id: 'device-1' });
    expect(report).toMatchObject({ sent: 2, held: 1, failed: 0, message: null, reviewNotes: ['مشترك 2: استهلاك غير معتاد.'] });
    expect(await listQueue(db, 5)).toEqual([]);
    const cached = await readCache<Roster>(db, 'roster');
    expect(cached?.value.subscribers.map((item) => item.reading_status)).toEqual(['pending', 'needs_review']);
  });

  it('keeps a reading whose answer was lost, and replays it with the same operation_id', async () => {
    const db = await memoryDb();
    const queue = await queueReadings(db, { 1: '120' });
    const offline = fakeApi(() => {
      throw ApiError.network();
    });

    const lost = await uploadReadings({ db, api: offline.api, readings: queue, deviceId: null });

    expect(lost.message).toContain('أعد المحاولة بنفسها');
    const [kept] = await listQueue(db, 5);
    expect(kept).toMatchObject({ operation_id: queue[0].operation_id, state: 'uncertain' });
    expect(reentryRefusal(kept, roster([subscriber(1)]), false)).not.toBeNull();

    const online = fakeApi((path, { body }) => ({ results: (body as SyncBody).readings.map((reading) => ({ operation_id: reading.operation_id, status: 'accepted' })) }));
    const replay = await uploadReadings({ db, api: online.api, readings: [kept], deviceId: null });

    const sent = (online.request.mock.calls[0][1].body as SyncBody).readings[0];
    expect(sent.operation_id).toBe(queue[0].operation_id);
    expect(replay.sent).toBe(1);
    expect(await listQueue(db, 5)).toEqual([]);
  });

  it('shows a refused reading with its reason (a conflict), and only then lets it be deleted', async () => {
    const db = await memoryDb();
    const queue = await queueReadings(db, { 1: '120', 2: '130' });
    const { api } = fakeApi((path, { body }) => ({
      results: (body as SyncBody).readings.map((reading) =>
        reading.subscription_id === 1
          ? { operation_id: reading.operation_id, status: 'rejected', issue: 'assignment_changed', message: 'نُقل الطبلون إلى قارئ آخر.' }
          : { operation_id: reading.operation_id, status: 'accepted' },
      ),
    }));

    const report = await uploadReadings({ db, api, readings: queue, deviceId: null });

    expect(report).toMatchObject({ sent: 1, failed: 1 });
    const [refused] = await listQueue(db, 5);
    expect(refused).toMatchObject({ subscription_id: 1, state: 'error', sync_error: 'نُقل الطبلون إلى قارئ آخر.' });
    expect(await deleteRefusedReading(db, refused.operation_id)).toBe(true);
    expect(await listQueue(db, 5)).toEqual([]);
  });

  it('answers a 409 operation_conflict as a refusal, kept with the server message', async () => {
    const db = await memoryDb();
    const queue = await queueReadings(db, { 1: '120' });
    const { api } = fakeApi(() => {
      throw new ApiError({ status: 409, code: 'operation_conflict', message: 'أُرسلت هذه العملية من قبل ببيانات مختلفة.' });
    });

    await uploadReadings({ db, api, readings: queue, deviceId: null });

    expect((await listQueue(db, 5))[0]).toMatchObject({ state: 'error', sync_error: 'أُرسلت هذه العملية من قبل ببيانات مختلفة.' });
  });

  it('sends a batch refused with 409 operation_conflict one by one, so only the conflicting reading is refused', async () => {
    const db = await memoryDb();
    const queue = await queueReadings(db, { 1: '120', 2: '130', 3: '140' });
    const { api } = fakeApi((path, { body }) => {
      const readings = (body as SyncBody).readings;
      if (readings.some((reading) => reading.subscription_id === 2)) {
        throw new ApiError({ status: 409, code: 'operation_conflict', message: 'أُرسلت هذه العملية من قبل ببيانات مختلفة.' });
      }
      return { results: readings.map((reading) => ({ operation_id: reading.operation_id, status: 'accepted' })) };
    });

    const report = await uploadReadings({ db, api, readings: queue, deviceId: null });

    expect(report).toMatchObject({ sent: 2, failed: 1 });
    expect((await listQueue(db, 5)).map((reading) => [reading.subscription_id, reading.state, reading.sync_error])).toEqual([[2, 'error', 'أُرسلت هذه العملية من قبل ببيانات مختلفة.']]);
  });

  it('with one 409 in a batch the earlier ones are kept by the server, the conflicting one is refused, and the later ones still go one by one', async () => {
    const db = await memoryDb();
    const queue = await queueReadings(db, { 1: '120', 2: '130', 3: '140', 4: '150' });
    const recorded = new Set<string>();
    const { api, request } = fakeApi((path, { body }) => {
      // Like the server: readings are handled in order and a conflict stops the request, the ones before it stay recorded.
      const results: { operation_id: string; status: string }[] = [];
      for (const reading of (body as SyncBody).readings) {
        if (reading.subscription_id === 3) {
          throw new ApiError({ status: 409, code: 'operation_conflict', message: 'تعارض.' });
        }
        recorded.add(reading.operation_id);
        results.push({ operation_id: reading.operation_id, status: 'accepted' });
      }
      return { results };
    });

    const report = await uploadReadings({ db, api, readings: queue, deviceId: null });

    expect(request.mock.calls.map(([, { body }]) => (body as SyncBody).readings.map((reading) => reading.subscription_id))).toEqual([[1, 2, 3, 4], [1], [2], [3], [4]]);
    expect(recorded.size).toBe(3);
    expect(report).toMatchObject({ sent: 3, failed: 1 });
    expect((await listQueue(db, 5)).map((reading) => [reading.subscription_id, reading.state, reading.sync_error])).toEqual([[3, 'error', 'تعارض.']]);
  });

  it('sends batches of 50, and a batch refused as a whole goes again one by one', async () => {
    const db = await memoryDb();
    const values = Object.fromEntries(Array.from({ length: 51 }, (_, index) => [index + 1, '120']));
    values[51] = '120.123';
    values[3] = '50';
    const queue = await queueReadings(db, values);
    const { api, request } = fakeApi((path, { body }) => {
      const readings = (body as SyncBody).readings;
      if (readings.length > 1 && readings.some((reading) => reading.subscription_id === 2)) {
        throw new ApiError({ status: 422, code: 'validation_failed', message: 'خطأ.', fieldErrors: { 'readings.1.current_reading': ['قراءة غير صالحة.'] } });
      }
      return { results: readings.map((reading) => ({ operation_id: reading.operation_id, status: reading.subscription_id === 2 ? 'rejected' : 'accepted', message: 'قراءة غير صالحة.' })) };
    });

    const report = await uploadReadings({ db, api, readings: queue, deviceId: null });

    // Two refused locally (below previous, three decimals); 49 sent: one batch
    // of 49 refused as a whole, then 49 one by one.
    expect(request.mock.calls.map(([, { body }]) => (body as SyncBody).readings.length)).toEqual([49, ...Array(49).fill(1)]);
    expect(report).toMatchObject({ sent: 48, failed: 3 });
    expect((await listQueue(db, 5)).map((reading) => [reading.subscription_id, reading.state])).toEqual([
      [2, 'error'],
      [3, 'error'],
      [51, 'error'],
    ]);
  });

  it('keeps readings to send again after a 429, and stops at it', async () => {
    const db = await memoryDb();
    const values = Object.fromEntries(Array.from({ length: 60 }, (_, index) => [index + 1, '120']));
    const queue = await queueReadings(db, values);
    const { api, request } = fakeApi(() => {
      throw new ApiError({ status: 429, code: 'rate_limited', message: 'طلبات كثيرة.' });
    });

    const report = await uploadReadings({ db, api, readings: queue, deviceId: null });

    expect(request).toHaveBeenCalledTimes(1);
    expect(report.message).toContain('بعد دقيقة');
    expect(new Set((await listQueue(db, 5)).map((reading) => reading.state))).toEqual(new Set(['ready']));
  });

  it('stops at a locked company (423) and keeps every reading as it was, never refused', async () => {
    const db = await memoryDb();
    const values = Object.fromEntries(Array.from({ length: 60 }, (_, index) => [index + 1, '120']));
    const queue = await queueReadings(db, values);
    const { api, request } = fakeApi(() => {
      throw new ApiError({ status: 423, code: 'tenant_read_only', message: 'الشركة في فترة السماح: القراءة فقط.' });
    });

    const report = await uploadReadings({ db, api, readings: queue, deviceId: null });

    expect(request).toHaveBeenCalledTimes(1);
    expect(report).toMatchObject({ failed: 0, message: 'الشركة في فترة السماح: القراءة فقط.' });
    expect(new Set((await listQueue(db, 5)).map((reading) => reading.state))).toEqual(new Set(['ready']));
  });

  it('keeps a reading uncertain while the server still runs its first send (409 operation_in_progress)', async () => {
    const db = await memoryDb();
    const queue = await queueReadings(db, { 1: '120' });
    const { api } = fakeApi(() => {
      throw new ApiError({ status: 409, code: 'operation_in_progress', message: 'ما زالت قيد التنفيذ.' });
    });

    const report = await uploadReadings({ db, api, readings: queue, deviceId: null });

    expect(report.failed).toBe(0);
    const [kept] = await listQueue(db, 5);
    expect(kept).toMatchObject({ operation_id: queue[0].operation_id, state: 'uncertain' });
    expect(await deleteRefusedReading(db, kept.operation_id)).toBe(false);
  });

  it('leaves a reading uncertain from an earlier lost answer uncertain when the next upload stops early', async () => {
    const db = await memoryDb();
    await queueReadings(db, { 1: '120' });
    const offline = fakeApi(() => {
      throw ApiError.network();
    });
    await uploadReadings({ db, api: offline.api, readings: await listQueue(db, 5), deviceId: null });
    expect((await listQueue(db, 5))[0].state).toBe('uncertain');

    for (const refusal of [
      new ApiError({ status: 429, code: 'rate_limited', message: 'طلبات كثيرة.' }),
      new ApiError({ status: 401, code: 'unauthenticated', message: 'سجّل الدخول.' }),
    ]) {
      const { api } = fakeApi(() => {
        throw refusal;
      });
      await uploadReadings({ db, api, readings: await listQueue(db, 5), deviceId: null });
      const [kept] = await listQueue(db, 5);
      expect(kept.state).toBe('uncertain');
      expect(reentryRefusal(kept, roster([subscriber(1)]), false)).not.toBeNull();
    }
  });

  it('queues one reading per subscriber and week, however often save is pressed', async () => {
    const db = await memoryDb();
    await queueReadings(db, { 1: '120' });
    await saveReadings(db, { userId: 5, weekStart: WEEK, capturedAt: new Date(), readings: [{ subscriber: subscriber(1), value: '120' }] });

    expect(await listQueue(db, 5)).toHaveLength(1);
  });

  it('asks to sign in again after a 401, keeping the readings', async () => {
    const db = await memoryDb();
    const queue = await queueReadings(db, { 1: '120' });
    const { api } = fakeApi(() => {
      throw new ApiError({ status: 401, code: 'unauthenticated', message: 'سجّل الدخول.' });
    });

    const report = await uploadReadings({ db, api, readings: queue, deviceId: null });

    expect(report.signedOut).toBe(true);
    expect((await listQueue(db, 5))[0].state).toBe('ready');
  });

  it('takes a reading back to typing as a draft; saving it again makes a new operation_id', async () => {
    const db = await memoryDb();
    const [reading] = await queueReadings(db, { 1: '120' });

    expect(reentryRefusal(reading, roster([subscriber(1)]), false)).toBeNull();
    expect(reentryRefusal(reading, roster([subscriber(2)]), false)).toBe('تغيّر جدول القراءات ولم يعد هذا المشترك فيه.');
    await reenterReading(db, reading);

    expect(await listQueue(db, 5)).toEqual([]);
    expect(await loadDrafts(db, 5, WEEK)).toEqual({ 1: '120' });
    const [again] = await queueReadings(db, { 1: '121' });
    expect(again.operation_id).not.toBe(reading.operation_id);
  });

  it("keeps each user's drafts apart, and drops them at sign-out or a company change", async () => {
    const db = await memoryDb();
    await saveDraft(db, 5, 1, WEEK, '120');
    await saveDraft(db, 6, 1, WEEK, '999');

    expect(await loadDrafts(db, 5, WEEK)).toEqual({ 1: '120' });
    expect(await loadDrafts(db, 6, WEEK)).toEqual({ 1: '999' });
    await clearDrafts(db, 5);
    expect(await loadDrafts(db, 5, WEEK)).toEqual({});
    expect(await loadDrafts(db, 6, WEEK)).toEqual({ 1: '999' });
    await clearDrafts(db, null);
    expect(await loadDrafts(db, 6, WEEK)).toEqual({});
  });

  it("shows each reader their own queue, and a migration never drops the queue", async () => {
    const db = await memoryDb();
    await queueReadings(db, { 1: '120' });

    expect(await listQueue(db, 6)).toEqual([]);
    await db.execAsync('PRAGMA user_version = 1');
    await migrate(db);
    expect(await listQueue(db, 5)).toHaveLength(1);
    expect(MIGRATIONS.join('\n')).not.toMatch(/DROP TABLE[^;]*(reading_queue|pending_money|pending_writes)/i);
  });
});
