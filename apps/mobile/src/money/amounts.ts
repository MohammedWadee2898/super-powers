import type { CurrencyCode, Me } from '@/api/types';

/**
 * Money rules ported from the Flutter collector screens
 * (split_payment_page.dart, payment_form.dart, app_identity.dart).
 * Amounts that are added up are whole agorot (cents), never floats.
 */

/** "10.10" → 1010; null for anything the server would refuse (max 1,000,000.00). */
export function amountCents(value: string): number | null {
  const match = /^(\d+)(?:\.(\d{1,2}))?$/.exec(value.trim());
  if (!match) {
    return null;
  }
  const whole = Number(match[1]);
  if (!Number.isSafeInteger(whole) || whole > 1_000_000) {
    return null;
  }
  const cents = whole * 100 + Number((match[2] ?? '').padEnd(2, '0'));
  return cents <= 100_000_000 ? cents : null;
}

/** 1010 → "10.10", the text the API takes. */
export function centsToAmount(cents: number): string {
  const sign = cents < 0 ? '-' : '';
  const absolute = Math.abs(cents);
  return `${sign}${Math.floor(absolute / 100)}.${String(absolute % 100).padStart(2, '0')}`;
}

/** The company's exchange rates by currency; a currency with no rate cannot be taken. */
export function exchangeRatesFrom(currencies: Me['payment']['currencies']): Partial<Record<CurrencyCode, string>> {
  const rates: Partial<Record<CurrencyCode, string>> = {};
  for (const currency of currencies ?? []) {
    if (currency.rate !== null && Number(currency.rate) > 0) {
      rates[currency.code] = currency.rate;
    }
  }
  return rates;
}

/**
 * The amount in shekels, rounded half up to the agora from the decimal text as
 * the server records it: 2.5 USD at 3.53 is 8.83, not 8.82. Null when the
 * amount or the rate cannot be read.
 */
export function inShekelsCents(amount: string, rate: string): number | null {
  const amountMatch = /^(\d+)(?:\.(\d+))?$/.exec(amount.trim());
  const rateMatch = /^(\d+)(?:\.(\d+))?$/.exec(rate.trim());
  if (!amountMatch || !rateMatch) {
    return null;
  }
  const amountDecimals = amountMatch[2] ?? '';
  const rateDecimals = rateMatch[2] ?? '';
  const product = BigInt(amountMatch[1] + amountDecimals) * BigInt(rateMatch[1] + rateDecimals);
  const scale = amountDecimals.length + rateDecimals.length;
  if (scale <= 2) {
    return Number(product * 10n ** BigInt(2 - scale));
  }
  const divisor = 10n ** BigInt(scale - 2);
  return Number((product + divisor / 2n) / divisor);
}

/**
 * Money as the website writes it (resources/js/lib/format.js formatMoney), always
 * left to right: two decimals only when there are any. 1250.5 → "1,250.50", 1250 → "1,250".
 */
export function formatMoney(value: string | number | null | undefined): string {
  const number = Number(value ?? 0);
  const cents = Math.round((Number.isFinite(number) ? number : 0) * 100) || 0;
  const fixed = (Math.abs(cents) / 100).toFixed(cents % 100 === 0 ? 0 : 2);
  const [whole, fraction] = fixed.split('.');
  return `${cents < 0 ? '-' : ''}${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',')}${fraction ? `.${fraction}` : ''}`;
}

/**
 * A key of the amount keypad: a digit, '.', 'delete' or 'clear'; at most ten
 * characters and two decimals (payment_form.dart enterAmount).
 */
export function enterAmountKey(current: string, key: string): string {
  if (key === '000') {
    return ['0', '0', '0'].reduce((value, digit) => enterAmountKey(value, digit), current);
  }
  if (key === 'clear') {
    return '';
  }
  if (key === 'delete') {
    return current.slice(0, -1);
  }
  if (key === '.') {
    return current.includes('.') ? current : `${current === '' ? '0' : current}.`;
  }
  if (current.length >= 10 || (current.includes('.') && (current.split('.').pop() ?? '').length >= 2)) {
    return current;
  }
  return current === '0' ? key : `${current}${key}`;
}

/** Arabic-Indic and Persian digits to Latin, so amounts typed on any keyboard are read. */
export function latinDigits(value: string): string {
  return value.replace(/[٠-٩۰-۹]/g, (digit) => String((digit.charCodeAt(0) & 0xf) % 10)).replace(/[٫,]/g, '.');
}
