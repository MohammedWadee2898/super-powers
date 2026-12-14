/**
 * SQLite migrations, applied in order; PRAGMA user_version records the last one.
 * Rule from MOBILE-APP.md section 6.2: a migration may drop the roster, never
 * the reading queue or unconfirmed money.
 */
export const MIGRATIONS: readonly string[] = [
  `CREATE TABLE IF NOT EXISTS tenant (
     id INTEGER PRIMARY KEY CHECK (id = 1),
     code TEXT NOT NULL,
     name TEXT NOT NULL,
     api_base_url TEXT NOT NULL,
     brand TEXT,
     saved_at TEXT NOT NULL
   );`,
];
