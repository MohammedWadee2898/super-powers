import type { Db } from './types';

/** Keys of the droppable caches (MOBILE-APP.md 6.1). */
export type CacheKey = 'me' | 'roster' | `subscriber:${number}` | 'last_subscriber' | `dashboard:${number}`;

export async function readCache<T>(db: Db, key: CacheKey): Promise<{ value: T; savedAt: string } | null> {
  const row = await db.getFirstAsync<{ value: string; saved_at: string }>('SELECT value, saved_at FROM cache WHERE key = ?', key);
  if (!row) {
    return null;
  }
  try {
    return { value: JSON.parse(row.value) as T, savedAt: row.saved_at };
  } catch {
    return null;
  }
}

export async function writeCache(db: Db, key: CacheKey, value: unknown): Promise<void> {
  await db.runAsync(
    'INSERT INTO cache (key, value, saved_at) VALUES (?, ?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value, saved_at = excluded.saved_at',
    key,
    JSON.stringify(value),
    new Date().toISOString(),
  );
}

/** The saved dashboards (one per period), which belong to the work branch they were made for. */
export async function clearSavedDashboards(db: Db): Promise<void> {
  await db.runAsync("DELETE FROM cache WHERE key LIKE 'dashboard:%'");
}

export async function deleteCache(db: Db, key: CacheKey): Promise<void> {
  await db.runAsync('DELETE FROM cache WHERE key = ?', key);
}

/** A signed-out phone keeps no one's data but the queue and unconfirmed money. */
export async function clearCaches(db: Db): Promise<void> {
  await db.runAsync('DELETE FROM cache');
}
