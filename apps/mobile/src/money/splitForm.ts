import { ar } from '@/i18n/ar';

import { amountCents } from './amounts';

/** One subscriber's share of a split transfer. */
export interface SplitPart {
  id: number;
  full_name: string;
  account_number: string;
  amount: string;
}

export interface SplitForm {
  total: string;
  bank: string | null;
  senderBank: string | null;
  senderName: string;
  reference: string;
  receivedOn: string;
  notes: string;
}

export const EMPTY_SPLIT_FORM: SplitForm = { total: '', bank: null, senderBank: null, senderName: '', reference: '', receivedOn: '', notes: '' };

/** What keeps the transfer from being sent, or null (split_payment_page.dart). */
export function splitProblem(form: SplitForm, parts: SplitPart[], today: string): string | null {
  if (parts.length < 2) {
    return ar.split.needsTwo;
  }
  const total = amountCents(form.total);
  if (total === null || total <= 0 || parts.some((part) => (amountCents(part.amount) ?? 0) <= 0)) {
    return ar.payment.missingAmount;
  }
  if (parts.reduce((sum, part) => sum + (amountCents(part.amount) ?? 0), 0) !== total) {
    return ar.split.notBalanced;
  }
  if (!form.bank) {
    return ar.payment.missingBank;
  }
  if (form.senderName.trim() === '') {
    return ar.payment.missingSender;
  }
  if (form.reference.trim() === '') {
    return ar.payment.missingReference;
  }
  if (form.receivedOn !== '' && (!/^\d{4}-\d{2}-\d{2}$/.test(form.receivedOn) || form.receivedOn > today)) {
    return ar.payment.receivedOnInvalid;
  }
  return null;
}

