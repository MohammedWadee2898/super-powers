import type { Href } from 'expo-router';

import type { Screen } from '@/api/types';

export type CatalogGroup = 'field' | 'collections' | 'finance' | 'reports';

/** A screen this build opens from home: where it opens and how its card reads. */
export interface CatalogEntry {
  key: string;
  href: Href;
  group: CatalogGroup;
  title: string;
  detail: string;
}

export const GROUP_TITLES: Record<CatalogGroup, string> = {
  field: 'العمل الميداني',
  collections: 'التحصيل والمشتركون',
  finance: 'الصناديق والمالية',
  reports: 'التقارير',
};

/**
 * screens[] from GET /me → the home cards (MOBILE-APP.md section 5). A key this
 * build does not know is ignored, so the server can add screens without
 * breaking older apps. Screens only show what the server lists; the server
 * still checks every request. «الحساب» is always on the home screen, since
 * signing out must always be possible. Screens opened from the subscriber page
 * (statement, receipt, adjustments, history, messages) have no card.
 */
const CATALOG: CatalogEntry[] = [
  { key: 'readings.entry', href: '/readings', group: 'field', title: 'إدخال القراءات', detail: 'قراءات الطبلونات المسندة إليك، تعمل دون اتصال' },
  { key: 'readings.sync', href: '/readings/queue', group: 'field', title: 'مراجعة وإرسال القراءات', detail: 'القراءات المحفوظة على الهاتف' },
  { key: 'readings.weekly', href: '/readings/weekly', group: 'field', title: 'القراءات الأسبوعية', detail: 'قراءات الأسبوع وحالتها' },
  { key: 'readings.distribution', href: '/readings/distribution', group: 'field', title: 'توزيع القراءات', detail: 'الطبلونات على القرّاء' },
  { key: 'readings.approval', href: '/readings/approval', group: 'field', title: 'اعتماد القراءات', detail: 'قراءات الأسبوع بانتظار الاعتماد' },
  { key: 'readings.submissions', href: '/readings/submissions', group: 'field', title: 'قراءات تحتاج مراجعة', detail: 'قراءات ميدانية حجزها الخادم' },
  { key: 'disconnections.field', href: '/disconnections', group: 'field', title: 'قوائم القطع', detail: 'الإنذار وتأكيد القطع' },
  { key: 'collections.search', href: '/collections', group: 'collections', title: 'التحصيل', detail: 'البحث عن مشترك وتسجيل دفعة' },
  { key: 'subscriptions.browse', href: '/collections/browse', group: 'collections', title: 'المشتركون', detail: 'تصفّح المشتركين وتصفيتهم' },
  { key: 'subscriptions.create', href: '/subscribers/new', group: 'collections', title: 'مشترك جديد', detail: 'تسجيل مشترك في فرعك' },
  { key: 'segments.manage', href: '/segments', group: 'collections', title: 'تصنيف الزبائن', detail: 'التصنيفات وعدد مشتركيها' },
  { key: 'collections.summary', href: '/collections/summary', group: 'collections', title: 'ملخص تحصيلي', detail: 'اليوم والأيام الأخيرة والصندوق الحالي' },
  { key: 'messages.subscribers', href: '/messages', group: 'collections', title: 'الرسائل', detail: 'رسائل المشتركين' },
  { key: 'cash_boxes.mine', href: '/cash-box', group: 'finance', title: 'صندوقي', detail: 'صناديقك ودفعاتها' },
  { key: 'cash_boxes.mine_actions', href: '/cash-box', group: 'finance', title: 'صندوقي', detail: 'تأكيد الإغلاق والرد على الملاحظات' },
  { key: 'cash_boxes.branch', href: '/cash-boxes/branch', group: 'finance', title: 'صناديق الفرع', detail: 'الاستلام والاعتماد' },
  { key: 'audit.approvals', href: '/cash-boxes/branch', group: 'finance', title: 'موافقات التدقيق', detail: 'تدقيق الصناديق والحوالات' },
  { key: 'audit.transactions', href: '/manage/transaction-audit', group: 'finance', title: 'سجل تدقيق الحركات', detail: 'التعديلات والإلغاءات' },
  { key: 'finance.ledger', href: '/manage/ledger', group: 'finance', title: 'السجل المالي', detail: 'كل الحركات وإجمالياتها' },
  { key: 'finance.receivables', href: '/manage/receivables', group: 'finance', title: 'أعمار الديون', detail: 'الديون حسب قِدمها' },
  { key: 'dashboard', href: '/manage/dashboard', group: 'reports', title: 'لوحة المؤشرات', detail: 'التحصيل والمشتركون والقراءات' },
  { key: 'reports.summary', href: '/manage/report', group: 'reports', title: 'التقرير المالي', detail: 'حركة الفترة ومقارنتها' },
  { key: 'reports.branch_performance', href: '/manage/branches', group: 'reports', title: 'أداء الفروع', detail: 'ترتيب الفروع وفرقها' },
];

/**
 * The cards for these screens, in the catalog's order, one per destination.
 * «مراجعة وإرسال القراءات» also shows while readings wait on the phone, even if
 * the server stopped listing it (field_shell.dart:320-330).
 */
export function homeCards(screens: Screen[], queuedReadings: number): CatalogEntry[] {
  const keys = new Set(screens.map((screen) => screen.key));
  if (queuedReadings > 0) {
    keys.add('readings.sync');
  }
  const seen = new Set<string>();
  return CATALOG.filter((entry) => {
    if (!keys.has(entry.key) || seen.has(String(entry.href))) {
      return false;
    }
    seen.add(String(entry.href));
    return true;
  });
}

/** The cards in their groups, groups without a card left out. */
export function groupedHomeCards(screens: Screen[], queuedReadings: number): { group: CatalogGroup; title: string; cards: CatalogEntry[] }[] {
  const cards = homeCards(screens, queuedReadings);
  return (Object.keys(GROUP_TITLES) as CatalogGroup[])
    .map((group) => ({ group, title: GROUP_TITLES[group], cards: cards.filter((card) => card.group === group) }))
    .filter((section) => section.cards.length > 0);
}

export function hasScreen(screens: Screen[] | undefined, key: string): boolean {
  return (screens ?? []).some((screen) => screen.key === key);
}
