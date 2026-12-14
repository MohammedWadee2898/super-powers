import { useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';

import { appApi } from '@/api/appClient';
import { openDatabase } from '@/db/database';
import { newOperationId } from '@/lib/ids';
import { findPendingMoney, forgetPendingMoney, submitMoney, type MoneyKind, type PendingMoney } from '@/sync/moneySubmitter';

import { localKeys, useUserId } from './field';
import { useOneAtATime } from './useOneAtATime';
import { UNCERTAIN_WRITE_MESSAGE, type WritePhase } from './useOnlineWrite';

/**
 * A money write (charge, discount, clearing) or an SMS for one subscriber,
 * confirmed before it is sent and kept on the phone (pending_money) until the
 * server records it or refuses it for good, so a lost answer is sent again
 * as it was, even after the app was closed (MOBILE-APP.md 6.3).
 */
export function useKeptMoney<Request extends object, Result>(kind: MoneyKind, subscriptionId: number, options: { onDone?: (result: Result) => void | Promise<void> } = {}) {
  const userId = useUserId();
  const queryClient = useQueryClient();
  const [phase, setPhase] = useState<WritePhase>('idle');
  const [pending, setPending] = useState<PendingMoney<Request & { operation_id: string }> | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [result, setResult] = useState<Result | null>(null);
  /** The fields the last refusal named, with the server's messages (and confirmations it asks for, such as confirm_over_balance). */
  const [fieldErrors, setFieldErrors] = useState<Record<string, string[]>>({});
  const oneAtATime = useOneAtATime();

  // One sent before without an answer comes back as it was sent.
  useEffect(() => {
    if (userId === null) {
      return;
    }
    let cancelled = false;
    void openDatabase()
      .then((db) => findPendingMoney(db, userId, kind, subscriptionId))
      .then((kept) => {
        if (!cancelled && kept) {
          setPending(kept as PendingMoney<Request & { operation_id: string }>);
          setError(UNCERTAIN_WRITE_MESSAGE);
          setPhase('uncertain');
        }
      });
    return () => {
      cancelled = true;
    };
  }, [userId, kind, subscriptionId]);

  function ask({ path, request, summary, context = null }: { path: string; request: Request; summary: string; context?: Record<string, unknown> | null }) {
    if (userId === null || phase === 'sending' || phase === 'uncertain') {
      return;
    }
    const operationId = newOperationId();
    setPending({ operation_id: operationId, user_id: userId, kind, subscription_id: subscriptionId, path, request: { ...request, operation_id: operationId }, summary, context, saved_at: new Date().toISOString() });
    setError(null);
    setResult(null);
    setFieldErrors({});
    setPhase('confirming');
  }

  function cancel() {
    if (phase === 'confirming') {
      setPending(null);
      setPhase('idle');
    }
  }

  async function dismiss() {
    if (phase === 'uncertain' && pending) {
      await forgetPendingMoney(await openDatabase(), pending.operation_id);
      setPending(null);
      setError(null);
      setPhase('idle');
      await queryClient.invalidateQueries({ queryKey: localKeys.pendingMoney });
    }
  }

  function confirm() {
    return oneAtATime.run(async () => {
      if (!pending) {
        return;
      }
      setPhase('sending');
      const outcome = await submitMoney<Result>(await openDatabase(), appApi(), pending);
      await queryClient.invalidateQueries({ queryKey: localKeys.pendingMoney });
      if (outcome.status === 'recorded') {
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

  return { phase, pending, error, result, fieldErrors, refusedFields: Object.keys(fieldErrors), ask, confirm, cancel, dismiss: () => void dismiss(), busy: phase === 'sending' };
}
