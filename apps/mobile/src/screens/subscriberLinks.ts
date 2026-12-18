import type { Screen, SubscriptionDetail } from '@/api/types';
import { ar } from '@/i18n/ar';

import { hasScreen } from './catalog';

/**
 * The pages reached from a subscriber's page: each needs the screen in the
 * user's screens[] and the right in the page's own permissions.
 */
export function subscriberLinks(detail: SubscriptionDetail, screens: Screen[] | undefined): { label: string; path: string }[] {
  const { permissions, messaging } = detail;
  const id = detail.subscription.id;
  const links: ({ label: string; path: string } | null)[] = [
    hasScreen(screens, 'subscriptions.statement') && permissions.view_statement ? { label: ar.subscriberLinks.statement, path: `/collections/${id}/statement` } : null,
    hasScreen(screens, 'collections.history') && permissions.view_history ? { label: ar.subscriberLinks.history, path: `/collections/${id}/history` } : null,
    hasScreen(screens, 'collections.adjustment') && (permissions.add_charge || permissions.add_discount || permissions.add_clearing) ? { label: ar.subscriberLinks.adjust, path: `/collections/${id}/adjust` } : null,
    // The edit and the phone change share SubscriptionPolicy::update (update_phone).
    hasScreen(screens, 'subscriptions.edit') && permissions.update_phone ? { label: ar.subscriberForm.edit, path: `/subscribers/${id}/edit` } : null,
    hasScreen(screens, 'subscriptions.browse') && permissions.update_phone ? { label: ar.subscriberLinks.phone, path: `/collections/${id}/phone` } : null,
    (hasScreen(screens, 'messages.send') && messaging?.can_send) || (hasScreen(screens, 'messages.history') && messaging?.can_view_history) ? { label: ar.subscriberLinks.messages, path: `/collections/${id}/messages` } : null,
    hasScreen(screens, 'payments.receipt') && detail.last_payment ? { label: ar.subscriberLinks.lastReceipt, path: `/collections/${id}/receipt/${detail.last_payment.id}` } : null,
  ];
  return links.filter((link): link is { label: string; path: string } => link !== null);
}
