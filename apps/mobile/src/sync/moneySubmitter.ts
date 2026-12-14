import type { ApiClient } from '@/api/client';
import { ApiError } from '@/api/errors';
import type { Db } from '@/db/types';

/**
 * Money is never taken offline, but a request is saved before it is sent, so
 * an answer lost on the way can be sent again exactly as it was, with the same
 * operation_id (MOBILE-APP.md 6.3, ported from payment_form.dart submit).
 */

export type MoneyKind = 'payment' | 'split';

/** A money request kept on the phone until the server records or refuses it (pending_money). */
export interface PendingMoney<Request extends { operation_id: string } = { operation_id: string }> {
  operation_id: string;
  user_id: number;
  kind: MoneyKind;
  subscription_id: number | null;
  /** The path it is POSTed to, relative to api_base_url. */
  path: string;
  /** The body, exactly as it is sent every time. */
  request: Request;
  /** One line for the banners: "دفعة 50 ILS من فلان". */
  summary: string;
  /** What the screen needs to show it again (the subscriber, the split's parts). */
  context: Record<string, unknown> | null;
  saved_at: string;
}

type Row = Omit<PendingMoney, 'request' | 'context'> & { request: string; context: string | null };

function fromRow(row: Row): PendingMoney {
  return { ...row, request: JSON.parse(row.request) as { operation_id: string }, context: row.context ? (JSON.parse(row.context) as Record<string, unknown>) : null };
}

export const UNCONFIRMED_PAYMENT_MESSAGE = 'تعذر تأكيد تسجيل الدفعة. أعد المحاولة من هذه الشاشة بنفس البيانات، أو تحقق من دفعات اليوم قبل إنشاء دفعة أخرى.';

/** The unconfirmed money of one user; another user's stays on the phone but is not theirs to resend. */
export async function listPendingMoney(db: Db, userId: number): Promise<PendingMoney[]> {
  const rows = await db.getAllAsync<Row>('SELECT * FROM pending_money WHERE user_id = ? ORDER BY saved_at', userId);
  return rows.map(fromRow);
}

export async function pendingMoneyCount(db: Db): Promise<number> {
  const row = await db.getFirstAsync<{ count: number }>('SELECT COUNT(*) AS count FROM pending_money');
  return row?.count ?? 0;
}

export async function findPendingMoney(db: Db, userId: number, kind: MoneyKind, subscriptionId: number): Promise<PendingMoney | null> {
  const row = await db.getFirstAsync<Row>(
    'SELECT * FROM pending_money WHERE user_id = ? AND kind = ? AND subscription_id = ? ORDER BY saved_at DESC LIMIT 1',
    userId,
    kind,
    subscriptionId,
  );
  return row ? fromRow(row) : null;
}

async function remember(db: Db, pending: PendingMoney): Promise<void> {
  await db.runAsync(
    `INSERT OR REPLACE INTO pending_money (operation_id, user_id, kind, subscription_id, path, request, summary, context, saved_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)`,
    pending.operation_id,
    pending.user_id,
    pending.kind,
    pending.subscription_id,
    pending.path,
    JSON.stringify(pending.request),
    pending.summary,
    pending.context ? JSON.stringify(pending.context) : null,
    pending.saved_at,
  );
}

/** "Discard" after the collector checked today's payments. */
export async function forgetPendingMoney(db: Db, operationId: string): Promise<void> {
  await db.runAsync('DELETE FROM pending_money WHERE operation_id = ?', operationId);
}

export type MoneyOutcome<Result> =
  | { status: 'recorded'; result: Result }
  /** No answer, a 5xx or an unreadable answer: kept; resend the same request. */
  | { status: 'unconfirmed' }
  /** Refused (4xx, 409 included): forgotten; a corrected request gets a new operation_id. */
  | { status: 'refused'; error: ApiError };

/** Saves the request, then sends it; sending it again sends the very same body. */
export async function submitMoney<Result>(db: Db, api: ApiClient, pending: PendingMoney): Promise<MoneyOutcome<Result>> {
  await remember(db, pending);
  try {
    const result = await api.request<Result>(pending.path, { method: 'POST', body: pending.request });
    await forgetPendingMoney(db, pending.operation_id);
    return { status: 'recorded', result };
  } catch (caught) {
    const error = caught instanceof ApiError ? caught : ApiError.network();
    if (error.isUncertain) {
      return { status: 'unconfirmed' };
    }
    await forgetPendingMoney(db, pending.operation_id);
    return { status: 'refused', error };
  }
}
