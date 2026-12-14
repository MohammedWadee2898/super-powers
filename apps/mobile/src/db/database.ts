import * as SQLite from 'expo-sqlite';

import { MIGRATIONS } from './migrations';
import type { Db } from './types';

const DATABASE_NAME = 'field.db';

let opening: Promise<Db> | null = null;

/** Brings the schema up to the last migration inside one transaction. */
export async function migrate(db: Db): Promise<void> {
  const row = await db.getFirstAsync<{ user_version: number }>('PRAGMA user_version');
  const current = row?.user_version ?? 0;
  if (current >= MIGRATIONS.length) {
    return;
  }
  await db.withTransactionAsync(async () => {
    for (let version = current; version < MIGRATIONS.length; version++) {
      await db.execAsync(MIGRATIONS[version]);
    }
    await db.execAsync(`PRAGMA user_version = ${MIGRATIONS.length}`);
  });
}

/** The app's one database, opened and migrated once. */
export function openDatabase(): Promise<Db> {
  opening ??= SQLite.openDatabaseAsync(DATABASE_NAME).then(async (db) => {
    await db.execAsync('PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON;');
    await migrate(db);
    return db;
  });
  return opening;
}
