/**
 * Hand-written types for the parts of docs/saas/api-v2/openapi.yaml the app
 * uses so far. They will be replaced by types generated from that file.
 */

/** The fixed `code` of every v2 error (components.schemas.Error). */
export const API_ERROR_CODES = [
  'unauthenticated',
  'device_limit',
  'forbidden',
  'audit_only',
  'password_change_required',
  'plan_feature_missing',
  'plan_limit_reached',
  'not_found',
  'operation_conflict',
  'operation_in_progress',
  'operation_not_yours',
  'invalid_credentials',
  'validation_failed',
  'cycle_closed',
  'tenant_read_only',
  'tenant_suspended',
  'upgrade_required',
  'rate_limited',
  'server_error',
] as const;

export type ApiErrorCode = (typeof API_ERROR_CODES)[number];

/** What a 423 `tenant_suspended` adds: whose account, why, and how the platform is reached to renew. */
export interface Suspension {
  company: string | null;
  reason: string | null;
  contact: { phone: string | null; whatsapp: string | null; email: string | null };
}

/** components.schemas.AppVersion */
export interface AppVersion {
  min_build: number;
  latest_build: number;
  latest_version?: string;
  store_url?: string | null;
  message?: string | null;
}

/** components.schemas.Error */
export interface ApiErrorBody {
  message: string;
  code: ApiErrorCode;
  errors?: Record<string, string[]>;
  retry_after?: number;
  update?: AppVersion;
  request_id?: string;
}

/** components.schemas.TenantResolution (GET /tenants/resolve) */
export interface TenantResolution {
  code: string;
  name: string;
  status: 'trial' | 'active' | 'grace' | 'suspended';
  api_base_url: string;
  web_url?: string;
  brand_url: string;
}

/** A money amount from the server: shekels as text with two decimals. */
export type Money = string;

/** components.schemas.Paginated */
export interface Paginated<T> {
  data: T[];
  meta: { current_page: number; last_page: number; per_page: number; total: number };
}

export type PaymentMethod = 'cash' | 'bank_transfer';
export type CurrencyCode = 'ILS' | 'JOD' | 'USD' | 'EUR';

/** components.schemas.Screen */
export interface Screen {
  key: string;
  phase: '5a' | '5b' | '5c';
  group?: string;
  title?: string;
  icon?: string;
  offline?: boolean;
}

export interface Bank {
  name: string;
  logo?: string | null;
}

export interface BranchRef {
  id: number;
  name: string;
}

/** components.schemas.Subscription: ending soon (within the first reminder) or in its grace after the end. */
export interface Subscription {
  ends_on: string;
  /** Negative in the grace. */
  days_left: number;
  state: 'active' | 'ending_soon' | 'grace';
  on_trial: boolean;
  grace_ends_on: string;
}

/** components.schemas.Me */
export interface Me {
  user: { id: number; name: string; username: string; role: string; role_label?: string; is_super_admin?: boolean; audit_only?: boolean };
  work_branch: { current?: BranchRef | null; can_switch?: boolean; options?: BranchRef[] };
  permissions: string[];
  plan: { name?: string; features?: string[]; status?: string; ends_at?: string | null };
  /** The company's subscription to the platform, for Super Admins only; null for others or without an end. */
  subscription?: Subscription | null;
  screens: Screen[];
  payment: {
    methods?: PaymentMethod[];
    transfer_banks?: Bank[];
    sender_banks?: Bank[];
    currencies?: { code: CurrencyCode; label: string; rate: string | null }[];
    charge_types?: ChargeType[];
  };
  server_time: string;
  business_date: string;
  business_timezone?: string;
}

/** POST /auth/login */
export interface LoginResponse {
  /** null for the web app (`client: web`): its token is in an HttpOnly cookie. */
  token: string | null;
  expires_at: string;
  me: Me;
}

export interface RecentReading {
  week_start: string;
  current_reading: string;
  consumption: string;
}

export type ReadingStatus = 'pending' | 'approved' | 'needs_review';

export interface AssignmentCycle {
  id: number;
  week_start: string;
  week_end: string;
  reading_date: string;
  entry_open: boolean;
  entry_starts_at?: string;
  entry_ends_at?: string;
  sync_deadline?: string;
}

export interface AssignmentBox {
  id: number;
  number: string;
  name: string | null;
  location: string | null;
  sub_area_id: number | null;
  sub_area_name: string | null;
}

/** components.schemas.ReadingAssignment */
export interface ReadingAssignment {
  id: number;
  version: number;
  authorization: string;
  cycle: AssignmentCycle;
  meter_box: AssignmentBox;
  subscriptions: {
    id: number;
    name: string;
    account_number: string;
    previous_reading: string | null;
    already_read?: boolean;
    current_reading?: string | null;
    reading_status?: ReadingStatus | null;
    recent_readings?: RecentReading[];
  }[];
}

export interface NextReading {
  reading_date: string;
  boxes: { id: number; name: string | null; number: string; location?: string | null; sub_area_name?: string | null; subscribers?: number }[];
}

/** components.schemas.AssignmentsResponse */
export interface AssignmentsResponse {
  server_time: string;
  business_date: string;
  next_reading?: NextReading | null;
  assignments: ReadingAssignment[];
}

/** components.schemas.QueuedReading, as sent to /reading-assignments/sync */
export interface QueuedReadingInput {
  operation_id: string;
  assignment_id: number;
  authorization: string;
  subscription_id: number;
  current_reading: string;
  captured_at: string;
  device_id?: string | null;
  notes?: string | null;
}

/** components.schemas.ReadingSyncResult */
export interface ReadingSyncResult {
  operation_id: string;
  status: 'accepted' | 'needs_review' | 'rejected';
  issue?: string | null;
  message?: string | null;
  meter_reading_id?: number | null;
}

/** components.schemas.RecordedReading */
export interface RecordedReading {
  id: number;
  operation_id: string;
  status: 'pending' | 'approved';
  current_reading: string;
}

/** components.schemas.WeeklyReading */
export interface WeeklyReading {
  id: number;
  full_name: string;
  subscription_status: string;
  subscription_status_label?: string;
  account_number: string;
  meter_box_number: string | null;
  previous_reading: string | null;
  current_reading: string | null;
  consumption: string | null;
  amount_due: string | null;
  status: 'pending' | 'approved' | null;
}

export interface WeeklyReadingsResponse extends Paginated<WeeklyReading> {
  week_start: string;
  week_end: string;
  week_options: { value: string; label: string; end?: string }[];
}

/** components.schemas.Distribution */
export interface Distribution {
  branches?: BranchRef[];
  branch: BranchRef | null;
  cycle: { id: number; week_start: string; week_end: string; reading_date: string; available_on?: string | null; closed: boolean } | null;
  abilities?: { manage?: boolean; approve?: boolean };
  readers: BranchRef[];
  boxes: {
    id: number;
    name: string | null;
    number: string;
    sub_area_name: string;
    subscribers: number;
    version: number;
    column: string;
    status: 'draft' | 'approved' | null;
  }[];
}

export interface AssignBoxesResponse {
  moved: number;
  conflicts: { box_id: number; label: string; reason: string }[];
  confirmation_box_ids: number[];
}

/** components.schemas.SubscriptionListItem */
export interface SubscriptionListItem {
  id: number;
  full_name: string;
  account_number: string;
  meter_box_number: string | null;
  balance: Money;
  status: string;
  status_label?: string;
  phone?: string | null;
}

/** components.schemas.StatementLine */
export interface StatementLine {
  id: number;
  date: string;
  recorded_at?: string;
  type: string;
  type_label: string;
  description?: string | null;
  voucher_number?: string | null;
  reference_number?: string | null;
  amount: Money;
  is_credit: boolean;
  is_cancelled: boolean;
  balance_after: Money;
}

/** components.schemas.Collection */
export interface Collection {
  id: number;
  subscription: string;
  amount: string;
  currency: CurrencyCode;
  exchange_rate?: string;
  amount_in_shekels: Money;
  payment_method: PaymentMethod;
  bank_name?: string | null;
  bank_received_on?: string | null;
  sender_bank_name?: string | null;
  recorded_at: string;
  voucher_number?: string | null;
  reference_number?: string | null;
  sender_name?: string | null;
  notes?: string | null;
}

/** components.schemas.RecordedPayment */
export interface RecordedPayment extends Collection {
  balance_after: Money;
}

/** components.schemas.SubscriptionDetail */
export interface SubscriptionDetail {
  subscription: {
    id: number;
    full_name: string;
    account_number: string;
    meter_box_number?: string | null;
    meter_box_name?: string | null;
    phone?: string | null;
    address?: string | null;
    area_name?: string | null;
    sub_area_name?: string | null;
    balance: Money;
    status: string;
    status_label?: string;
    accounting_type_label?: string;
    tariff_name?: string | null;
    minimum_payment?: string | null;
  };
  last_reading?: { week_start: string; current_reading: string; consumption: string; status_label?: string } | null;
  last_payment?: Collection | null;
  transactions?: StatementLine[];
  permissions: {
    view_history?: boolean;
    record_payment?: boolean;
    record_split_payment?: boolean;
    add_charge?: boolean;
    add_discount?: boolean;
    add_clearing?: boolean;
    update_phone?: boolean;
    view_statement?: boolean;
    payment_methods?: PaymentMethod[];
  };
  charge_types?: ChargeType[];
  messaging?: { can_send?: boolean; can_view_history?: boolean; sms_available?: boolean };
}

/** A kind of charge (penalty, fees), with its usual amount. */
export interface ChargeType {
  value: 'penalty' | 'disconnection_fee' | 'subscription_fee' | 'minimum_charge';
  label: string;
  usual_amount: string | null;
  needs_reason: boolean;
}

/** components.schemas.PaymentInput */
export interface PaymentInput {
  operation_id: string;
  collector_confirmed: true;
  collected_at?: string | null;
  amount: string;
  currency: CurrencyCode;
  payment_method: PaymentMethod;
  bank_name?: string;
  sender_bank_name?: string | null;
  bank_received_on?: string | null;
  sender_name?: string;
  reference_number?: string | null;
  manual_voucher_number?: string | null;
  notes?: string | null;
  confirm_overpayment?: boolean;
  confirm_duplicate_reference?: boolean;
}

/** components.schemas.SplitPaymentInput */
export interface SplitPaymentInput {
  operation_id: string;
  collector_confirmed: true;
  total_amount: string;
  bank_name: string;
  sender_bank_name?: string | null;
  bank_received_on?: string | null;
  sender_name: string;
  reference_number: string;
  notes?: string | null;
  confirm_overpayment?: boolean;
  confirm_duplicate_reference?: boolean;
  parts: { subscription_id: number; amount: string }[];
}

/** components.schemas.RecordedSplitPayment */
export interface RecordedSplitPayment {
  id: number;
  total_amount: Money;
  reference_number: string;
  bank_name: string;
  sender_name: string;
  parts: { id: number; subscription_id: number; subscription: string; amount: string; balance_after: Money; voucher_number?: string | null }[];
}

/** GET /collections/today */
export interface TodayCollections {
  total: Money;
  payment_methods: PaymentMethod[];
  cash_total?: Money;
  bank_transfer_total?: Money;
  data: Collection[];
}

/** components.schemas.CashBox */
export interface CashBox {
  id: number;
  number: string;
  type: 'cash' | 'bank_transfer' | 'clearing';
  status: string;
  stage: string;
  opened_at?: string | null;
  closed_at?: string | null;
  totals?: Record<string, Money>;
  can_confirm?: boolean;
  payments?: {
    id: number;
    amount: string;
    currency: string;
    method: string;
    occurred_at: string;
    is_late?: boolean;
    subscription?: { id: number; full_name: string; account_number: string } | null;
    voucher_number?: string | null;
  }[];
}

/** GET /cash-boxes/mine */
export interface MyCashBoxes {
  started: boolean;
  boxes: CashBox[];
  debts: { id: number; cash_box_id: number; currency: string; amount: Money; remaining: Money }[];
  notes: { id: number; cash_box_id: number; body: string; status: string; can_reply?: boolean }[];
}
