import { randomUUID } from 'expo-crypto';

/** A new operation_id (UUID v4), made once when a write is saved and kept for every retry. */
export function newOperationId(): string {
  return randomUUID();
}
