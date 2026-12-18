import type { ApiClient } from './client';
import type {
  AssignBoxesResponse,
  AssignmentsResponse,
  Distribution,
  LoginResponse,
  Me,
  MyCashBoxes,
  Paginated,
  QueuedReadingInput,
  ReadingSyncResult,
  RecordedReading,
  StatementLine,
  SubscriptionDetail,
  SubscriptionListItem,
  TodayCollections,
  WeeklyReadingsResponse,
} from './types';

/** The v2 field endpoints the app calls (paths relative to api_base_url; openapi.yaml). */
export const endpoints = {
  login: (api: ApiClient, body: { username: string; password: string; remember: boolean; device_name?: string; client?: 'web' }) =>
    api.request<LoginResponse>('auth/login', { method: 'POST', body }),
  /** A temporary password replaced with the sign-in's change ticket, then signed in as login is. */
  changePassword: (
    api: ApiClient,
    body: { change_ticket: string; current_password: string; password: string; password_confirmation: string; remember: boolean; device_name?: string; client?: 'web' },
  ) => api.request<LoginResponse>('password', { method: 'POST', body }),
  logout: (api: ApiClient) => api.request<null>('auth/logout', { method: 'POST' }),
  me: (api: ApiClient) => api.request<Me>('me'),

  assignments: (api: ApiClient) => api.request<AssignmentsResponse>('reading-assignments'),
  syncReadings: (api: ApiClient, readings: QueuedReadingInput[]) =>
    api.request<{ results: ReadingSyncResult[] }>('reading-assignments/sync', { method: 'POST', body: { readings } }),
  recordReading: (api: ApiClient, body: { operation_id: string; subscription_id: number; week_start: string; current_reading: string; notes?: string | null }) =>
    api.request<RecordedReading>('readings', { method: 'POST', body }),
  weeklyReadings: (api: ApiClient, query: { week?: string; search?: string; page?: number }, signal?: AbortSignal) =>
    api.request<WeeklyReadingsResponse>('readings', { query, signal }),
  distribution: (api: ApiClient) => api.request<Distribution>('reading-distribution'),
  assignBoxes: (
    api: ApiClient,
    cycleId: number,
    body: { operation_id: string; box_ids: number[]; target: 'available' | 'mobile'; user_id?: number | null; versions: Record<string, number>; confirm_downloaded?: boolean },
  ) => api.request<AssignBoxesResponse>(`reading-cycles/${cycleId}/assignments`, { method: 'POST', body }),
  approveDistribution: (api: ApiClient, cycleId: number, body: { operation_id: string }) =>
    api.request<{ approved: number; skipped: number }>(`reading-cycles/${cycleId}/assignments/approve`, { method: 'POST', body }),

  searchSubscriptions: (api: ApiClient, query: { search: string; page?: number }, signal?: AbortSignal) =>
    api.request<Paginated<SubscriptionListItem>>('subscriptions', { query, signal }),
  subscription: (api: ApiClient, id: number) => api.request<SubscriptionDetail>(`subscriptions/${id}`),
  transactions: (api: ApiClient, id: number, page = 1) =>
    api.request<Paginated<StatementLine> & { balance: string }>(`subscriptions/${id}/transactions`, { query: { page } }),
  referenceStatus: (api: ApiClient, reference: string) =>
    api.request<{ available: boolean; message: string }>('payments/reference-status', { query: { reference_number: reference } }),
  todayCollections: (api: ApiClient) => api.request<TodayCollections>('collections/today'),
  myCashBoxes: (api: ApiClient) => api.request<MyCashBoxes>('cash-boxes/mine'),
};
