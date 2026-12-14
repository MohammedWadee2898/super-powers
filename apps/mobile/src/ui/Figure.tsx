import { Text, View } from 'react-native';

import { ltr } from './Ltr';

export type FigureTone = 'neutral' | 'pay' | 'owe' | 'warn';

const toneClass: Record<FigureTone, string> = {
  neutral: 'text-foreground',
  pay: 'text-success',
  owe: 'text-danger',
  warn: 'text-warning',
};

/** A labelled number (money, a count), large and left to right, with an optional unit. */
export function Figure({ label, value, unit, tone = 'neutral', large = false }: { label: string; value: string; unit?: string; tone?: FigureTone; large?: boolean }) {
  return (
    <View className="gap-1" accessible accessibilityLabel={`${label}: ${value}${unit ? ` ${unit}` : ''}`}>
      <Text className="text-sm text-muted">{label}</Text>
      <Text className={`${large ? 'text-3xl' : 'text-xl'} font-bold ${toneClass[tone]}`}>
        {ltr(value)}
        {unit ? ` ${unit}` : ''}
      </Text>
    </View>
  );
}
