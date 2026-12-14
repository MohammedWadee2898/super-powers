import type { Me } from '@/api/types';
import type { IconName } from '@/ui';

import { hasScreen } from './catalog';

export interface TabDestination {
  key: 'home' | 'collections' | 'readings' | 'subscribers' | 'boxes' | 'more';
  label: string;
  icon: IconName;
  href: '/home' | '/collections' | '/readings' | '/collections/browse' | '/cash-boxes/branch' | '/cash-box' | '/more';
}

const HOME: TabDestination = { key: 'home', label: 'الرئيسية', icon: 'home', href: '/home' };
const MORE: TabDestination = { key: 'more', label: 'المزيد', icon: 'more', href: '/more' };
const COLLECTIONS: TabDestination = { key: 'collections', label: 'التحصيل', icon: 'wallet', href: '/collections' };
const READINGS: TabDestination = { key: 'readings', label: 'القراءات', icon: 'gauge', href: '/readings' };
const SUBSCRIBERS: TabDestination = { key: 'subscribers', label: 'المشتركون', icon: 'users', href: '/collections/browse' };
const BRANCH_BOXES: TabDestination = { key: 'boxes', label: 'الصناديق', icon: 'box', href: '/cash-boxes/branch' };
const MY_BOXES: TabDestination = { key: 'boxes', label: 'الصناديق', icon: 'box', href: '/cash-box' };

/** Field roles get the collector's tabs; every other role the admin's. */
export function isFieldRole(me: Me | null): boolean {
  return me === null || ['collector', 'data_entry'].includes(me.user.role);
}

/**
 * The four bottom tabs for this user, from their role and the screens the
 * server lists (a tab whose screen is not listed is left out):
 * collector الرئيسية، التحصيل، القراءات، المزيد; admin الرئيسية، المشتركون،
 * الصناديق، المزيد.
 */
export function tabsFor(me: Me | null): TabDestination[] {
  const screens = me?.screens;
  const middle = isFieldRole(me)
    ? [hasScreen(screens, 'collections.search') ? COLLECTIONS : null, hasScreen(screens, 'readings.entry') ? READINGS : null]
    : [
        hasScreen(screens, 'subscriptions.browse') ? SUBSCRIBERS : hasScreen(screens, 'collections.search') ? COLLECTIONS : null,
        hasScreen(screens, 'cash_boxes.branch') ? BRANCH_BOXES : hasScreen(screens, 'cash_boxes.mine') ? MY_BOXES : null,
      ];
  return [HOME, ...middle.filter((tab): tab is TabDestination => tab !== null), MORE];
}

/** The tab a route belongs to, so the bar shows only on the tabs' own screens. */
export function tabOf(pathname: string, tabs: TabDestination[]): TabDestination | null {
  return tabs.find((tab) => tab.href === pathname) ?? null;
}
