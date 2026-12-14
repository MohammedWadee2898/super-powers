import { useCallback, useMemo, useRef } from 'react';

/**
 * Runs a task at most once at a time: a second tap while it runs does
 * nothing, so it never makes a second operation_id. A task that resolves
 * `true` (a payment recorded) keeps the lock until `release()` (a new payment
 * started), so a late tap on the old form does nothing either.
 */
export function useOneAtATime() {
  const running = useRef(false);
  const run = useCallback(async (task: () => Promise<boolean | void>): Promise<void> => {
    if (running.current) {
      return;
    }
    running.current = true;
    let keep = false;
    try {
      keep = (await task()) === true;
    } finally {
      running.current = keep;
    }
  }, []);
  const release = useCallback(() => {
    running.current = false;
  }, []);
  return useMemo(() => ({ run, release }), [run, release]);
}
