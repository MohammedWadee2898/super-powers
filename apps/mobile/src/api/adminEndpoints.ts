import type {
  AuditKind,
  BankAudit,
  BranchAction,
  BranchCashBoxes,
  BranchPerformance,
  BranchPerformanceDetail,
  BulkResult,
  CollectorSummary,
  Dashboard,
  DashboardDebts,
  Days,
  DisconnectionItem,
  DisconnectionList,
  DisconnectionListDetail,
  FinancialReport,
  LatestPayments,
  Ledger,
  LedgerPeriod,
  MessageSubscribers,
  MeterBoxOption,
  MeterReadings,
  Notifications,
  PaymentReceipt,
  PerformanceSort,
  ReadingSheetStatus,
  ReadingSubmission,
  ReadingSubmissions,
  Receivables,
  RecordedAdjustment,
  Saved,
  Statement,
  SubscriberMessage,
  SubscriptionFields,
  SubscriptionFormOptions,
  SubscriptionInput,
  TariffSegment,
  TariffSegments,
  TransactionAudit,
} from './adminTypes';
import type { ApiClient } from './client';
import type { Me, Paginated, StatementLine, SubscriptionListItem } from './types';

type Op = { operation_id: string };
type Signal = AbortSignal | undefined;

/** The phase 5b endpoints (paths relative to api_base_url; openapi.yaml). Writes carry their operation_id. */
export const admin = {
  dashboard: (api: ApiClient, days: Days) => api.request<Dashboard>('dashboard', { query: { days } }),
  dashboardDebts: (api: ApiClient, days: Days) => api.request<DashboardDebts>('dashboard/debts', { query: { days } }),
  latestPayments: (api: ApiClient, query: { days: Days; page: number }) => api.request<LatestPayments>('dashboard/latest-payments', { query }),

  browseSubscriptions: (api: ApiClient, query: { search?: string; status?: string; balance?: string; page: number }, signal: Signal) =>
    api.request<Paginated<SubscriptionListItem>>('subscriptions', { query, signal }),
  updatePhone: (api: ApiClient, subscriptionId: number, body: Op & { phone: string }) =>
    api.request<{ id: number; phone: string | null }>(`subscriptions/${subscriptionId}/phone`, { method: 'PATCH', body }),
  newSubscriptionForm: (api: ApiClient) => api.request<{ form: SubscriptionFormOptions }>('subscriptions/new'),
  editSubscription: (api: ApiClient, subscriptionId: number) => api.request<{ subscription: SubscriptionFields; form: SubscriptionFormOptions }>(`subscriptions/${subscriptionId}/edit`),
  createSubscription: (api: ApiClient, body: Op & SubscriptionInput) => api.request<{ subscription: SubscriptionFields }>('subscriptions', { method: 'POST', body }),
  updateSubscription: (api: ApiClient, subscriptionId: number, body: Op & SubscriptionInput) =>
    api.request<{ subscription: SubscriptionFields }>(`subscriptions/${subscriptionId}`, { method: 'PUT', body }),
  meterBoxOptions: (api: ApiClient, query: { search?: string; branch_id?: number }, signal: Signal) =>
    api.request<{ data: MeterBoxOption[]; has_more: boolean }>('meter-boxes/options', { query, signal }),
  tariffSegments: (api: ApiClient) => api.request<TariffSegments>('tariff-segments'),
  createSegment: (api: ApiClient, body: Op & { name: string }) => api.request<TariffSegment>('tariff-segments', { method: 'POST', body }),
  updateSegment: (api: ApiClient, segmentId: number, body: Op & { name: string }) => api.request<TariffSegment>(`tariff-segments/${segmentId}`, { method: 'PUT', body }),
  statement: (api: ApiClient, subscriptionId: number) => api.request<Statement>(`subscriptions/${subscriptionId}/statement`),
  receipt: (api: ApiClient, subscriptionId: number, transactionId: number) => api.request<PaymentReceipt>(`subscriptions/${subscriptionId}/payments/${transactionId}/receipt`),
  transactions: (api: ApiClient, subscriptionId: number, page: number) =>
    api.request<Paginated<StatementLine> & { balance?: string }>(`subscriptions/${subscriptionId}/transactions`, { query: { page } }),
  adjust: (api: ApiClient, subscriptionId: number, kind: 'charges' | 'discounts' | 'clearings', body: Op & Record<string, unknown>) =>
    api.request<RecordedAdjustment>(`subscriptions/${subscriptionId}/${kind}`, { method: 'POST', body }),

  meterReadings: (api: ApiClient, query: { status: ReadingSheetStatus; search?: string; week?: string; page: number }, signal: Signal) =>
    api.request<MeterReadings>('meter-readings', { query, signal }),
  approveReadings: (api: ApiClient, body: Op & { all: boolean; week?: string; reading_ids?: number[]; confirm_unusual?: boolean; search?: string | null }) =>
    api.request<{ approved: number; held_back: number }>('meter-readings/approve', { method: 'POST', body }),
  /** The round whose field readings are reviewed now (the latest whose reading day came). */
  currentCycle: (api: ApiClient) =>
    api.request<{ cycle: { id: number; week_start: string; week_end: string; reading_date: string; closed: boolean; needs_review: number } | null }>('reading-cycles/current'),
  submissions: (api: ApiClient, cycleId: number, query: { status: string; page: number }) => api.request<ReadingSubmissions>(`reading-cycles/${cycleId}/submissions`, { query }),
  reviewSubmission: (api: ApiClient, submissionId: number, body: Op & { decision: 'accept' | 'reject'; note?: string | null }) =>
    api.request<ReadingSubmission>(`reading-submissions/${submissionId}/review`, { method: 'POST', body }),

  collectorSummary: (api: ApiClient) => api.request<CollectorSummary>('collections/summary'),
  confirmBox: (api: ApiClient, boxId: number, body: Op) => api.request<Saved>(`cash-boxes/${boxId}/confirm`, { method: 'POST', body }),
  replyToNote: (api: ApiClient, noteId: number, body: Op & { body: string }) => api.request<Saved>(`audit-notes/${noteId}/reply`, { method: 'POST', body }),
  branchBoxes: (api: ApiClient, branchId: number, place: 'open' | 'closed') => api.request<BranchCashBoxes>(`branches/${branchId}/cash-boxes`, { query: { place } }),
  branchAction: (api: ApiClient, branchId: number, action: BranchAction, body: Op & { record?: number; type?: string; box_ids?: number[]; status?: string }) =>
    api.request<Saved>(`branches/${branchId}/cash-boxes/actions/${action}`, { method: 'POST', body }),
  auditBox: (api: ApiClient, boxId: number, body: Op & { confirmed: true }) => api.request<Saved>(`cash-boxes/${boxId}/audit`, { method: 'POST', body }),
  auditPeriod: (api: ApiClient, body: Op & { branch_id: number; week: string; box_ids: number[]; snapshot: string; confirmed: true }) =>
    api.request<Saved>('period-audits', { method: 'POST', body }),
  bankAudit: (api: ApiClient, entryId: number) => api.request<BankAudit>(`cash-box-entries/${entryId}/bank-audit`),
  saveBankAudit: (api: ApiClient, entryId: number, body: Op & { bank_amount: string; reason?: string | null; revision?: string | null; parts?: { transaction_id: number; bank_amount: string }[] }) =>
    api.request<{ entry_id: number; bank_amount: string; difference: string; posted: boolean }>(`cash-box-entries/${entryId}/bank-audit`, { method: 'POST', body }),

  ledger: (api: ApiClient, query: { period: LedgerPeriod; search?: string; page: number }, signal: Signal) => api.request<Ledger>('ledger', { query, signal }),
  receivables: (api: ApiClient, query: { age?: string; search?: string; page: number }, signal: Signal) => api.request<Receivables>('receivables', { query, signal }),
  transactionAudit: (api: ApiClient, query: { period: string; kind?: AuditKind; page: number }) => api.request<TransactionAudit>('transaction-audit', { query }),
  financialReport: (api: ApiClient, query: { from: string; to: string }) => api.request<FinancialReport>('reports/summary', { query }),
  /** Every branch ranked: the super admin only (anyone else is sent to their own branch's detail). */
  branchPerformance: (api: ApiClient, sort: PerformanceSort) => api.request<BranchPerformance>('branch-performance', { query: { sort } }),
  branchPerformanceDetail: (api: ApiClient, branchId: number) => api.request<BranchPerformanceDetail>(`branch-performance/${branchId}`),

  disconnectionLists: (api: ApiClient, state: 'open' | 'closed') => api.request<Paginated<DisconnectionList>>('disconnection-lists', { query: { state } }),
  disconnectionList: (api: ApiClient, listId: number, query: { status?: string; timing?: string; page: number }) => api.request<DisconnectionListDetail>(`disconnection-lists/${listId}`, { query }),
  previewDisconnections: (api: ApiClient, listId: number, body: { ids: number[] }) =>
    api.request<{ too_many: boolean; max: number; items: DisconnectionItem[] }>(`disconnection-lists/${listId}/items/preview`, { method: 'POST', body }),
  warnDisconnections: (api: ApiClient, listId: number, body: Op & { ids: number[]; channel: 'sms' | 'whatsapp'; body: string }) =>
    api.request<BulkResult & { batch_id: number }>(`disconnection-lists/${listId}/items/warn`, { method: 'POST', body }),
  confirmDisconnections: (api: ApiClient, listId: number, body: Op & { ids: number[]; fees: Record<string, string>; confirmed: true }) =>
    api.request<BulkResult & { fees_total: string }>(`disconnection-lists/${listId}/items/confirm`, { method: 'POST', body }),

  notifications: (api: ApiClient, page: number) => api.request<Notifications>('notifications', { query: { page } }),
  readNotifications: (api: ApiClient, body: Op & { ids?: string[] }) => api.request<null>('notifications/read', { method: 'POST', body }),
  setWorkBranch: (api: ApiClient, branchId: number | null) => api.request<Me>('me/work-branch', { method: 'PUT', body: { branch_id: branchId } }),

  messageSubscribers: (api: ApiClient, query: { search?: string; page: number }, signal: Signal) => api.request<MessageSubscribers>('messages/subscribers', { query, signal }),
  messages: (api: ApiClient, subscriptionId: number, page: number) => api.request<Paginated<SubscriberMessage>>(`subscriptions/${subscriptionId}/messages`, { query: { page } }),
};
