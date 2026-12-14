import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import { fireEvent, screen, waitFor } from '@testing-library/react-native';

import ReadingApprovalScreen from '../app/(app)/readings/approval';
import ReadingSubmissionsScreen from '../app/(app)/readings/submissions';
import type { MeterReadingRow } from '@/api/adminTypes';
import { openDatabase } from '@/db/database';
import { approvalOfSelected, canSelectReading } from '@/readings/approval';
import { memoryDb } from './support/memoryDb';
import { mockServer, renderScreen, signedIn } from './support/screens';

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

beforeEach(async () => {
  jest.mocked(openDatabase).mockResolvedValue(await memoryDb());
  signedIn();
});

function row(id: number, overrides: Partial<MeterReadingRow> = {}): MeterReadingRow {
  return {
    id,
    subscription_id: id,
    reading_id: 100 + id,
    full_name: `مشترك ${id}`,
    account_number: `A${id}`,
    meter_box_number: 'B1',
    previous_reading: 100,
    current_reading: 120,
    consumption: 20,
    unusual_consumption: false,
    status: 'pending',
    can_approve: true,
    ...overrides,
  };
}

function sheet(rows: MeterReadingRow[], approve: boolean) {
  return {
    data: rows,
    meta: { current_page: 1, last_page: 1, per_page: 25, total: rows.length },
    week_start: '2026-12-10',
    summary: { total: rows.length, pending: rows.filter((item) => item.status === 'pending').length, approved: 0, missing: 0, unusual: rows.filter((item) => item.unusual_consumption).length },
    abilities: { approve },
  };
}

describe('approving readings (rules)', () => {
  it('ticks only entered, pending readings the user may approve', () => {
    expect(canSelectReading(row(1))).toBe(true);
    expect(canSelectReading(row(2, { reading_id: null }))).toBe(false);
    expect(canSelectReading(row(3, { status: 'approved' }))).toBe(false);
    expect(canSelectReading(row(4, { can_approve: false }))).toBe(false);
  });

  it('needs the unusual ones confirmed before they are sent', () => {
    const rows = [row(1), row(2, { unusual_consumption: true }), row(3, { status: 'approved' })];
    expect(approvalOfSelected(rows, new Set([1, 2, 3]), false)).toEqual({ readingIds: [101, 102], unusual: 1, blocked: true });
    expect(approvalOfSelected(rows, new Set([1, 2]), true)).toEqual({ readingIds: [101, 102], unusual: 1, blocked: false });
    expect(approvalOfSelected(rows, new Set(), true).blocked).toBe(true);
  });
});

describe('the approval screen (M05)', () => {
  it('approves the ticked readings only after confirmation, with one operation_id', async () => {
    const posts: unknown[] = [];
    mockServer({
      'GET meter-readings': () => ({ body: sheet([row(1), row(2, { unusual_consumption: true })], true) }),
      'POST meter-readings/approve': (body) => {
        posts.push(body);
        return { body: { approved: 2, held_back: 0 } };
      },
    });

    await renderScreen(<ReadingApprovalScreen />);
    await fireEvent.press(await screen.findByRole('checkbox', { name: 'اختيار مشترك 1' }));
    await fireEvent.press(screen.getByRole('checkbox', { name: 'اختيار مشترك 2' }));
    expect(screen.getByRole('button', { name: 'اعتماد المحدد (2)' })).toBeDisabled();
    await fireEvent.press(screen.getByRole('checkbox', { name: 'أؤكد اعتماد القراءات غير المعتادة المحددة' }));
    await fireEvent.press(screen.getByRole('button', { name: 'اعتماد المحدد (2)' }));
    expect(posts).toEqual([]);
    expect(screen.getByText(/ستُعتمد 2 قراءة، منها 1 غير معتادة/)).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد الاعتماد' }));

    expect(await screen.findByText('اعتُمدت 2 قراءة.')).toBeOnTheScreen();
    expect(posts).toEqual([{ operation_id: expect.any(String), all: false, reading_ids: [101, 102], confirm_unusual: true }]);
  });

  it('approves all pending with the same search as the list', async () => {
    const posts: unknown[] = [];
    const server = mockServer({
      'GET meter-readings': () => ({ body: sheet([row(1)], true) }),
      'POST meter-readings/approve': (body) => {
        posts.push(body);
        return { body: { approved: 1, held_back: 1 } };
      },
    });

    await renderScreen(<ReadingApprovalScreen />);
    await fireEvent.changeText(await screen.findByLabelText('ابحث بالاسم أو رقم الحساب أو الطبلون'), 'سوق');
    await waitFor(() => expect(server.mock.calls.some(([url]) => String(url).includes('search=%D8%B3%D9%88%D9%82'))).toBe(true));
    await fireEvent.press(await screen.findByRole('button', { name: 'اعتماد كل المعلّق في القائمة' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد الاعتماد' }));

    expect(await screen.findByText(/وبقيت 1 غير معتادة/)).toBeOnTheScreen();
    expect(posts).toEqual([{ operation_id: expect.any(String), all: true, week: '2026-12-10', search: 'سوق' }]);
  });

  it('offers approving all only on the pending tab, where it shows what it approves', async () => {
    mockServer({ 'GET meter-readings': () => ({ body: sheet([row(1), row(2, { unusual_consumption: true })], true) }) });

    await renderScreen(<ReadingApprovalScreen />);
    expect(await screen.findByRole('button', { name: 'اعتماد كل المعلّق في القائمة' })).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('radio', { name: /غير معتادة/ }));

    await waitFor(() => expect(screen.queryByRole('button', { name: 'اعتماد كل المعلّق في القائمة' })).toBeNull());
  });

  it('shows the sheet without approval keys when the user may not approve', async () => {
    mockServer({ 'GET meter-readings': () => ({ body: sheet([row(1, { can_approve: false })], false) }) });

    await renderScreen(<ReadingApprovalScreen />);

    expect(await screen.findByText('مشترك 1')).toBeOnTheScreen();
    expect(screen.getByText('يمكنك عرض القراءات فقط.')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: /اعتماد/ })).toBeNull();
    expect(screen.queryByRole('checkbox', { name: 'اختيار مشترك 1' })).toBeNull();
  });
});

function submissions(canReview: boolean) {
  return {
    data: [{ id: 7, subscription_id: 1, full_name: 'مشترك 1', reader: 'القارئ', current_reading: 500, previous_reading: 100, status: 'needs_review', message: 'استهلاك غير معقول.' }],
    meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 },
    can_review: canReview,
  };
}

const currentCycle = { id: 3, week_start: '2026-12-04', week_end: '2026-12-10', reading_date: '2026-12-10', closed: false, needs_review: 1 };

describe('readings to review (M06)', () => {
  it('takes the round from the current-cycle endpoint and accepts after confirmation', async () => {
    const reviews: unknown[] = [];
    const server = mockServer({
      'GET reading-cycles/current': () => ({ body: { cycle: currentCycle } }),
      'GET reading-cycles/3/submissions': () => ({ body: submissions(true) }),
      'POST reading-submissions/7/review': (body) => {
        reviews.push(body);
        return { body: { id: 7, subscription_id: 1, status: 'accepted' } };
      },
    });

    await renderScreen(<ReadingSubmissionsScreen />);
    expect(await screen.findByText('استهلاك غير معقول.')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('button', { name: 'قبول' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد' }));

    await waitFor(() => expect(reviews).toEqual([{ operation_id: expect.any(String), decision: 'accept', note: null }]));
    expect(screen.getByText(/1 بانتظار المراجعة/)).toBeOnTheScreen();
    // Never the distribution, which looks ahead and needs other rights.
    expect(server.mock.calls.some(([url]) => String(url).includes('reading-distribution'))).toBe(false);
  });

  it('shows no review keys without the review right', async () => {
    mockServer({
      'GET reading-cycles/current': () => ({ body: { cycle: currentCycle } }),
      'GET reading-cycles/3/submissions': () => ({ body: submissions(false) }),
    });

    await renderScreen(<ReadingSubmissionsScreen />);
    expect(await screen.findByText('مشترك 1')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'قبول' })).toBeNull();
  });

  it('says so when no round has reached its reading day', async () => {
    mockServer({ 'GET reading-cycles/current': () => ({ body: { cycle: null } }) });

    await renderScreen(<ReadingSubmissionsScreen />);

    expect(await screen.findByText('لا توجد دورة قراءة حلّ يومها بعد.')).toBeOnTheScreen();
  });
});
