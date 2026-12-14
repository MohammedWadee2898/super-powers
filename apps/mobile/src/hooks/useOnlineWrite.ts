import { useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';

import { openDatabase } from '@/db/database';
import { newOperationId } from '@/lib/ids';
import { sendIdempotent } from '@/sync/idempotent';
import { findWrite, forgetWrite, saveWrite } from '@/sync/pendingWrites';

import { localKeys, useUserId } from './field';
import { useOneAtATime } from './useOneAtATime';

export const UNCERTAIN_WRITE_MESSAGE = 'تعذّر التأكد من تنفيذ العملية. أعد المحاولة بنفس البيانات، أو تحقّق منها قبل طلبها من جديد.';

export type WritePhase = 'idle' | 'confirming' | 'sending' | 'uncertain';

/**
 * An online-only admin write (an approval, a cash-box action, a warning):
 * `ask` shows what will happen, `confirm` sends it. The operation_id is made
 * once when the action is asked for and kept, with the very same body, until
 * the server answers it or refuses it for good (422, 409
 * operation_conflict); an answer that proves nothing leaves it "uncertain",
 * to be sent again as it is or dismissed. A second tap does nothing.
 *
 * With a `scope` (the screen and what it is about, e.g. `disconnection:4`)
 * the write is saved on the phone before it is sent, so leaving the screen
 * or closing the app and coming back resumes the same uncertain write instead
 * of making a second operation.
 */
export function useOnlineWrite<Body extends object, Result>(
  send: (body: Body & { operation_id: string }) => Promise<Result>,
  options: { onDone?: (result: Result) => void | Promise<void>; scope?: string } = {},
) {
  const { scope } = options;
  const userId = useUserId();
  const queryClient = useQueryClient();
  const [phase, setPhase] = useState<WritePhase>('idle');
  const [pending, setPending] = useState<(Body & { operation_id: string }) | null>(null);
  const [error, setError] = useState<string | null>(null);
  /** A 422's reasons by field (the form shows each under its field). */
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const [result, setResult] = useState<Result | null>(null);
  const oneAtATime = useOneAtATime();

  // A write of this screen sent before without a settling answer comes back as it was.
  useEffect(() => {
    if (!scope || userId === null) {
      return;
    }
    let cancelled = false;
    void openDatabase()
      .then((db) => findWrite<Body & { operation_id: string }>(db, userId, scope))
      .then((kept) => {
        if (!cancelled && kept) {
          setPending(kept.body);
          setError(UNCERTAIN_WRITE_MESSAGE);
          setPhase('uncertain');
        }
      });
    return () => {
      cancelled = true;
    };
  }, [scope, userId]);

  async function forgetKept(operationId: string) {
    if (scope) {
      await forgetWrite(await openDatabase(), operationId);
      await queryClient.invalidateQueries({ queryKey: localKeys.pendingWrites });
    }
  }

  function ask(body: Body) {
    if (phase === 'sending' || phase === 'uncertain') {
      return;
    }
    setPending({ ...body, operation_id: newOperationId() });
    setError(null);
    setFieldErrors({});
    setPhase('confirming');
  }

  function cancel() {
    if (phase === 'confirming') {
      setPending(null);
      setPhase('idle');
    }
  }

  /** After an uncertain answer, once the user checked: forget the action. */
  function dismiss() {
    if (phase === 'uncertain') {
      if (pending) {
        void forgetKept(pending.operation_id);
      }
      setPending(null);
      setError(null);
      setPhase('idle');
    }
  }

  function confirm() {
    return oneAtATime.run(async () => {
      if (!pending) {
        return;
      }
      setPhase('sending');
      if (scope && userId !== null) {
        await saveWrite(await openDatabase(), { operation_id: pending.operation_id, user_id: userId, scope, body: pending, saved_at: new Date().toISOString() });
        await queryClient.invalidateQueries({ queryKey: localKeys.pendingWrites });
      }
      const outcome = await sendIdempotent(() => send(pending));
      if (outcome.status !== 'uncertain') {
        await forgetKept(pending.operation_id);
      }
      if (outcome.status === 'done') {
        setPending(null);
        setResult(outcome.result);
        setPhase('idle');
        await options.onDone?.(outcome.result);
      } else if (outcome.status === 'refused') {
        setPending(null);
        setError(outcome.error.message);
        setFieldErrors(outcome.error.fieldErrors);
        setPhase('idle');
      } else {
        setError(outcome.error ? `${outcome.error.message}\n${UNCERTAIN_WRITE_MESSAGE}` : UNCERTAIN_WRITE_MESSAGE);
        setPhase('uncertain');
      }
    });
  }

  return { phase, pending, error, fieldErrors, result, ask, confirm, cancel, dismiss, busy: phase === 'sending', clearResult: () => setResult(null) };
}
