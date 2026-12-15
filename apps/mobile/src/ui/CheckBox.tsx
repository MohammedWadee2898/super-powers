import { Checkbox } from 'heroui-native/checkbox';
import { Pressable, Text, View } from 'react-native';

import { Phrase } from './Phrase';
import { tokens } from './tokens';

/** A labelled box to tick; the whole row is the touch target. */
export function CheckBox({ label, checked, onChange, isDisabled = false }: { label: string; checked: boolean; onChange: (checked: boolean) => void; isDisabled?: boolean }) {
  return (
    <Pressable
      className={`${tokens.touchHeight} flex-row items-center ${tokens.gap.medium}`}
      onPress={() => onChange(!checked)}
      disabled={isDisabled}
      accessibilityRole="checkbox"
      accessibilityLabel={label}
      aria-checked={checked}
      aria-disabled={isDisabled}
    >
      {/* The row is the one checkbox screen readers meet; the drawn box is only its picture. */}
      <View aria-hidden pointerEvents="none">
        <Checkbox isSelected={checked} isDisabled={isDisabled} accessible={false} focusable={false} />
      </View>
      <View className="flex-1">
        <Phrase text={label} draw={(text, key) => <Text key={key} className={tokens.text.body}>{text}</Text>} />
      </View>
    </Pressable>
  );
}
