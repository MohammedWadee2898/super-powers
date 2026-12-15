import { MIGRATIONS } from './migrations';
import type { Db } from './types';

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
