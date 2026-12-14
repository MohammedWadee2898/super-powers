import { Text, View } from 'react-native';

import { ltr } from './Ltr';
import { tokens } from './tokens';

export type FigureTone = 'neutral' | 'pay' | 'owe' | 'warn';


/** A labelled number (money, a count), large and left to right, with an optional unit. */
export function Figure({ label, value, unit, tone = 'neutral', large = false }: { label: string; value: string; unit?: string; tone?: FigureTone; large?: boolean }) {
  return (
    <View className={tokens.gap.tight} accessible accessibilityLabel={`${label}: ${value}${unit ? ` ${unit}` : ''}`}>
      <Text className={tokens.text.label}>{label}</Text>
      <Text className={`${large ? tokens.text.figureLarge : tokens.text.figure} ${tokens.tone[tone]}`}>
        {ltr(value)}
        {unit ? ` ${unit}` : ''}
      </Text>
    </View>
  );
}
