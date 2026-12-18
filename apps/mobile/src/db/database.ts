import * as SQLite from 'expo-sqlite';

import { migrate } from './migrate';
import type { Db } from './types';

export { migrate } from './migrate';

const DATABASE_NAME = 'field.db';

let opening: Promise<Db> | null = null;

/** The app's one database, opened and migrated once (database.web.ts is the web app's). */
export function openDatabase(): Promise<Db> {
  opening ??= SQLite.openDatabaseAsync(DATABASE_NAME).then(async (db) => {
    await db.execAsync('PRAGMA journal_mode = WAL; PRAGMA foreign_keys = ON;');
    await migrate(db);
    return db;
  });
  return opening;
}
