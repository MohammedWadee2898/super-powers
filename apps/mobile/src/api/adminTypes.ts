/**
 * Hand-written types for the phase 5b answers of docs/saas/api-v2/openapi.yaml
 * (only the fields the app shows), checked against real answers of the API.
 */
import type { CurrencyCode, Money, Paginated } from './types';

export type Days = 7 | 30 | 90;

/** GET /dashboard: each section only when the user may see it. */
export interface Dashboard {
  scope: { company?: boolean; label?: string | null; today?: string };
  filters: { days?: Days; branch?: number | null };
  periods: number[];
  branch_options?: { id: number; name: string }[] | null;
  sections: {
    collections?: { total: Money; count: number; cash: Money; transfers: Money; previous_total: Money; change: number | null; today: { total: Money; count: number }; by_collector?: { name: string; total: Money; count: number }[] | null };
    subscriptions?: { total: number; active: number; suspended: number; disconnected: number; new_in_period: number };
    meter_boxes?: { total: number; empty: number };
    readings?: { week: string; total: number; approved: number; pending: number; missing: number; can_approve?: boolean };
    disconnections?: { overdue: number; upcoming: number; open_lists: number };
    boxes?: { open: number };
  };
  has_debts: boolean;
  has_latest_payments: boolean;
}

export interface DashboardDebts {
  total: Money;
  count: number;
  older: Money;
  older_share: number;
  top: { subscription_id: number; name: string; account_number: string | null; balance: Money; oldest_days: number }[];
}

export interface LatestPayment {
  id: number;
  subscription_id: number;
  subscriber: string;
  account_number: string | null;
  voucher_number: string | null;
  recorded_by: string | null;
  is_cash: boolean;
  bank_name: string | null;
  amount: Money;
  recorded_at: string;
  cancelled: boolean;
}

export interface LatestPayments extends Paginated<LatestPayment> {
  sum: Money;
}

/** components.schemas.MeterReadingRow (GET /meter-readings) */
export interface MeterReadingRow {
  id: number;
  subscription_id: number;
  reading_id: number | null;
  full_name: string;
  account_number: string;
  meter_box_number: string | null;
  previous_reading: number | null;
  current_reading: number | null;
  consumption: number | null;
  usual_consumption?: number | null;
  unusual_consumption: boolean;
  status: 'pending' | 'approved' | null;
  requires_reentry?: boolean;
  recorded_by?: string | null;
  can_approve: boolean;
}

export type ReadingSheetStatus = 'all' | 'pending' | 'approved' | 'missing' | 'unusual';

export interface MeterReadings extends Paginated<MeterReadingRow> {
  week_start: string;
  summary: Record<Exclude<ReadingSheetStatus, 'all'> | 'total', number>;
  abilities: { approve?: boolean };
}

/** components.schemas.ReadingSubmission */
export interface ReadingSubmission {
  id: number;
  subscription_id: number;
  full_name?: string;
  account_number?: string | null;
  reader?: string;
  current_reading?: number;
  previous_reading?: number | null;
  captured_at?: string;
  status: 'accepted' | 'needs_review' | 'rejected';
  status_label?: string;
  issue?: string | null;
  message?: string | null;
  reviewed_by?: string | null;
  review_note?: string | null;
}

export interface ReadingSubmissions extends Paginated<ReadingSubmission> {
  can_review: boolean;
}

/** GET /subscriptions/{id}/statement */
export interface StatementEntry {
  id: number;
  date: string;
  type: string;
  type_label: string;
  description?: string | null;
  amount: string;
  is_credit: boolean;
  balance: Money;
  is_cancelled?: boolean;
  is_reversal?: boolean;
  voucher_number?: string | null;
  payment_method_label?: string | null;
  has_receipt?: boolean;
}

export interface Statement {
  subscription: { id: number; full_name: string; account_number: string | null; meter_box_number?: string | null; status_label?: string; branch_name?: string };
  summary: { balance: Money; charged: Money; paid: Money; payments_count: number; discounted: Money; cleared: Money };
  entries: StatementEntry[];
  abilities: { record_payment?: boolean; update?: boolean };
}

/** GET /subscriptions/{id}/payments/{tx}/receipt */
export interface PaymentReceipt {
  subscription: { id: number; full_name: string; account_number: string | null; branch_name?: string; meter_box_number?: string | null };
  receipt: {
    id: number;
    is_clearing?: boolean;
    voucher_number?: string | null;
    manual_voucher_number?: string | null;
    date: string;
    time?: string;
    amount: Money;
    currency: CurrencyCode;
    currency_label?: string;
    amount_in_shekels?: Money;
    payment_method_label?: string | null;
    bank_name?: string | null;
    sender_name?: string | null;
    reference_number?: string | null;
    recorded_by?: string | null;
    balance_after?: string | null;
    cancellation?: { reason_label?: string | null; by?: string | null; date?: string | null } | null;
  };
  printed_by: string;
}

/** GET /collections/summary */
export interface CollectorSummary {
  today: { date: string; count: number; total: Money; cash: Money; transfers: Money; payments: { id: number; subscription_id: number; full_name: string; amount: string; method_label: string | null; voucher_number: string | null; time: string }[] };
  recent_days: { date: string; cash: Money; transfers: Money }[];
  started: boolean;
  current_boxes: { id: number; number: string; type: 'cash' | 'bank_transfer' | 'clearing'; totals: Record<string, Money>; payment_count: number | null }[];
  needs_action: number;
  pending_count: number;
}

export type BranchAction = 'receive' | 'receive-type' | 'electronic' | 'start';

export interface BranchBoxPayment {
  id: number;
  transaction_id?: number | null;
  amount: string;
  currency: string;
  method: string;
  status: string;
  occurred_at?: string | null;
  subscription?: { id: number; full_name: string; account_number: string | null } | null;
  voucher_number?: string | null;
  reference_number?: string | null;
  bank_name?: string | null;
  sender_name?: string | null;
  audit?: { bank_amount: string; difference: string; posted: boolean } | null;
}

export interface BranchBox {
  id: number;
  number: string;
  type: 'cash' | 'bank_transfer' | 'clearing';
  status: string;
  stage: string;
  person?: string | null;
  totals: Record<string, Money>;
  audited?: boolean;
  can_receive: boolean;
  is_own?: boolean;
  can_audit: boolean;
  can_review_transfers?: boolean;
  payments: BranchBoxPayment[];
}

/** GET /branches/{branch}/cash-boxes */
export interface BranchCashBoxes {
  branch: { id: number; name: string };
  started: boolean;
  place: 'open' | 'closed';
  week: string;
  counts: Record<string, number>;
  access: { receive?: boolean; manage?: boolean; audit?: boolean; approve_period?: boolean; review_transfers?: boolean };
  boxes: BranchBox[];
  period_audit?: { box_ids: number[]; snapshot: string; boxes: number; transfers: number; exceptions: number; debit: Money; credit: Money } | null;
}

/** GET /cash-box-entries/{entry}/bank-audit */
export interface BankAudit {
  entry_id: number;
  recorded_amount: Money;
  currency: string;
  bank_amount?: string | null;
  difference?: string | null;
  reason?: string | null;
  posted: boolean;
  subscription: { id: number; full_name: string; account_number: string | null };
  reference_number?: string | null;
  bank_name?: string | null;
  sender_name?: string | null;
  split?: { revision: string; total: Money; parts: { transaction_id: number; subscription: string; recorded: Money; bank_amount?: string }[] } | null;
  can_save: boolean;
}

export interface LedgerLine {
  id: number;
  day: string;
  time: string;
  subscription_id: number;
  subscription_name: string;
  subscription_account_number: string | null;
  type_label: string;
  is_credit: boolean;
  is_cancelled: boolean;
  recorded_by_name: string | null;
  amount: string;
  voucher_number: string | null;
  payment_method_label?: string | null;
}

export type LedgerPeriod = 'today' | 'yesterday' | '7' | '30' | '90' | 'month' | 'all';

export interface Ledger extends Paginated<LedgerLine> {
  totals: { charged: Money; debit_count: number; credited: Money; credit_count: number; net: Money; cancelled: Money };
  opening_balance: Money;
}

export interface ReceivableRow {
  subscription_id: number;
  full_name: string;
  account_number: string | null;
  phone: string | null;
  status_label: string;
  balance: Money;
  oldest_days: number;
  last_payment_days: number | null;
}

export interface Receivables extends Paginated<ReceivableRow> {
  summary: { total: Money; count: number; average: Money; largest: Money };
  buckets: { key: string; label: string; amount: Money; count: number; share: number }[];
  collection: { charged_30?: Money; collected_30?: Money; collection_rate?: number | null; dso?: number | null };
}

export type AuditKind = 'amendment' | 'cancellation' | 'correction' | 'refund' | 'deletion';

export interface AuditEvent {
  key: string;
  kind: AuditKind;
  kind_label: string;
  day: string;
  time: string;
  user_name: string | null;
  subscription?: { full_name?: string; account_number?: string | null } | null;
  lines?: { label: string; amount: string; voucher_number?: string | null }[];
  reason?: string | null;
  impact?: string;
  sensitive?: boolean;
  sensitive_reason?: string | null;
}

export interface TransactionAudit extends Paginated<AuditEvent> {
  counts: Record<string, number>;
  kinds: { key: AuditKind; label: string }[];
  impact_summary: { net: Money; users: number; sensitive: number; cancelled: Money };
}

export interface FlowLine {
  type: string;
  label: string;
  count: number;
  total: Money;
}

/** GET /reports/summary */
export interface FinancialReport {
  filters: { from: string; to: string };
  scope_label: string;
  flow: { opening: Money; charges: FlowLine[]; charges_total: Money; credits: FlowLine[]; credits_total: Money; closing: Money; change: Money };
  collections: { count: number; total: Money; cash: Money; non_cash: Money; collectors: { name: string; count: number; total: Money }[] };
  comparison: { from?: string; to?: string; total?: Money; difference?: Money; percentage?: number | null };
}

export interface BranchPerformanceRow {
  id: number;
  name: string;
  rank: number;
  charges_total: Money;
  collected_total: Money;
  owed: Money;
  subscriptions: number;
  active_subscriptions: number;
  week_entries: number;
  today_entries: number;
  staff: number;
}

export type PerformanceSort = 'revenue' | 'subscriptions' | 'activity' | 'collection' | 'debts';

export interface BranchPerformance {
  sort: PerformanceSort;
  summary: { branches: number; charges_total: Money; collected_total: Money; owed: Money };
  branches: BranchPerformanceRow[];
}

export interface BranchPerformanceDetail {
  branch: BranchPerformanceRow;
  team: { id: number; name: string; role_label?: string; is_active?: boolean; recorded_count?: number; recorded_credited?: Money; last_activity_at?: string | null }[];
  can_compare_branches: boolean;
}

export interface DisconnectionList {
  id: number;
  title: string;
  branch_name: string;
  is_closed: boolean;
  items_count: number;
  scheduled_count: number;
  overdue_count: number;
  disconnected_count: number;
  next_date: string | null;
}

export interface DisconnectionItem {
  id: number;
  subscription_id: number;
  name: string;
  account_number: string | null;
  phone: string | null;
  meter_box_number: string | null;
  reason_label: string;
  scheduled_for: string;
  status: 'scheduled' | 'disconnected' | 'removed';
  status_label: string;
  is_overdue: boolean;
  balance: Money;
  is_paid: boolean;
  fee: string | null;
  warnings_count: number;
}

export interface DisconnectionListDetail extends Paginated<DisconnectionItem> {
  list: { id: number; title: string; branch_name: string; is_closed: boolean };
  abilities: { warn?: boolean; execute?: boolean; change_fee?: boolean };
  usual_fee: Money;
  sms_available: boolean;
  default_warning: string;
}

export interface BulkResult {
  succeeded: number;
  failed: { id: number | null; name: string; account_number: string | null; reason: string }[];
}

export interface AppNotification {
  id: string;
  action: string | null;
  /** How the server words `action` (lang/ar/actions.php); null for a key it doesn't know. */
  label?: string | null;
  subject?: string | null;
  read_at: string | null;
  created_at: string;
}

export interface Notifications extends Paginated<AppNotification> {
  unread_count: number;
}

export interface MessageSubscribers extends Paginated<{ id: number; full_name: string; account_number: string; phone: string | null }> {
  messaging?: { can_send?: boolean; can_view_history?: boolean; sms_available?: boolean };
}

export interface SubscriberMessage {
  id: number;
  body: string;
  phone: string | null;
  kind_label: string;
  channel_label: string;
  status: 'pending' | 'sent' | 'failed' | 'unconfirmed';
  status_label: string;
  created_at: string;
  created_by: string | null;
  error: string | null;
}

/** components.responses.RecordedAdjustment */
export interface RecordedAdjustment {
  id: number;
  type: string;
  amount: Money;
  voucher_number: string | null;
  balance_after: Money;
}

/** components.responses.Saved */
export interface Saved {
  status: 'saved';
  message: string;
}

/** components.schemas.Option */
export interface Option {
  value: string;
  label: string;
}

/** components.schemas.SubscriptionFormOptions (GET /subscriptions/new, …/edit) */
export interface SubscriptionFormOptions {
  /** Only a super admin chooses the branch; empty for anyone else. */
  branches: { id: number; name: string }[];
  tariffs: { id: number; label: string; rate: string }[];
  segments: { id: number; name: string }[];
  circuit_breakers: { id: number; ampere: number; minimum_payment: string }[];
  sub_areas: { id: number; name: string }[];
  statuses: Option[];
  accounting_types: Option[];
  can_choose_branch: boolean;
  can_edit_minimum_charge: boolean;
  can_edit_kilowatt_price: boolean;
}

/** components.schemas.SubscriptionFields */
export interface SubscriptionFields {
  id: number;
  account_number: string | null;
  full_name: string;
  subscription_name: string | null;
  display_name: string;
  national_id: string | null;
  phone: string | null;
  subscription_phone: string | null;
  contact_phone: string | null;
  address: string | null;
  meter_box_id: number | null;
  meter_box: { id: number; label: string } | null;
  tariff_id: number;
  tariff_segment_id: number | null;
  branch_id: number;
  status: 'active' | 'suspended' | 'disconnected';
  accounting_type: 'weekly' | 'monthly';
  circuit_breaker_id: number | null;
  minimum_charge: string;
  kilowatt_price: string | null;
  initial_reading: number | null;
  subscription_fee: string | null;
  has_been_active: boolean;
  subscription_fee_charged: boolean;
  subscription_date: string | null;
  reconnected_at: string | null;
  notes: string | null;
}

/** components.schemas.SubscriptionInput: StoreSubscriptionRequest / UpdateSubscriptionRequest. */
export interface SubscriptionInput {
  full_name: string;
  subscription_name?: string | null;
  national_id?: string | null;
  phone?: string | null;
  subscription_phone?: string | null;
  address?: string | null;
  meter_box_id?: number | null;
  tariff_id: number | null;
  tariff_segment_id?: number | null;
  branch_id?: number | null;
  status: string;
  accounting_type?: string;
  circuit_breaker_id?: number | null;
  minimum_charge: string;
  kilowatt_price?: string | null;
  initial_reading?: string | null;
  subscription_fee?: string | null;
  charge_subscription_fee?: boolean;
  subscription_date?: string | null;
  notes?: string | null;
}

export interface MeterBoxOption {
  id: number;
  label: string;
  hint: string;
  branch_id: number;
  sub_area_id: number | null;
}

/** components.schemas.TariffSegment */
export interface TariffSegment {
  id: number;
  name: string;
  subscriptions_count: number;
}

export interface TariffSegments {
  data: (TariffSegment & { can_update: boolean })[];
  can_create: boolean;
}
