import { afterEach, describe, expect, it } from '@jest/globals';

import type { AssignmentsResponse, ReadingAssignment } from '@/api/types';
import { clockIsOff, clockKnown, clockOffsetMs, describeClockOffset, observeServerTime, resetClock, trustedNow } from '@/clock/trustedClock';
import { amountCents, centsToAmount, enterAmountKey, exchangeRatesFrom, formatMoney, inShekelsCents, latinDigits } from '@/money/amounts';
import { assignedReadingRoster, readingEntryIsOpen, readingScheduleMessage } from '@/readings/roster';
import { acceptsReadingInput, readingIsReady, readingUploadError, readingVerdict, readingsCount } from '@/readings/rules';

/** The same work item as mobile/test/readings/reading_assignments_test.dart. */
function work(id: number, date: string, open = false): ReadingAssignment {
  return {
    id,
    version: 3,
    authorization: `signed-${id}`,
    cycle: { id, week_start: date, week_end: date, reading_date: date, entry_open: open, entry_starts_at: `${date}T00:00:00+03:00`, entry_ends_at: `${date}T23:59:59+03:00` },
    meter_box: { id, name: `Box ${id}`, number: `B${id}`, location: 'Street', sub_area_id: 7, sub_area_name: 'Area Seven' },
    subscriptions: [{ id, name: `Subscriber ${id}`, account_number: `A${id}`, previous_reading: '100.00' }],
  };
}

function response(businessDate: string, assignments: ReadingAssignment[], nextReading: AssignmentsResponse['next_reading'] = null): AssignmentsResponse {
  return { server_time: `${businessDate}T09:00:00Z`, business_date: businessDate, next_reading: nextReading, assignments };
}

describe('the reading round and its input window (reading_assignments_test.dart)', () => {
  it('does not reuse last week as editable work when the next round is previewed', () => {
    const roster = assignedReadingRoster(response('2026-10-23', [work(1, '2026-10-22', true)], { reading_date: '2026-10-29', boxes: [{ id: 1, name: 'Box 1', number: 'B1' }] }));

    expect(roster.subscribers).toEqual([]);
    expect(roster.next_reading?.boxes).toHaveLength(1);
    expect(readingEntryIsOpen(roster, new Date('2026-10-29T09:00:00Z'))).toBe(false);
    expect(readingScheduleMessage(roster, new Date('2026-10-23T09:00:00Z'))).toBe('موعد إدخال القراءات: الخميس 29/10/2026. الإدخال متاح يوم القراءة فقط.');
  });

  it('carries the nearest round with its area and signed work into the roster', () => {
    const roster = assignedReadingRoster(response('2026-10-21', [work(1, '2026-10-20'), work(2, '2026-10-22'), work(3, '2026-10-29')]));

    expect(roster.reading_date).toBe('2026-10-22');
    expect(roster.subscribers).toHaveLength(1);
    expect(roster.subscribers[0]).toMatchObject({ full_name: 'Subscriber 2', meter_box_number: 'B2', sub_area_name: 'Area Seven', assignment_id: 2, authorization: 'signed-2' });
    expect(roster.can_record_readings_now).toBe(false);
  });

  it("takes today's round first and keeps the latest uploadable round after its day", () => {
    const assignments = [work(1, '2026-10-20'), work(2, '2026-10-22', true)];

    expect(assignedReadingRoster(response('2026-10-22', assignments)).can_record_readings_now).toBe(true);
    expect(assignedReadingRoster(response('2026-10-23', assignments)).reading_date).toBe('2026-10-22');
    expect(assignedReadingRoster(response('2026-10-23', [])).subscribers).toEqual([]);
  });

  it('opens downloaded work offline on its business day and closes it the next day', () => {
    const roster = assignedReadingRoster(response('2026-10-21', [work(2, '2026-10-22')]));

    expect(readingEntryIsOpen(roster, new Date('2026-10-21T20:59:59Z'))).toBe(false);
    expect(readingEntryIsOpen(roster, new Date('2026-10-21T21:00:00Z'))).toBe(true);
    expect(readingEntryIsOpen(roster, new Date('2026-10-22T20:59:59Z'))).toBe(true);
    expect(readingEntryIsOpen(roster, new Date('2026-10-22T21:00:00Z'))).toBe(false);
  });
});

describe('the verdict on a typed reading (reading_flow_data.dart)', () => {
  const usualTen = [
    { week_start: '2026-10-01', current_reading: '90', consumption: '10' },
    { week_start: '2026-10-08', current_reading: '100', consumption: '10' },
  ];

  it('refuses a reading below the previous one or with more than two decimals', () => {
    expect(readingVerdict('99', '100.00', usualTen)).toEqual({ text: 'أقل من السابقة (100)', tone: 'bad' });
    expect(readingVerdict('110.123', '100', usualTen)).toEqual({ text: 'القراءة تقبل منزلتين عشريتين كحد أقصى.', tone: 'bad' });
    expect(readingIsReady('99', '100')).toBe(false);
    expect(readingIsReady('110.123', '100')).toBe(false);
  });

  it('warns about a consumption far above usual, or none at all', () => {
    expect(readingVerdict('125', '100', usualTen)).toEqual({ text: 'أعلى من المعتاد بكثير (2.5×)', tone: 'warning' });
    // Over twice the usual but less than 10 above it is still usual.
    expect(readingVerdict('102.5', '100', [{ week_start: '2026-10-01', current_reading: '1', consumption: '1' }])?.tone).toBe('good');
    expect(readingVerdict('105', '100', [{ week_start: '2026-10-01', current_reading: '1', consumption: '3' }])?.tone).toBe('good');
    expect(readingVerdict('100', '100', usualTen)).toEqual({ text: 'لا استهلاك هذا الأسبوع، تأكّد من العداد', tone: 'warning' });
    expect(readingVerdict('112', '100', usualTen)).toEqual({ text: 'ضمن المعتاد', tone: 'good' });
    expect(readingVerdict('112', '100', [])).toBeNull();
    expect(readingIsReady('112.5', '100')).toBe(true);
  });

  it('keeps typing to nine characters and one point', () => {
    expect(acceptsReadingInput('123456789')).toBe(true);
    expect(acceptsReadingInput('1234567890')).toBe(false);
    expect(acceptsReadingInput('1.2.3')).toBe(false);
  });

  it('checks a reading again before upload', () => {
    expect(readingUploadError('120.50', '100')).toBeNull();
    expect(readingUploadError('99', '100')).toBe('القراءة الحالية أقل من السابقة. صححها قبل الرفع.');
    expect(readingUploadError('1.234', null)).toBe('القراءة تقبل منزلتين عشريتين كحد أقصى.');
    expect(readingUploadError('99999999999', null)).toBe('أدخل قراءة صحيحة بين صفر و9,999,999,999.99.');
    expect(readingsCount(1)).toBe('قراءة واحدة');
    expect(readingsCount(2)).toBe('قراءتان');
    expect(readingsCount(7)).toBe('7 قراءات');
    expect(readingsCount(51)).toBe('51 قراءة');
  });
});

describe('the trusted clock (trusted_clock_test.dart)', () => {
  afterEach(resetClock);

  it("sets how far the phone is off from the server's Date header", () => {
    const received = Date.UTC(2026, 10, 10, 9);
    observeServerTime(new Date(received + 24 * 3_600_000).toUTCString(), received, received);

    expect(clockKnown()).toBe(true);
    expect(clockOffsetMs()).toBe(24 * 3_600_000);
    expect(clockIsOff()).toBe(true);
    expect(describeClockOffset()).toBe('1 يوم');
    expect(Math.round((trustedNow().getTime() - Date.now()) / 3_600_000)).toBe(24);
  });

  it('takes a few seconds apart as right, and ignores a missing or bad header', () => {
    const received = Date.UTC(2026, 10, 10, 9);
    observeServerTime(new Date(received + 40_000).toUTCString(), received, received);
    expect(clockIsOff()).toBe(false);

    observeServerTime(null, received, received);
    observeServerTime('yesterday', received, received);
    expect(clockOffsetMs()).toBe(40_000);
  });

  it('takes away half the round trip', () => {
    const sent = Date.UTC(2026, 10, 10, 9);
    observeServerTime(new Date(sent + 2_000).toISOString(), sent, sent + 4_000);
    expect(clockOffsetMs()).toBe(0);
  });
});

describe('money in cents (split_payment_page_test.dart, payment_form_test.dart)', () => {
  it('adds split parts in exact cents and refuses malformed amounts', () => {
    expect(amountCents('10.10')! + amountCents('20.20')!).toBe(3030);
    expect(amountCents('-1')).toBeNull();
    expect(amountCents('1.001')).toBeNull();
    expect(amountCents('1.2.3')).toBeNull();
    expect(amountCents('1000000.01')).toBeNull();
    expect(amountCents('1000000')).toBe(100_000_000);
    expect(centsToAmount(3030)).toBe('30.30');
    expect(centsToAmount(-5)).toBe('-0.05');
  });

  it('counts another currency at the company rate, and leaves one with no rate out', () => {
    const rates = exchangeRatesFrom([
      { code: 'USD', label: 'دولار', rate: '3.7' },
      { code: 'JOD', label: 'دينار', rate: null },
    ]);
    expect(rates).toEqual({ USD: '3.7' });
    expect(inShekelsCents('20', rates.USD!)).toBe(7400);
  });

  it('rounds a foreign amount half up to the agora, as the server records it', () => {
    expect(inShekelsCents('2.5', '3.53')).toBe(883);
    expect(inShekelsCents('1', '8.825')).toBe(883);
    expect(inShekelsCents('abc', '3.5')).toBeNull();
  });

  it('keeps the keypad to two decimals and ten characters', () => {
    let amount = '';
    for (const key of ['0', '7', '.', '2', '5', '9']) {
      amount = enterAmountKey(amount, key);
    }
    expect(amount).toBe('7.25');
    expect(enterAmountKey(amount, 'delete')).toBe('7.2');
    amount = '';
    for (let index = 0; index < 12; index++) {
      amount = enterAmountKey(amount, '9');
    }
    expect(amount).toBe('9999999999');
  });

  it('shows money grouped with two decimals, and reads Arabic digits', () => {
    expect(formatMoney('1250.5')).toBe('1,250.50');
    expect(formatMoney('-1234567')).toBe('-1,234,567');
    expect(formatMoney(0)).toBe('0');
    expect(formatMoney('58.234')).toBe('58.23');
    expect(latinDigits('١٢٣٫٥')).toBe('123.5');
  });
});
