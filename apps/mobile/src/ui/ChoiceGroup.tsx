import { Button } from 'heroui-native/button';
import { View } from 'react-native';

/** One choice among a few (method, currency, bank): the chosen key is raised. */
export function ChoiceGroup<Value extends string>({
  label,
  options,
  value,
  onChange,
  isDisabled = false,
}: {
  label: string;
  options: { value: Value; label: string }[];
  value: Value | null;
  onChange: (value: Value) => void;
  isDisabled?: boolean;
}) {
  return (
    <View className="flex-row flex-wrap gap-2" accessibilityRole="radiogroup" accessibilityLabel={label}>
      {options.map((option) => (
        <Button
          key={option.value}
          variant={option.value === value ? 'primary' : 'secondary'}
          size="md"
          isDisabled={isDisabled}
          onPress={() => onChange(option.value)}
          accessibilityRole="radio"
          accessibilityLabel={option.label}
          accessibilityState={{ selected: option.value === value, disabled: isDisabled }}
        >
          {option.label}
        </Button>
      ))}
    </View>
  );
}
