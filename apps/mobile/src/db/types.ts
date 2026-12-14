/** A value SQLite stores; booleans are kept as 0/1. */
export type SqlValue = string | number | null;

/**
 * The part of expo-sqlite's database the app uses. Tests pass an in-memory
 * SQLite with the same methods (Node's built-in node:sqlite).
 */
export interface Db {
  execAsync(source: string): Promise<void>;
  runAsync(source: string, ...params: SqlValue[]): Promise<unknown>;
  getAllAsync<T>(source: string, ...params: SqlValue[]): Promise<T[]>;
  getFirstAsync<T>(source: string, ...params: SqlValue[]): Promise<T | null>;
  withTransactionAsync(task: () => Promise<void>): Promise<void>;
}
