import { useState } from 'react';

import { newOperationId } from '@/lib/ids';
import { sendIdempotent } from '@/sync/idempotent';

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
 */
export function useOnlineWrite<Body extends object, Result>(send: (body: Body & { operation_id: string }) => Promise<Result>, options: { onDone?: (result: Result) => void | Promise<void> } = {}) {
  const [phase, setPhase] = useState<WritePhase>('idle');
  const [pending, setPending] = useState<(Body & { operation_id: string }) | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<Result | null>(null);
  const oneAtATime = useOneAtATime();

  function ask(body: Body) {
    if (phase === 'sending' || phase === 'uncertain') {
      return;
    }
    setPending({ ...body, operation_id: newOperationId() });
    setError(null);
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
      const outcome = await sendIdempotent(() => send(pending));
      if (outcome.status === 'done') {
        setPending(null);
        setResult(outcome.result);
        setPhase('idle');
        await options.onDone?.(outcome.result);
      } else if (outcome.status === 'refused') {
        setPending(null);
        setError(outcome.error.message);
        setPhase('idle');
      } else {
        setError(outcome.error ? `${outcome.error.message}\n${UNCERTAIN_WRITE_MESSAGE}` : UNCERTAIN_WRITE_MESSAGE);
        setPhase('uncertain');
      }
    });
  }

  return { phase, pending, error, result, ask, confirm, cancel, dismiss, busy: phase === 'sending', clearResult: () => setResult(null) };
}
