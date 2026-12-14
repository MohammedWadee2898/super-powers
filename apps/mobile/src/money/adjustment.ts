import type { ChargeType, SubscriptionDetail } from '@/api/types';
import { ar } from '@/i18n/ar';

import { amountCents } from './amounts';

export type AdjustKind = 'charge' | 'discount' | 'clearing';

export interface AdjustForm {
  kind: AdjustKind;
  chargeType: ChargeType['value'] | null;
  amount: string;
  notes: string;
  voucher: string;
  confirmOverBalance: boolean;
}

/** The kinds this user may record on this subscriber (the page's own permissions). */
export function allowedAdjustKinds(permissions: SubscriptionDetail['permissions']): AdjustKind[] {
  return (
    [
      ['charge', permissions.add_charge],
      ['discount', permissions.add_discount],
      ['clearing', permissions.add_clearing],
    ] as const
  )
    .filter(([, allowed]) => allowed)
    .map(([kind]) => kind);
}

/**
 * The request for the chosen kind, or why it cannot be sent yet
 * (StoreSubscriptionChargeRequest, …DiscountRequest, …ClearingRequest). A
 * minimum charge is the subscriber's own minimum payment (what the server
 * requires), which cannot be changed here.
 */
export function adjustmentRequest(form: AdjustForm, chargeTypes: ChargeType[], minimumPayment: string | null = null): { path: 'charges' | 'discounts' | 'clearings'; request: Record<string, unknown> } | { problem: string } {
  const notes = form.notes.trim();
  if (form.kind === 'charge') {
    const type = chargeTypes.find((item) => item.value === form.chargeType);
    if (!type) {
      return { problem: ar.adjust.chargeType };
    }
    const amount = type.value === 'minimum_charge' && minimumPayment ? minimumPayment : form.amount.trim();
    if ((amountCents(amount) ?? 0) <= 0) {
      return { problem: ar.adjust.invalidAmount };
    }
    if (type.needs_reason && notes === '') {
      return { problem: ar.adjust.notesRequired };
    }
    return { path: 'charges', request: { type: type.value, amount, notes: notes || null } };
  }
  const amount = form.amount.trim();
  if ((amountCents(amount) ?? 0) <= 0) {
    return { problem: ar.adjust.invalidAmount };
  }
  if (form.kind === 'discount') {
    return { path: 'discounts', request: { method: 'shekel', value: amount, notes: notes || null } };
  }
  if (notes === '') {
    return { problem: ar.adjust.notesRequired };
  }
  return {
    path: 'clearings',
    request: { amount, notes, manual_voucher_number: form.voucher.trim() || null, ...(form.confirmOverBalance ? { confirm_over_balance: true } : {}) },
  };
}
