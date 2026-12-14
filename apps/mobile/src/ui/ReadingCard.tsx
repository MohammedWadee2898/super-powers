import type { ReactNode } from 'react';
import { Text, TextInput, View } from 'react-native';

import { tokens } from './tokens';

export type DotState = 'done' | 'ready' | 'current' | 'empty';

const dotClass: Record<DotState, string> = {
  done: 'bg-pay',
  ready: 'bg-foreground',
  current: 'bg-amber w-5',
  empty: 'bg-line',
};

/** One dot per subscriber of the box: saved, ready to save, the current one, or not yet typed. */
export function ProgressDots({ states, label }: { states: DotState[]; label: string }) {
  return (
    <View className={`flex-row flex-wrap justify-center ${tokens.gap.tight}`} accessible accessibilityLabel={label}>
      {states.map((state, index) => (
        <View key={index} className={`h-2 w-2 rounded-full ${dotClass[state]}`} />
      ))}
    </View>
  );
}

/**
 * The reading being typed: an amber-bordered card with the subscriber, the
 * previous reading, a 64dp input (left to right) and the verdict strip.
 */
export function ReadingCard({
  title,
  detail,
  previousLabel,
  inputLabel,
  value,
  onChangeText,
  verdict,
  footer,
}: {
  title: string;
  detail: string;
  previousLabel: string;
  inputLabel: string;
  value: string;
  onChangeText: (value: string) => void;
  verdict: { text: string; tone: 'bad' | 'warning' | 'good' } | null;
  footer?: ReactNode;
}) {
  const strip = verdict ? { bad: `${tokens.soft.owe} ${tokens.tone.owe}`, warning: `${tokens.soft.warn} text-foreground`, good: `${tokens.soft.pay} ${tokens.tone.pay}` }[verdict.tone] : '';
  return (
    <View className={`${tokens.focusTile} ${tokens.gap.medium}`}>
      <View className={tokens.gap.tight}>
        <Text className={tokens.text.title}>{title}</Text>
        <Text className={tokens.text.detail}>{detail}</Text>
      </View>
      <Text className={tokens.text.label}>{previousLabel}</Text>
      <TextInput
        value={value}
        onChangeText={onChangeText}
        keyboardType="decimal-pad"
        accessibilityLabel={inputLabel}
        className={tokens.readingInput}
        style={[tokens.digits, { writingDirection: 'ltr', textAlign: 'left' }]}
        autoCorrect={false}
      />
      {verdict ? (
        <View className={`rounded-[14px] px-3 py-2 ${strip}`} accessibilityRole="alert">
          <Text className={`${tokens.font.medium} text-sm ${strip}`}>{verdict.text}</Text>
        </View>
      ) : null}
      {footer}
    </View>
  );
}
