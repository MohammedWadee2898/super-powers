import { Checkbox } from 'heroui-native/checkbox';
import { Pressable, Text, View } from 'react-native';

import { Phrase } from './Phrase';
import { tokens } from './tokens';
import { useTakenOver } from './useTakenOver';

/** A labelled box to tick; the whole row is the touch target. */
export function CheckBox({ label, checked, onChange, isDisabled = false }: { label: string; checked: boolean; onChange: (checked: boolean) => void; isDisabled?: boolean }) {
  const takenOver = useTakenOver();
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
        {/* Until the app takes over a page rendered at build time, an empty box of HeroUI's own size and look. */}
        {takenOver ? <Checkbox isSelected={checked} isDisabled={isDisabled} accessible={false} focusable={false} role="presentation" aria-checked={undefined} tabIndex={-1} /> : <View className="checkbox__root checkbox__root--variant-primary" />}
      </View>
      <View className="flex-1">
        <Phrase text={label} draw={(text, key) => <Text key={key} className={tokens.text.body}>{text}</Text>} />
      </View>
    </Pressable>
  );
}
