import { beforeEach, describe, expect, it, jest } from '@jest/globals';
import { fireEvent, screen, waitFor } from '@testing-library/react-native';
import { useLocalSearchParams } from 'expo-router';

import CashBoxScreen from '../app/(app)/cash-box';
import BranchCashBoxesScreen from '../app/(app)/cash-boxes/branch';
import BankAuditScreen from '../app/(app)/cash-boxes/entries/[entry]';
import LedgerScreen from '../app/(app)/manage/ledger';
import ReceivablesScreen from '../app/(app)/manage/receivables';
import TransactionAuditScreen from '../app/(app)/manage/transaction-audit';
import type { BranchBox, BranchCashBoxes } from '@/api/adminTypes';
import { periodToApprove, receivableByType, sendBoxAction } from '@/cashBoxes/actions';
import { openDatabase } from '@/db/database';
import { fakeApi } from './support/fakeApi';
import { memoryDb } from './support/memoryDb';
import { me, mockServer, renderScreen, signedIn } from './support/screens';

jest.mock('@/db/database', () => ({ ...jest.requireActual<object>('@/db/database'), openDatabase: jest.fn() }));

beforeEach(async () => {
  jest.mocked(openDatabase).mockResolvedValue(await memoryDb());
  signedIn();
});

const page = { meta: { current_page: 1, last_page: 1, per_page: 25, total: 1 } };

function box(id: number, overrides: Partial<BranchBox> = {}): BranchBox {
  return { id, number: `C-${id}`, type: 'cash', status: 'closed', stage: 'بانتظار الاستلام', person: 'المحصّل', totals: { ILS: '120.00' }, can_receive: true, can_audit: false, payments: [], ...overrides };
}

function branch(boxes: BranchBox[], access: BranchCashBoxes['access'] = { receive: true }, extra: Partial<BranchCashBoxes> = {}): BranchCashBoxes {
  return { branch: { id: 1, name: 'فرع غزة' }, started: true, place: 'open', week: '2026-12-10', counts: {}, access, boxes, period_audit: null, ...extra };
}

describe('branch cash-box actions (rules)', () => {
  it('sends each action to its endpoint with its operation_id', async () => {
    const { api, request } = fakeApi(() => ({ status: 'saved', message: 'تم.' }));
    await sendBoxAction(api, 1, { kind: 'receive', boxId: 5, label: 'x', operation_id: 'op-1' });
    await sendBoxAction(api, 1, { kind: 'receive-type', type: 'cash', boxIds: [5, 6], operation_id: 'op-2' });
    await sendBoxAction(api, 1, { kind: 'electronic', entryId: 9, status: 'missing', amount: '1', operation_id: 'op-3' });
    await sendBoxAction(api, 1, { kind: 'audit', boxId: 5, label: 'x', operation_id: 'op-4' });
    await sendBoxAction(api, 1, { kind: 'period', week: '2026-12-10', boxIds: [5], snapshot: 'abc', operation_id: 'op-5' });

    expect(request.mock.calls.map(([path, options]) => [path, options.body])).toEqual([
      ['branches/1/cash-boxes/actions/receive', { operation_id: 'op-1', record: 5 }],
      ['branches/1/cash-boxes/actions/receive-type', { operation_id: 'op-2', type: 'cash', box_ids: [5, 6] }],
      ['branches/1/cash-boxes/actions/electronic', { operation_id: 'op-3', record: 9, status: 'missing' }],
      ['cash-boxes/5/audit', { operation_id: 'op-4', confirmed: true }],
      ['period-audits', { operation_id: 'op-5', branch_id: 1, week: '2026-12-10', box_ids: [5], snapshot: 'abc', confirmed: true }],
    ]);
  });

  it('groups receivable boxes by type, and offers the period audit only with the right', () => {
    expect(receivableByType([box(1), box(2), box(3, { type: 'bank_transfer' }), box(4, { can_receive: false })])).toEqual([{ type: 'cash', boxIds: [1, 2] }]);
    const period = { box_ids: [1], snapshot: 's', boxes: 1, transfers: 0, exceptions: 0, debit: '0.00', credit: '0.00' };
    expect(periodToApprove(branch([], { approve_period: true }, { period_audit: period }))).toEqual({ kind: 'period', week: '2026-12-10', boxIds: [1], snapshot: 's' });
    expect(periodToApprove(branch([], { approve_period: false }, { period_audit: period }))).toBeNull();
  });
});

describe('branch cash boxes (M07, M09)', () => {
  it('receives a box after confirmation', async () => {
    const posts: unknown[] = [];
    mockServer({
      'GET branches/1/cash-boxes': () => ({ body: branch([box(5)]) }),
      'POST branches/1/cash-boxes/actions/receive': (body) => {
        posts.push(body);
        return { body: { status: 'saved', message: 'تم.' } };
      },
    });

    await renderScreen(<BranchCashBoxesScreen />);
    await fireEvent.press(await screen.findByRole('button', { name: 'استلام الصندوق' }));
    expect(posts).toEqual([]);
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد' }));

    expect(await screen.findByText('تم حفظ الإجراء.')).toBeOnTheScreen();
    expect(posts).toEqual([{ operation_id: expect.any(String), record: 5 }]);
  });

  it('shows the boxes without keys the answer does not allow', async () => {
    mockServer({ 'GET branches/1/cash-boxes': () => ({ body: branch([box(5, { can_receive: false })], {}) }) });

    await renderScreen(<BranchCashBoxesScreen />);

    expect(await screen.findByText('المسؤول: المحصّل')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'استلام الصندوق' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'اعتماد تدقيق الصندوق' })).toBeNull();
  });

  it('shows the place the server answered (closed-only users)', async () => {
    mockServer({ 'GET branches/1/cash-boxes': () => ({ body: branch([], {}, { place: 'closed' }) }) });

    await renderScreen(<BranchCashBoxesScreen />);

    await waitFor(() => expect(screen.getByRole('radio', { name: 'المغلقة' }).props.accessibilityState.selected).toBe(true));
  });

  it('asks for a work branch first', async () => {
    signedIn(me({ work_branch: { current: null } }));
    mockServer({});

    await renderScreen(<BranchCashBoxesScreen />);

    expect(screen.getByText('اختر فرع العمل من شاشة الحساب أولًا.')).toBeOnTheScreen();
  });
});

describe('transfer audit (M09)', () => {
  const audit = { entry_id: 9, recorded_amount: '100.00', currency: 'ILS', bank_amount: null, posted: false, subscription: { id: 1, full_name: 'محمد سالم', account_number: 'A-100' }, can_save: true };

  it('saves the bank amount after confirmation', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ entry: '9' });
    const posts: unknown[] = [];
    mockServer({
      'GET cash-box-entries/9/bank-audit': () => ({ body: audit }),
      'POST cash-box-entries/9/bank-audit': (body) => {
        posts.push(body);
        return { body: { entry_id: 9, bank_amount: '95.00', difference: '-5.00', posted: false } };
      },
    });

    await renderScreen(<BankAuditScreen />);
    await fireEvent.changeText(await screen.findByLabelText('المبلغ الواصل للبنك'), '95');
    await fireEvent.changeText(screen.getByLabelText('سبب الفرق (إن وُجد)'), 'عمولة');
    await fireEvent.press(screen.getByRole('button', { name: 'حفظ التدقيق' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد' }));

    expect(await screen.findByText(/حُفظ التدقيق/)).toBeOnTheScreen();
    expect(posts).toEqual([{ operation_id: expect.any(String), bank_amount: '95', reason: 'عمولة', revision: null }]);
  });

  it('is read only without the right to save', async () => {
    jest.mocked(useLocalSearchParams).mockReturnValue({ entry: '9' });
    mockServer({ 'GET cash-box-entries/9/bank-audit': () => ({ body: { ...audit, can_save: false } }) });

    await renderScreen(<BankAuditScreen />);

    expect(await screen.findByText('يمكنك عرض التدقيق فقط.')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'حفظ التدقيق' })).toBeNull();
  });
});

describe('my cash boxes (M08)', () => {
  const mine = {
    started: true,
    boxes: [{ id: 3, number: 'C-3', type: 'cash', status: 'received', stage: 'received', totals: { ILS: '50.00' }, can_confirm: true, payments: [] }],
    debts: [],
    notes: [{ id: 4, cash_box_id: 3, body: 'نقص 5 شيكل.', status: 'open', can_reply: true }],
  };

  it('confirms a box and replies to a note with the actions screen', async () => {
    signedIn(me({ screens: [{ key: 'cash_boxes.mine', phase: '5a' }, { key: 'cash_boxes.mine_actions', phase: '5b' }] }));
    const posts: [string, unknown][] = [];
    mockServer({
      'GET cash-boxes/mine': () => ({ body: mine }),
      'POST cash-boxes/3/confirm': (body) => {
        posts.push(['confirm', body]);
        return { body: { status: 'saved', message: 'تم.' } };
      },
      'POST audit-notes/4/reply': (body) => {
        posts.push(['reply', body]);
        return { body: { status: 'saved', message: 'تم.' } };
      },
    });

    await renderScreen(<CashBoxScreen />);
    await fireEvent.press(await screen.findByRole('button', { name: 'تأكيد إغلاق الصندوق' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد' }));
    await screen.findByText('تم حفظ الإجراء.');
    await fireEvent.changeText(screen.getByLabelText('ردّك على ملاحظة التدقيق'), 'سلّمت الفرق.');
    await fireEvent.press(screen.getByRole('button', { name: 'إرسال' }));
    await fireEvent.press(screen.getByRole('button', { name: 'تأكيد' }));

    await waitFor(() => expect(posts).toHaveLength(2));
    expect(posts).toEqual([
      ['confirm', { operation_id: expect.any(String) }],
      ['reply', { operation_id: expect.any(String), body: 'سلّمت الفرق.' }],
    ]);
  });

  it('only views the boxes without the actions screen', async () => {
    signedIn(me({ screens: [{ key: 'cash_boxes.mine', phase: '5a' }] }));
    mockServer({ 'GET cash-boxes/mine': () => ({ body: mine }) });

    await renderScreen(<CashBoxScreen />);

    expect(await screen.findByText('نقص 5 شيكل.')).toBeOnTheScreen();
    expect(screen.queryByRole('button', { name: 'تأكيد إغلاق الصندوق' })).toBeNull();
    expect(screen.queryByLabelText('ردّك على ملاحظة التدقيق')).toBeNull();
  });
});

describe('reports lists (M10, M11, M12)', () => {
  it('shows the ledger totals and lines', async () => {
    mockServer({
      'GET ledger': () => ({
        body: {
          ...page,
          data: [{ id: 1, day: '2026-12-14', time: '10:00', subscription_id: 1, subscription_name: 'محمد سالم', subscription_account_number: 'A-100', type_label: 'دفعة', is_credit: true, is_cancelled: false, recorded_by_name: 'أبو أحمد', amount: '30.00', voucher_number: 'V-9' }],
          totals: { charged: '100.00', debit_count: 1, credited: '30.00', credit_count: 1, net: '70.00', cancelled: '0.00' },
          opening_balance: '0.00',
        },
      }),
    });

    await renderScreen(<LedgerScreen />);

    expect((await screen.findAllByLabelText('محمد سالم، دفعة'))[0]).toBeOnTheScreen();
    expect(screen.getByLabelText('المقبوض: 30.00')).toBeOnTheScreen();
  });

  it('shows the debts by age', async () => {
    const server = mockServer({
      'GET receivables': () => ({
        body: {
          ...page,
          data: [{ subscription_id: 1, full_name: 'محمد سالم', account_number: 'A-100', phone: null, status_label: 'نشط', balance: '70.00', oldest_days: 40, last_payment_days: null }],
          summary: { total: '70.00', count: 1, average: '70.00', largest: '70.00' },
          buckets: [{ key: '31_60', label: '31–60 يومًا', amount: '70.00', count: 1, share: 100 }],
          collection: { collection_rate: 30 },
        },
      }),
    });

    await renderScreen(<ReceivablesScreen />);
    expect(await screen.findByText('محمد سالم')).toBeOnTheScreen();
    await fireEvent.press(screen.getByRole('radio', { name: 'أكثر من 60 يومًا' }));

    await waitFor(() => expect(server.mock.calls.some(([url]) => String(url).includes('age=60'))).toBe(true));
  });

  it('shows the transaction audit with its kinds', async () => {
    mockServer({
      'GET transaction-audit': () => ({
        body: {
          ...page,
          data: [{ key: 'c-1', kind: 'cancellation', kind_label: 'إلغاء', day: '2026-12-14', time: '11:00', user_name: 'المدير', subscription: { full_name: 'محمد سالم' }, lines: [{ label: 'دفعة', amount: '30.00' }], sensitive: true, sensitive_reason: 'إلغاء بعد الإغلاق' }],
          counts: { cancellation: 1 },
          kinds: [{ key: 'cancellation', label: 'إلغاء' }],
          impact_summary: { net: '-30.00', users: 1, sensitive: 1, cancelled: '30.00' },
        },
      }),
    });

    await renderScreen(<TransactionAuditScreen />);

    expect(await screen.findByLabelText('إلغاء، محمد سالم')).toBeOnTheScreen();
    expect(screen.getByRole('radio', { name: 'إلغاء (1)' })).toBeOnTheScreen();
  });
});
