import type { CurrencyCode, PaymentInput, PaymentMethod } from '@/api/types';
import { ar } from '@/i18n/ar';

import { amountCents, inShekelsCents } from './amounts';

/** What the collector typed on the payment screen (payment_form.dart). */
export interface PaymentFormState {
  method: PaymentMethod;
  currency: CurrencyCode;
  amount: string;
  bank: string | null;
  senderBank: string | null;
  senderIsSubscriber: boolean;
  senderName: string;
  reference: string;
  /** YYYY-MM-DD; empty for none. */
  receivedOn: string;
  voucher: string;
  notes: string;
}

/** The website's payment form starts on a transfer too, when it is allowed. */
export function emptyPaymentForm(methods: PaymentMethod[], subscriberName: string): PaymentFormState {
  return {
    method: methods.includes('bank_transfer') ? 'bank_transfer' : (methods[0] ?? 'cash'),
    currency: 'ILS',
    amount: '',
    bank: null,
    senderBank: null,
    senderIsSubscriber: true,
    senderName: subscriberName,
    reference: '',
    receivedOn: '',
    voucher: '',
    notes: '',
  };
}

/** Shekels in cents for the typed amount, or null when the currency has no rate. */
export function paymentInShekelsCents(form: PaymentFormState, rates: Partial<Record<CurrencyCode, string>>): number | null {
  if (form.currency === 'ILS') {
    return amountCents(form.amount);
  }
  const rate = rates[form.currency];
  return rate ? inShekelsCents(form.amount, rate) : null;
}

/** The trusted "today" as YYYY-MM-DD on the phone's calendar. */
export function localDate(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

/** What is still missing, in the order the form asks for it; null when it may be sent. */
export function paymentProblem(form: PaymentFormState, { methods, rates, today }: { methods: PaymentMethod[]; rates: Partial<Record<CurrencyCode, string>>; today: string }): string | null {
  if (!methods.includes(form.method)) {
    return ar.payment.noMethod;
  }
  const cents = amountCents(form.amount);
  if (cents === null || cents <= 0) {
    return ar.payment.missingAmount;
  }
  if (paymentInShekelsCents(form, rates) === null) {
    return ar.payment.missingRate;
  }
  if (form.method === 'bank_transfer') {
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
  }
  return null;
}

/** The payment as the server takes it; built once and resent unchanged while unconfirmed. */
export function paymentRequest(form: PaymentFormState, operationId: string, confirm: { overpayment: boolean; duplicateReference: boolean }): PaymentInput {
  const transfer = form.method === 'bank_transfer';
  return {
    operation_id: operationId,
    collector_confirmed: true,
    amount: form.amount.trim().replace(/\.$/, ''),
    currency: form.currency,
    payment_method: form.method,
    ...(transfer
      ? {
          bank_name: form.bank ?? '',
          sender_bank_name: form.senderBank,
          bank_received_on: form.receivedOn || null,
          sender_name: form.senderName.trim(),
          reference_number: form.reference.trim(),
        }
      : { manual_voucher_number: form.voucher.trim() || null }),
    notes: form.notes.trim() || null,
    confirm_overpayment: confirm.overpayment,
    confirm_duplicate_reference: confirm.duplicateReference,
  };
}

/** A kept request back on the form, as it was sent. */
export function formFromRequest(request: PaymentInput, subscriberName: string): PaymentFormState {
  return {
    method: request.payment_method,
    currency: request.currency,
    amount: request.amount,
    bank: request.bank_name ?? null,
    senderBank: request.sender_bank_name ?? null,
    senderIsSubscriber: (request.sender_name ?? subscriberName) === subscriberName,
    senderName: request.sender_name ?? subscriberName,
    reference: request.reference_number ?? '',
    receivedOn: request.bank_received_on ?? '',
    voucher: request.manual_voucher_number ?? '',
    notes: request.notes ?? '',
  };
}
