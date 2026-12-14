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

/** An action that removes or discards something. */
export function DangerKey({ children, onPress, isDisabled = false }: KeyProps) {
  return (
    <Button variant="danger-soft" size="lg" onPress={onPress} isDisabled={isDisabled} accessibilityLabel={children}>
      {children}
    </Button>
  );
}

/** A quiet action inside a row or a header (back, change company). */
export function QuietKey({ children, onPress, isDisabled = false }: KeyProps) {
  return (
    <Button variant="ghost" size="md" onPress={onPress} isDisabled={isDisabled} accessibilityLabel={children}>
      {children}
    </Button>
  );
}
