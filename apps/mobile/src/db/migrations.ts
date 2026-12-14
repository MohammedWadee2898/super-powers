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
  // Caches that may be dropped at any time: the last /me, the reading roster,
  // the last subscriber page opened (owner decision D4).
  `CREATE TABLE IF NOT EXISTS cache (
     key TEXT PRIMARY KEY,
     value TEXT NOT NULL,
     saved_at TEXT NOT NULL
   );
   CREATE TABLE IF NOT EXISTS reading_queue (
     operation_id TEXT PRIMARY KEY,
     user_id INTEGER NOT NULL,
     subscription_id INTEGER NOT NULL,
     week_start TEXT NOT NULL,
     current_reading TEXT NOT NULL,
     notes TEXT,
     assignment_id INTEGER,
     assignment_authorization TEXT,
     captured_at TEXT NOT NULL,
     review TEXT,
     state TEXT NOT NULL DEFAULT 'ready' CHECK (state IN ('ready', 'uncertain', 'error')),
     sync_error TEXT,
     created_at TEXT NOT NULL
   );
   CREATE TABLE IF NOT EXISTS reading_drafts (
     subscription_id INTEGER NOT NULL,
     week_start TEXT NOT NULL,
     value TEXT NOT NULL,
     PRIMARY KEY (subscription_id, week_start)
   );
   CREATE TABLE IF NOT EXISTS pending_money (
     operation_id TEXT PRIMARY KEY,
     user_id INTEGER NOT NULL,
     kind TEXT NOT NULL,
     subscription_id INTEGER,
     path TEXT NOT NULL,
     request TEXT NOT NULL,
     summary TEXT NOT NULL,
     context TEXT,
     saved_at TEXT NOT NULL
   );`,
  // Drafts belong to one user (and are cleared when the company changes), so
  // a draft never pre-fills another user's or company's subscriber with the
  // same id. Old drafts had no owner; they are dropped (drafts may be).
  `DROP TABLE IF EXISTS reading_drafts;
   CREATE TABLE reading_drafts (
     user_id INTEGER NOT NULL,
     subscription_id INTEGER NOT NULL,
     week_start TEXT NOT NULL,
     value TEXT NOT NULL,
     PRIMARY KEY (user_id, subscription_id, week_start)
   );`,
  // Online admin writes (approvals, cash-box actions, disconnection warnings…)
  // whose answer was lost: kept with their operation_id and body until the
  // server answers, so leaving the screen never makes a second operation.
  `CREATE TABLE IF NOT EXISTS pending_writes (
     operation_id TEXT PRIMARY KEY,
     user_id INTEGER NOT NULL,
     scope TEXT NOT NULL,
     body TEXT NOT NULL,
     saved_at TEXT NOT NULL
   );`,
];
