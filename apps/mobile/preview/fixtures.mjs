/**
 * The pretend company the screenshot preview signs in to: one branch, a
 * collector and a branch admin, a reading round with one box, and a few
 * subscribers. Shaped like src/api/types.ts and docs/saas/api-v2/openapi.yaml.
 */
export const COMPANY_API = 'https://ma.preview.test/api/v2';

const today = '2026-12-14';
const now = `${today}T09:30:00+02:00`;
const branch = { id: 1, name: 'فرع غزة' };
const page = (data, extra = {}) => ({ data, meta: { current_page: 1, last_page: 1, per_page: 25, total: data.length }, ...extra });

const fieldScreens = ['home', 'readings.entry', 'readings.sync', 'readings.weekly', 'collections.search', 'collections.subscriber', 'collections.payment', 'collections.receipt_reader', 'collections.adjustment', 'collections.history', 'messages.subscribers', 'messages.send', 'cash_boxes.mine', 'collections.summary', 'account'];
const adminScreens = [
  'home', 'collections.search', 'collections.subscriber', 'collections.payment', 'collections.adjustment', 'collections.history', 'messages.subscribers', 'messages.send', 'messages.history',
  'readings.weekly', 'readings.distribution', 'account', 'dashboard', 'subscriptions.statement', 'payments.receipt', 'subscriptions.browse', 'readings.approval', 'readings.submissions',
  'cash_boxes.branch', 'audit.transactions', 'finance.ledger', 'finance.receivables', 'reports.summary', 'reports.branch_performance', 'disconnections.field',
  'subscriptions.create', 'subscriptions.edit', 'segments.manage',
];
const phase = (key) => (['subscriptions.create', 'subscriptions.edit', 'segments.manage'].includes(key) ? '5c' : ['dashboard', 'subscriptions.statement', 'payments.receipt', 'subscriptions.browse', 'readings.approval', 'readings.submissions', 'cash_boxes.branch', 'audit.transactions', 'finance.ledger', 'finance.receivables', 'reports.summary', 'reports.branch_performance', 'disconnections.field'].includes(key) ? '5b' : '5a');

function me(role) {
  const admin = role === 'admin';
  return {
    user: admin
      ? { id: 2, name: 'سامي النجار', username: 'admin', role: 'branch_admin', role_label: 'مدير فرع', is_super_admin: false }
      : { id: 5, name: 'أحمد سالم', username: 'collector', role: 'collector', role_label: 'محصّل' },
    work_branch: { current: branch, can_switch: false, options: [branch] },
    permissions: [],
    plan: { name: 'الخطة الأساسية', features: ['mobile_app', 'field_readings', 'reading_distribution', 'field_collections', 'split_payments', 'sms_messaging', 'cash_boxes', 'disconnections', 'dashboard', 'advanced_reports', 'financial_audit'], status: 'active', ends_at: null },
    screens: (admin ? adminScreens : fieldScreens).map((key) => ({ key, phase: phase(key) })),
    payment: {
      methods: ['cash', 'bank_transfer'],
      transfer_banks: [{ name: 'بنك فلسطين' }, { name: 'البنك الإسلامي الفلسطيني' }],
      sender_banks: [{ name: 'بنك فلسطين' }],
      currencies: [{ code: 'ILS', label: 'شيكل', rate: null }, { code: 'USD', label: 'دولار', rate: '3.70' }],
      charge_types: [],
    },
    server_time: new Date().toISOString(),
    business_date: today,
    business_timezone: 'Asia/Gaza',
  };
}

const subscribers = [
  { id: 101, name: 'محمد خليل أبو ريّا', account_number: 'G-1021', previous_reading: '1840.5', already_read: true, current_reading: '1872.0', reading_status: 'pending' },
  { id: 102, name: 'فاطمة يوسف الحلو', account_number: 'G-1022', previous_reading: '920.0' },
  { id: 103, name: 'خالد عمر شحادة', account_number: 'G-1023', previous_reading: '2310.25' },
  { id: 104, name: 'مسجد الهدى', account_number: 'G-1024', previous_reading: '455.0' },
];

const assignments = {
  server_time: new Date().toISOString(),
  business_date: today,
  next_reading: null,
  assignments: [
    {
      id: 9,
      version: 1,
      authorization: 'preview-signature',
      cycle: { id: 3, week_start: '2026-12-10', week_end: '2026-12-16', reading_date: today, entry_open: true, entry_starts_at: new Date(Date.now() - 3_600_000).toISOString(), entry_ends_at: new Date(Date.now() + 8 * 3_600_000).toISOString() },
      meter_box: { id: 7, number: 'B-07', name: 'طبلون السوق', location: 'شارع عمر المختار', sub_area_id: 2, sub_area_name: 'الرمال' },
      subscriptions: subscribers.map((subscriber) => ({
        ...subscriber,
        recent_readings: [
          { week_start: '2026-12-03', current_reading: subscriber.previous_reading, consumption: '31.5' },
          { week_start: '2026-11-26', current_reading: String(Number(subscriber.previous_reading) - 31.5), consumption: '28.0' },
        ],
      })),
    },
  ],
};

const subscriptionDetail = {
  subscription: {
    id: 102, full_name: 'فاطمة يوسف الحلو', account_number: 'G-1022', meter_box_number: 'B-07', meter_box_name: 'طبلون السوق', phone: '0599123456', address: 'الرمال، شارع الشهداء',
    area_name: 'غزة', sub_area_name: 'الرمال', balance: '186.50', status: 'active', status_label: 'فعّال', accounting_type_label: 'أسبوعي', tariff_name: 'منزلي', minimum_payment: '40.00',
  },
  last_reading: { week_start: '2026-12-03', current_reading: '920.0', consumption: '31.5', status_label: 'معتمدة' },
  last_payment: null,
  transactions: [],
  permissions: { view_history: true, record_payment: true, payment_methods: ['cash', 'bank_transfer'], add_charge: false, add_discount: false, add_clearing: false, send_message: true, update_phone: false, view_statement: true },
  charge_types: [],
};

const todayCollections = {
  total: '1245.00',
  payment_methods: ['cash', 'bank_transfer'],
  data: [
    { id: 1, subscription_id: 101, subscription: 'محمد خليل أبو ريّا', amount: '150.00', currency: 'ILS', amount_in_shekels: '150.00', payment_method: 'cash', recorded_at: now, voucher_number: 'R-2201' },
    { id: 2, subscription_id: 103, subscription: 'خالد عمر شحادة', amount: '95.00', currency: 'ILS', amount_in_shekels: '95.00', payment_method: 'cash', recorded_at: now, voucher_number: 'R-2202' },
  ],
};

const readingRows = [
  { id: 1, subscription_id: 101, reading_id: 501, full_name: 'محمد خليل أبو ريّا', account_number: 'G-1021', meter_box_number: 'B-07', previous_reading: 1840.5, current_reading: 1872, consumption: 31.5, usual_consumption: 30, unusual_consumption: false, status: 'pending', recorded_by: 'أحمد سالم', can_approve: true },
  { id: 2, subscription_id: 102, reading_id: 502, full_name: 'فاطمة يوسف الحلو', account_number: 'G-1022', meter_box_number: 'B-07', previous_reading: 920, current_reading: 951.5, consumption: 31.5, usual_consumption: 29, unusual_consumption: false, status: 'pending', recorded_by: 'أحمد سالم', can_approve: true },
  { id: 3, subscription_id: 103, reading_id: 503, full_name: 'خالد عمر شحادة', account_number: 'G-1023', meter_box_number: 'B-07', previous_reading: 2310.25, current_reading: 2498, consumption: 187.75, usual_consumption: 40, unusual_consumption: true, status: 'pending', recorded_by: 'أحمد سالم', can_approve: true },
  { id: 4, subscription_id: 104, reading_id: 504, full_name: 'مسجد الهدى', account_number: 'G-1024', meter_box_number: 'B-07', previous_reading: 455, current_reading: 468, consumption: 13, usual_consumption: 12, unusual_consumption: false, status: 'pending', recorded_by: 'أحمد سالم', can_approve: true },
];

const dashboard = {
  scope: { company: false, label: 'فرع غزة', today },
  filters: { days: 30, branch: null },
  periods: [7, 30, 90],
  branch_options: null,
  sections: {
    collections: { total: '28430.00', count: 412, cash: '21950.00', transfers: '6480.00', previous_total: '25110.00', change: 13.2, today: { total: '1245.00', count: 14 }, by_collector: [{ name: 'أحمد سالم', total: '9800.00', count: 150 }] },
    subscriptions: { total: 640, active: 598, suspended: 12, disconnected: 30, new_in_period: 9 },
    meter_boxes: { total: 48, empty: 2 },
    readings: { week: '2026-12-10', total: 598, approved: 410, pending: 160, missing: 28, can_approve: true },
    disconnections: { overdue: 6, upcoming: 11, open_lists: 2 },
    boxes: { open: 3 },
  },
  has_debts: false,
  has_latest_payments: false,
};

/** The answer to each "METHOD path" (path relative to the company's API, no query). */
export function routes(role) {
  const profile = me(role);
  return {
    'GET me': () => profile,
    'GET brand': () => ({ name: 'كهرباء المستقبل', logos: {} }),
    'GET app/version': () => ({ minimum_build: 1, latest_build: 100, update_url: null }),
    'GET reading-assignments': () => assignments,
    'GET readings': () => page([]),
    'GET subscriptions': () => page([]),
    'GET subscriptions/102': () => subscriptionDetail,
    'GET collections/today': () => todayCollections,
    'GET collections/summary': () => ({ total: '1245.00', count: 14, boxes: [] }),
    'GET notifications': () => page([{ id: 'n1', action: 'meter-readings-approved', label: 'تم اعتماد القراءات بنجاح.', subject: 'عدد القراءات: 24', read_at: null, created_at: now }], { unread_count: 1 }),
    'GET dashboard': () => dashboard,
    'GET meter-readings': () => ({ ...page(readingRows), week_start: '2026-12-10', summary: { total: 598, pending: 160, approved: 410, missing: 28, unusual: 1 }, abilities: { approve: true } }),
    'GET reading-cycles/current': () => ({ cycle: { id: 3, week_start: '2026-12-10', week_end: '2026-12-16', reading_date: today, closed: false, needs_review: 2 } }),
    'GET subscriptions/new': () => ({ form: subscriberForm }),
    'GET tariff-segments': () => ({
      data: [
        { id: 1, name: 'مدارس', subscriptions_count: 12, can_update: true },
        { id: 2, name: 'مساجد', subscriptions_count: 7, can_update: true },
        { id: 3, name: 'مستشفيات', subscriptions_count: 2, can_update: true },
      ],
      can_create: true,
    }),
    'POST auth/logout': () => null,
    'POST diagnostics': () => null,
  };
}

/** GET subscriptions/new: the new-subscriber form's choices for a branch admin. */
const subscriberForm = {
  branches: [],
  tariffs: [
    { id: 1, label: 'منزلي', rate: '2.50' },
    { id: 2, label: 'تجاري', rate: '3.00' },
  ],
  segments: [
    { id: 1, name: 'مدارس' },
    { id: 2, name: 'مساجد' },
  ],
  circuit_breakers: [
    { id: 1, ampere: 6, minimum_payment: '20.00' },
    { id: 2, ampere: 10, minimum_payment: '30.00' },
  ],
  sub_areas: [],
  statuses: [
    { value: 'active', label: 'فعّال' },
    { value: 'suspended', label: 'قيد الانتظار' },
    { value: 'disconnected', label: 'مفصول' },
  ],
  accounting_types: [
    { value: 'weekly', label: 'أسبوعي' },
    { value: 'monthly', label: 'شهري' },
  ],
  can_choose_branch: false,
  can_edit_minimum_charge: true,
  can_edit_kilowatt_price: false,
};

/** POST auth/login for either role. */
export function login(role) {
  return { token: `preview-${role}`, expires_at: new Date(Date.now() + 30 * 86_400_000).toISOString(), me: me(role) };
}

/** GET tenants/resolve on the platform's API. */
export const tenant = { code: 'ma', name: 'كهرباء المستقبل', status: 'active', api_base_url: COMPANY_API, brand_url: `${COMPANY_API}/brand` };
