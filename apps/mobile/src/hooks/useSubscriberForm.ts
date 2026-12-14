import { useQueryClient } from '@tanstack/react-query';
import { useState } from 'react';

import type { SubscriptionFields, SubscriptionFormOptions, SubscriptionInput } from '@/api/adminTypes';
import { appApi } from '@/api/appClient';
import { ar } from '@/i18n/ar';
import { draftFrom, draftProblems, fieldOf, inputFrom, newDraft, type DraftField, type SubscriberDraft } from '@/subscriptions/form';

import { useOnlineWrite } from './useOnlineWrite';

/**
 * A save as it is kept on the phone: the exact request it was asked as
 * (POST /subscriptions or PUT /subscriptions/{id}) with its body, so a resend
 * goes where the first try went, whatever the screen has loaded since.
 */
export interface SubscriberWrite {
  target: { method: 'POST' | 'PUT'; path: string };
  input: SubscriptionInput;
}

/**
 * A subscriber's form, new or edited: the draft as typed, the form's own
 * checks, then one kept write (useOnlineWrite, scoped to this subscriber so
 * an uncertain save comes back after leaving), and the server's field
 * errors under their fields.
 */
export function useSubscriberForm(form: SubscriptionFormOptions | undefined, existing: SubscriptionFields | null, scope: string) {
  const queryClient = useQueryClient();
  const [changes, setChanges] = useState<Partial<SubscriberDraft>>({});
  const [checked, setChecked] = useState(false);
  const [saved, setSaved] = useState<SubscriptionFields | null>(null);
  const write = useOnlineWrite<SubscriberWrite, { subscription: SubscriptionFields }>(
    ({ target, input, operation_id }) => appApi().request<{ subscription: SubscriptionFields }>(target.path, { method: target.method, body: { ...input, operation_id } }),
    {
      scope,
      onDone: async ({ subscription }) => {
        setSaved(subscription);
        setChanges({});
        setChecked(false);
        await queryClient.invalidateQueries({ queryKey: ['subscription', subscription.id] });
        await queryClient.invalidateQueries({ queryKey: ['subscriber-edit', subscription.id] });
        await queryClient.invalidateQueries({ queryKey: ['browse'] });
      },
    },
  );

  const base = form ? (existing ? draftFrom(existing) : newDraft(form)) : null;
  const draft = base ? { ...base, ...changes } : null;
  const own = draft && form && checked ? draftProblems(draft, form, existing) : {};
  const server: Partial<Record<DraftField, string>> = {};
  let formError: string | null = null;
  for (const [name, messages] of Object.entries(write.fieldErrors)) {
    const target = fieldOf(name);
    if (target === 'form') {
      formError = messages[0] ?? null;
    } else {
      server[target] = messages[0];
    }
  }

  /** A refusal above the form: a reason with no field of its own (the plan's limit), or a pointer to the fields marked below. */
  const refusal = formError ?? (Object.keys(server).length > 0 ? ar.subscriberForm.fixFields : null);

  return {
    draft,
    write,
    saved,
    refusal,
    errors: { ...own, ...server },
    change: (change: Partial<SubscriberDraft>) => {
      setChanges((current) => ({ ...current, ...change }));
      setSaved(null);
    },
    /** Checks the form, then asks to confirm the save; false when something is plainly missing. */
    save: (): boolean => {
      if (!draft || !form) {
        return false;
      }
      setChecked(true);
      if (Object.keys(draftProblems(draft, form, existing)).length > 0) {
        return false;
      }
      write.ask({
        target: existing ? { method: 'PUT', path: `subscriptions/${existing.id}` } : { method: 'POST', path: 'subscriptions' },
        input: inputFrom(draft, form, existing),
      });
      return true;
    },
  };
}
