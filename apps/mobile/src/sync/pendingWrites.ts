import type { Db } from '@/db/types';

/**
 * An online admin write sent without a settling answer (pending_writes): the
 * body exactly as sent, operation_id included, kept for the screen it belongs
 * to (`scope`, e.g. `disconnection:4`) until the server answers or the user
 * dismisses it after checking.
 */
export interface PendingWrite<Body extends { operation_id: string } = { operation_id: string }> {
  operation_id: string;
  user_id: number;
  scope: string;
  body: Body;
  saved_at: string;
}

export async function saveWrite(db: Db, write: PendingWrite): Promise<void> {
  await db.runAsync(
    'INSERT OR REPLACE INTO pending_writes (operation_id, user_id, scope, body, saved_at) VALUES (?, ?, ?, ?, ?)',
    write.operation_id,
    write.user_id,
    write.scope,
    JSON.stringify(write.body),
    write.saved_at,
  );
}

export async function forgetWrite(db: Db, operationId: string): Promise<void> {
  await db.runAsync('DELETE FROM pending_writes WHERE operation_id = ?', operationId);
}

/** The kept write of this user on this screen, if any. */
export async function findWrite<Body extends { operation_id: string }>(db: Db, userId: number, scope: string): Promise<PendingWrite<Body> | null> {
  const row = await db.getFirstAsync<{ operation_id: string; user_id: number; scope: string; body: string; saved_at: string }>(
    'SELECT * FROM pending_writes WHERE user_id = ? AND scope = ? ORDER BY saved_at DESC LIMIT 1',
    userId,
    scope,
  );
  return row ? { ...row, body: JSON.parse(row.body) as Body } : null;
}

export async function pendingWriteCount(db: Db): Promise<number> {
  const row = await db.getFirstAsync<{ count: number }>('SELECT COUNT(*) AS count FROM pending_writes');
  return row?.count ?? 0;
}
