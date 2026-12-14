import { Checkbox } from 'heroui-native';
import { Pressable, Text } from 'react-native';

/** A labelled box to tick; the whole row is the touch target. */
export function CheckBox({ label, checked, onChange, isDisabled = false }: { label: string; checked: boolean; onChange: (checked: boolean) => void; isDisabled?: boolean }) {
  return (
    <Pressable
      className="min-h-12 flex-row items-center gap-3"
      onPress={() => onChange(!checked)}
      disabled={isDisabled}
      accessibilityRole="checkbox"
      accessibilityLabel={label}
      accessibilityState={{ checked, disabled: isDisabled }}
    >
      <Checkbox isSelected={checked} onSelectedChange={onChange} isDisabled={isDisabled} accessible={false} />
      <Text className="flex-1 text-base text-foreground">{label}</Text>
    </Pressable>
  );
}
