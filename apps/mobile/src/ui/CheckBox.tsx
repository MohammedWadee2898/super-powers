import { Checkbox } from 'heroui-native';
import { Pressable, Text } from 'react-native';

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
      accessibilityState={{ checked, disabled: isDisabled }}
    >
      <Checkbox isSelected={checked} onSelectedChange={onChange} isDisabled={isDisabled} accessible={false} />
      <Text className={`flex-1 ${tokens.text.body}`}>{label}</Text>
    </Pressable>
  );
}
