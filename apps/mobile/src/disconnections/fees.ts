import type { DisconnectionItem } from '@/api/adminTypes';
import { amountCents, centsToAmount } from '@/money/amounts';

/** A list item that can still be warned or disconnected. */
export function canActOn(item: DisconnectionItem): boolean {
  return item.status === 'scheduled';
}

/**
 * The fee charged for each ticked item: the one typed by a user who may change
 * it, otherwise the item's own fee or the company's usual one. Null when a fee
 * is not a valid amount.
 */
export function disconnectionFees(items: DisconnectionItem[], selected: ReadonlySet<number>, typedFee: string | null, usualFee: string): { fees: Record<string, string>; total: string } | null {
  const fees: Record<string, string> = {};
  let total = 0;
  for (const item of items.filter((entry) => selected.has(entry.id) && canActOn(entry))) {
    const fee = (typedFee ?? item.fee ?? usualFee).trim();
    const cents = amountCents(fee);
    if (cents === null) {
      return null;
    }
    fees[String(item.id)] = fee;
    total += cents;
  }
  return { fees, total: centsToAmount(total) };
}
