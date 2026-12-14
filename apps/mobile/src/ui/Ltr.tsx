import type { ReactNode } from 'react';
import { Text } from 'react-native';

/**
 * Numbers, account numbers and money read left to right inside Arabic text:
 * the string is wrapped in Unicode isolates (LRI … PDI), the native
 * equivalent of <bdi dir="ltr"> on the website.
 */
export function ltr(value: string | number | null | undefined): string {
  return `⁦${value ?? '—'}⁩`;
}

/** A left-to-right run of text inside a line. */
export function LtrText({ children, className }: { children: ReactNode; className?: string }) {
  return (
    <Text className={className} style={{ writingDirection: 'ltr' }}>
      {typeof children === 'string' || typeof children === 'number' ? ltr(children) : children}
    </Text>
  );
}
