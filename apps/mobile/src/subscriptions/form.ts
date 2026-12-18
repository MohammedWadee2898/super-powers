import type { SubscriptionFields, SubscriptionFormOptions, SubscriptionInput } from '@/api/adminTypes';
import { latinDigits } from '@/money/amounts';

import { isValidPhone } from './phone';

/**
 * The subscriber form as typed: text for every field the user writes, ids
 * for every choice. The server's rules (StoreSubscriptionRequest) decide;
 * the few checks here only spare a round trip for what is plainly missing.
 */
export interface SubscriberDraft {
  full_name: string;
  subscription_name: string;
  national_id: string;
  /** The subscription's own mobile number on an edit, the person's on a new subscriber (as on the website). */
  phone: string;
  address: string;
  branch_id: number | null;
  meter_box: { id: number; label: string } | null;
  tariff_id: number | null;
  tariff_segment_id: number | null;
  status: string;
  accounting_type: string;
  circuit_breaker_id: number | null;
  minimum_charge: string;
  kilowatt_price: string;
  initial_reading: string;
  subscription_fee: string;
  charge_subscription_fee: boolean;
  notes: string;
}

export type DraftField = keyof SubscriberDraft;

const text = (value: string | number | null | undefined): string => (value === null || value === undefined ? '' : String(value));

/** A new subscriber starts active and weekly on the first tariff, as the website's form does. */
export function newDraft(form: SubscriptionFormOptions): SubscriberDraft {
  return {
    full_name: '',
    subscription_name: '',
    national_id: '',
    phone: '',
    address: '',
    branch_id: null,
    meter_box: null,
    tariff_id: form.tariffs[0]?.id ?? null,
    tariff_segment_id: null,
    status: 'active',
    accounting_type: 'weekly',
    circuit_breaker_id: null,
    minimum_charge: '0',
    kilowatt_price: '',
    initial_reading: '',
    subscription_fee: '',
    charge_subscription_fee: false,
    notes: '',
  };
}

export function draftFrom(fields: SubscriptionFields): SubscriberDraft {
  return {
    full_name: fields.full_name,
    subscription_name: text(fields.subscription_name),
    national_id: text(fields.national_id),
    phone: text(fields.subscription_phone),
    address: text(fields.address),
    branch_id: fields.branch_id,
    meter_box: fields.meter_box,
    tariff_id: fields.tariff_id,
    tariff_segment_id: fields.tariff_segment_id,
    status: fields.status,
    accounting_type: fields.accounting_type,
    circuit_breaker_id: fields.circuit_breaker_id,
    minimum_charge: text(fields.minimum_charge),
    kilowatt_price: text(fields.kilowatt_price),
    initial_reading: text(fields.initial_reading),
    subscription_fee: text(fields.subscription_fee),
    charge_subscription_fee: false,
    notes: text(fields.notes),
  };
}

/** Arabic digits read as Latin ones, spaces and dashes dropped: how a number or code is sent. */
export function cleanNumber(value: string): string {
  return latinDigits(value).replace(/[\s-]+/g, '');
}

/**
 * What is plainly missing or malformed before asking the server, by field.
 * The server's own messages replace these once it answers.
 */
export function draftProblems(draft: SubscriberDraft, form: SubscriptionFormOptions, existing: SubscriptionFields | null): Partial<Record<DraftField, string>> {
  const problems: Partial<Record<DraftField, string>> = {};
  if (draft.full_name.trim() === '') {
    problems.full_name = 'أدخل اسم المشترك.';
  }
  if (draft.tariff_id === null) {
    problems.tariff_id = 'اختر التعرفة.';
  }
  if (form.can_choose_branch && existing === null && draft.branch_id === null) {
    problems.branch_id = 'اختر الفرع.';
  }
  const nationalId = cleanNumber(draft.national_id);
  if (nationalId !== '' && !/^\d{9}$/.test(nationalId)) {
    problems.national_id = 'رقم الهوية 9 أرقام.';
  }
  const phone = cleanNumber(draft.phone);
  if (phone !== '' && !isValidPhone(phone)) {
    problems.phone = 'رقم الجوال يبدأ بـ 059 أو 056 ويتكوّن من 10 أرقام.';
  }
  if (draft.status === 'active' && cleanNumber(draft.initial_reading) === '') {
    problems.initial_reading = 'أدخل القراءة السابقة قبل تفعيل المشترك؛ منها يبدأ حساب استهلاكه.';
  }
  if (draft.charge_subscription_fee && cleanNumber(draft.subscription_fee) === '') {
    problems.subscription_fee = 'أدخل مبلغ رسوم الاشتراك عند تفعيل تحميل الرسوم.';
  }
  return problems;
}

const orNull = (value: string): string | null => (value.trim() === '' ? null : value.trim());

/**
 * The request body. An edit sends the subscription's own number
 * (subscription_phone) and leaves the person's shared one alone; the
 * minimum charge and kilo price are sent only when the user may set them
 * (the server would ignore them otherwise); the fee can be charged only
 * while it is not on the account.
 */
export function inputFrom(draft: SubscriberDraft, form: SubscriptionFormOptions, existing: SubscriptionFields | null): SubscriptionInput {
  const phone = orNull(cleanNumber(draft.phone));
  const feeCharged = existing?.subscription_fee_charged ?? false;
  return {
    full_name: draft.full_name.trim(),
    subscription_name: orNull(draft.subscription_name),
    national_id: orNull(cleanNumber(draft.national_id)),
    ...(existing === null ? { phone } : { subscription_phone: phone }),
    address: orNull(draft.address),
    meter_box_id: draft.meter_box?.id ?? null,
    tariff_id: draft.tariff_id,
    tariff_segment_id: draft.tariff_segment_id,
    ...(form.can_choose_branch ? { branch_id: draft.branch_id ?? existing?.branch_id ?? null } : {}),
    status: draft.status,
    accounting_type: draft.accounting_type,
    circuit_breaker_id: draft.circuit_breaker_id,
    minimum_charge: form.can_edit_minimum_charge ? cleanNumber(draft.minimum_charge) || '0' : (existing?.minimum_charge ?? '0'),
    ...(form.can_edit_kilowatt_price ? { kilowatt_price: orNull(cleanNumber(draft.kilowatt_price)) } : {}),
    initial_reading: orNull(cleanNumber(draft.initial_reading)),
    // Once charged, the amount is the account's line: it is sent back as it was.
    subscription_fee: feeCharged ? (existing?.subscription_fee ?? null) : orNull(cleanNumber(draft.subscription_fee)),
    ...(feeCharged ? {} : { charge_subscription_fee: draft.charge_subscription_fee }),
    ...(existing ? { subscription_date: existing.subscription_date } : {}),
    notes: orNull(draft.notes),
  };
}

/**
 * The statuses this subscriber may be given: one who has been active is
 * disconnected, never put back to waiting (StoreSubscriptionRequest).
 */
export function statusOptions(form: SubscriptionFormOptions, existing: SubscriptionFields | null) {
  return existing?.has_been_active ? form.statuses.filter((status) => status.value !== 'suspended') : form.statuses;
}

/** The fields the form shows; a reason about anything else goes above the form. */
const FORM_FIELDS = new Set<string>(Object.keys(newDraft({ tariffs: [] } as unknown as SubscriptionFormOptions)));

/**
 * A server field to the form's field that shows it (meter_box_id → the box,
 * subscription_phone → the phone); a field the form has no place for
 * (plan_limit, subscription_date, operation_id…) to 'form', whose message is
 * then shown above the form.
 */
export function fieldOf(serverField: string): DraftField | 'form' {
  const shown: Record<string, DraftField> = { meter_box_id: 'meter_box', subscription_phone: 'phone' };
  const field = shown[serverField] ?? serverField;
  return FORM_FIELDS.has(field) ? (field as DraftField) : 'form';
}
