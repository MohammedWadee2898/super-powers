import { migrate } from './migrate';
import type { Db } from './types';

export { migrate } from './migrate';

const DATABASE_NAME = 'field.db';

let opening: Promise<Db> | null = null;

/**
 * The web app's database: the same SQLite, schema and queries as on the
 * phone, so the readings and money rules (an operation_id kept until a
 * definitive refusal) are the same code. expo-sqlite and its WebAssembly are
 * only fetched when the database is first opened, not with the first page.
 * Where the browser keeps no files for the page (a private window), it
 * works in memory for the visit instead of failing.
 */
export function openDatabase(): Promise<Db> {
  opening ??= (async () => {
    const SQLite = await import('expo-sqlite');
    let db: Db;
    try {
      db = await SQLite.openDatabaseAsync(DATABASE_NAME);
    } catch {
      db = await SQLite.openDatabaseAsync(':memory:');
    }
    await db.execAsync('PRAGMA foreign_keys = ON;');
    await migrate(db);
    return db;
  })();
  return opening;
}
