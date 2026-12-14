import { Pressable, Text, View } from 'react-native';

import { Icon } from './icons';
import { ltr } from './Ltr';
import { tokens } from './tokens';
import { useKitColors } from './useKitColors';

const ROWS = [
  ['1', '2', '3'],
  ['4', '5', '6'],
  ['7', '8', '9'],
  ['000', '0', 'delete'],
] as const;

/**
 * The payment amount: large (44px), left to right, typed on the app's own
 * keypad (laid out 1 2 3 … 000 0 ⌫ in every language), with quick amounts.
 */
export function AmountPad({
  label,
  value,
  unit,
  onKey,
  chips = [],
  isDisabled = false,
  deleteLabel,
  pointLabel,
}: {
  label: string;
  value: string;
  unit?: string;
  onKey: (key: string) => void;
  chips?: { label: string; onPress: () => void }[];
  isDisabled?: boolean;
  deleteLabel: string;
  pointLabel: string;
}) {
  const colors = useKitColors();
  return (
    <View className={tokens.gap.medium}>
      <View className="items-center" accessible accessibilityLabel={`${label}: ${value || '0'}${unit ? ` ${unit}` : ''}`}>
        <Text className={tokens.text.label}>{label}</Text>
        <Text className={tokens.text.amount} style={tokens.digits}>
          {ltr(value || '0')}
          {unit ? <Text className={tokens.text.label}>{` ${unit}`}</Text> : null}
        </Text>
      </View>
      {chips.length > 0 ? (
        <View className={`flex-row flex-wrap justify-center ${tokens.gap.small}`}>
          {chips.map((chip) => (
            <Pressable key={chip.label} onPress={chip.onPress} disabled={isDisabled} className={`${tokens.pill} ${tokens.touchHeight} ${tokens.soft.neutral} justify-center`} accessibilityRole="button" accessibilityLabel={chip.label}>
              <Text className={`${tokens.font.medium} text-sm text-foreground`}>{chip.label}</Text>
            </Pressable>
          ))}
        </View>
      ) : null}
      <View className={tokens.gap.small} style={{ direction: 'ltr' }}>
        {ROWS.map((row) => (
          <View key={row.join()} className={`flex-row ${tokens.gap.small}`}>
            {row.map((key) => (
              <Pressable
                key={key}
                onPress={() => onKey(key)}
                disabled={isDisabled}
                className={`h-14 flex-1 items-center justify-center ${tokens.key} border border-line bg-surface`}
                accessibilityRole="button"
                accessibilityLabel={key === 'delete' ? deleteLabel : key}
                accessibilityState={{ disabled: isDisabled }}
              >
                {key === 'delete' ? <Icon name="backspace" color={colors.foreground} /> : <Text className={`${tokens.font.bold} text-2xl text-foreground`}>{key}</Text>}
              </Pressable>
            ))}
          </View>
        ))}
        <Pressable onPress={() => onKey('.')} disabled={isDisabled} className={`h-12 items-center justify-center ${tokens.key} bg-default`} accessibilityRole="button" accessibilityLabel={pointLabel}>
          <Text className={`${tokens.font.bold} text-2xl text-foreground`}>.</Text>
        </Pressable>
      </View>
    </View>
  );
}
