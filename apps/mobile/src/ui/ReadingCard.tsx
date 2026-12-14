import type { ReactNode } from 'react';
import { Text, TextInput, View } from 'react-native';

import { Phrase } from './Phrase';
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
 * previous reading (its number large and bold), a 64dp input (left to right)
 * and, once a value is typed, the verdict strip (green, amber or red).
 */
export function ReadingCard({
  title,
  detail,
  previous,
  inputLabel,
  value,
  onChangeText,
  verdict,
  footer,
}: {
  title: string;
  detail: string;
  /** The previous reading: its label muted, the number bold in ink. */
  previous: { label: string; value: string };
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
        <Phrase text={detail} draw={(text, key) => <Text key={key} className={tokens.text.detail}>{text}</Text>} />
      </View>
      <View className={`flex-row items-baseline ${tokens.gap.small}`} accessible accessibilityLabel={`${previous.label}: ${previous.value}`}>
        <Text className={tokens.text.label}>{previous.label}</Text>
        <Text className={`${tokens.font.bold} text-2xl text-foreground`} style={tokens.digits}>
          {previous.value}
        </Text>
      </View>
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
