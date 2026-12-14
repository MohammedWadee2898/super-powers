// Node's built-in SQLite, behind the same methods the app uses from expo-sqlite,
// so the queue and its migrations run on a real SQLite under Jest.
import { migrate } from '@/db/database';
import type { Db, SqlValue } from '@/db/types';

interface Statement {
  run(...params: SqlValue[]): unknown;
  all(...params: SqlValue[]): unknown[];
  get(...params: SqlValue[]): unknown;
}

interface NodeSqlite {
  exec(source: string): void;
  prepare(source: string): Statement;
}

// Node's own module (no @types/node in this app).
// eslint-disable-next-line @typescript-eslint/no-require-imports
const { DatabaseSync } = require('node:sqlite') as { DatabaseSync: new (path: string) => NodeSqlite };

export async function memoryDb(): Promise<Db> {
  const sqlite = new DatabaseSync(':memory:');
  let depth = 0;
  const db: Db = {
    async execAsync(source) {
      sqlite.exec(source);
    },
    async runAsync(source, ...params: SqlValue[]) {
      return sqlite.prepare(source).run(...params);
    },
    async getAllAsync<T>(source: string, ...params: SqlValue[]) {
      return sqlite.prepare(source).all(...params) as T[];
    },
    async getFirstAsync<T>(source: string, ...params: SqlValue[]) {
      return (sqlite.prepare(source).get(...params) as T | undefined) ?? null;
    },
    async withTransactionAsync(task) {
      const savepoint = `sp${depth++}`;
      sqlite.exec(`SAVEPOINT ${savepoint}`);
      try {
        await task();
        sqlite.exec(`RELEASE ${savepoint}`);
      } catch (error) {
        sqlite.exec(`ROLLBACK TO ${savepoint}; RELEASE ${savepoint}`);
        throw error;
      } finally {
        depth--;
      }
    },
  };
  await migrate(db);
  return db;
}
