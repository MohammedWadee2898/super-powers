import type { Href } from 'expo-router';

import type { Screen } from '@/api/types';

/** A field screen this build knows: where it opens and how the home card names it. */
export interface CatalogEntry {
  key: string;
  href: Href;
  title: string;
  detail: string;
}

/**
 * screens[] from GET /me → the home cards (MOBILE-APP.md section 5). A key this
 * build does not know is ignored, so the server can add screens without
 * breaking older apps. Screens only show what the server lists; the server
 * still checks every request. «الحساب» is always on the home screen, since
 * signing out must always be possible.
 */
const CATALOG: CatalogEntry[] = [
  { key: 'readings.entry', href: '/readings', title: 'إدخال القراءات', detail: 'قراءات الطبلونات المسندة إليك، تعمل دون اتصال' },
  { key: 'readings.sync', href: '/readings/queue', title: 'مراجعة وإرسال القراءات', detail: 'القراءات المحفوظة على الهاتف' },
  { key: 'readings.weekly', href: '/readings/weekly', title: 'القراءات الأسبوعية', detail: 'قراءات الأسبوع وحالتها' },
  { key: 'readings.distribution', href: '/readings/distribution', title: 'توزيع القراءات', detail: 'الطبلونات على القرّاء' },
  { key: 'collections.search', href: '/collections', title: 'التحصيل', detail: 'البحث عن مشترك وتسجيل دفعة' },
  { key: 'cash_boxes.mine', href: '/cash-box', title: 'صندوقي', detail: 'صناديقك ودفعاتها' },
];

/**
 * The cards for these screens, in the catalog's order. «مراجعة وإرسال القراءات»
 * also shows while readings wait on the phone, even if the server stopped
 * listing it (field_shell.dart:320-330).
 */
export function homeCards(screens: Screen[], queuedReadings: number): CatalogEntry[] {
  const keys = new Set(screens.map((screen) => screen.key));
  if (queuedReadings > 0) {
    keys.add('readings.sync');
  }
  return CATALOG.filter((entry) => keys.has(entry.key));
}

export function hasScreen(screens: Screen[] | undefined, key: string): boolean {
  return (screens ?? []).some((screen) => screen.key === key);
}
