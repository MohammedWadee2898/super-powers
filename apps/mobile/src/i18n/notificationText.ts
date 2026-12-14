import { ACTION_MESSAGES } from './actionMessages';

/**
 * A notification in words: what was done, and on what. The server's `label`
 * comes first; an older server without it falls back to this build's copy
 * of the website's messages, then to the subject alone.
 */
export function notificationText(notification: { action: string | null; label?: string | null; subject?: string | null }): { title: string; detail: string | null } {
  const { action, label, subject } = notification;
  const message = label || (action ? ACTION_MESSAGES[action] : undefined);
  if (message) {
    return { title: message, detail: subject ?? null };
  }
  return { title: subject ?? action ?? '—', detail: null };
}
