import { amountCents, centsToAmount } from './amounts';

export interface QuickAmount {
  key: 'half' | 'month' | 'all';
  amount: string;
}

/**
 * The pay screen's quick amounts, in shekels: half of what is owed (rounded to
 * the agora), one month (the subscriber's own minimum payment) and all of it.
 * Nothing when nothing is owed; a quick amount equal to another is left out.
 */
export function quickAmounts(balance: string, minimumPayment: string | null | undefined): QuickAmount[] {
  const owed = amountCents(Number(balance) > 0 ? Number(balance).toFixed(2) : '0') ?? 0;
  if (owed <= 0) {
    return [];
  }
  const month = minimumPayment ? amountCents(Number(minimumPayment).toFixed(2)) : null;
  const choices: QuickAmount[] = [
    { key: 'half', amount: centsToAmount(Math.round(owed / 2)) },
    ...(month && month > 0 && month < owed ? [{ key: 'month' as const, amount: centsToAmount(month) }] : []),
    { key: 'all', amount: centsToAmount(owed) },
  ];
  return choices.filter((choice, index) => choices.findIndex((other) => other.amount === choice.amount) === index);
}
