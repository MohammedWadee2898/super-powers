import { Button } from 'heroui-native';

interface KeyProps {
  children: string;
  onPress: () => void;
  isDisabled?: boolean;
}

/** The screen's main action (navy in light, amber in dark). */
export function PrimaryKey({ children, onPress, isDisabled = false }: KeyProps) {
  return (
    <Button variant="primary" size="lg" onPress={onPress} isDisabled={isDisabled} accessibilityLabel={children}>
      {children}
    </Button>
  );
}

/** A secondary action next to the main one. */
export function SecondaryKey({ children, onPress, isDisabled = false }: KeyProps) {
  return (
    <Button variant="secondary" size="lg" onPress={onPress} isDisabled={isDisabled} accessibilityLabel={children}>
      {children}
    </Button>
  );
}
