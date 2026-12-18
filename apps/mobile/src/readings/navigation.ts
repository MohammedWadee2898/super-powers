/**
 * Moving through a box's subscribers in reading entry. Only open ones (no
 * reading yet, none queued) take input, so the card always lands on an open
 * subscriber and next/previous skip the ones already read.
 */

/** The nearest open index at or after `from`, else the nearest one before it, else `from` itself (none open). */
export function resolvePosition(open: boolean[], from: number | null): number {
  const start = Math.min(Math.max(from ?? 0, 0), Math.max(open.length - 1, 0));
  const after = open.findIndex((isOpen, index) => index >= start && isOpen);
  if (after !== -1) {
    return after;
  }
  for (let index = start - 1; index >= 0; index--) {
    if (open[index]) {
      return index;
    }
  }
  return start;
}

/** The next open index in the direction of `step` (1 or -1), or null when there is none. */
export function neighbourOpen(open: boolean[], position: number, step: 1 | -1): number | null {
  for (let index = position + step; index >= 0 && index < open.length; index += step) {
    if (open[index]) {
      return index;
    }
  }
  return null;
}
