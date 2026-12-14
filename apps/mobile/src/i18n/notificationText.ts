import { ACTION_MESSAGES } from './actionMessages';

/** A notification in words: what was done, and on what. */
export function notificationText(action: string | null, subject: string | null | undefined): { title: string; detail: string | null } {
  const message = action ? ACTION_MESSAGES[action] : undefined;
  if (message) {
    return { title: message, detail: subject ?? null };
  }
  return { title: subject ?? action ?? '—', detail: null };
}
