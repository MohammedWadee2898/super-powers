import { Button } from 'heroui-native/button';

import { tokens } from './tokens';

interface KeyProps {
  children: string;
  onPress: () => void;
  isDisabled?: boolean;
}

/** The screen's main action (navy in light, amber in dark), 54dp, kept at the bottom by Screen's footer. */
export function PrimaryKey({ children, onPress, isDisabled = false }: KeyProps) {
  return (
    <Button variant="primary" size="lg" className={tokens.primaryKey} onPress={onPress} isDisabled={isDisabled} accessibilityLabel={children}>
      {children}
    </Button>
  );
}

/** A secondary action next to the main one. */
export function SecondaryKey({ children, onPress, isDisabled = false }: KeyProps) {
  return (
    <Button variant="secondary" size="lg" className={tokens.key} onPress={onPress} isDisabled={isDisabled} accessibilityLabel={children}>
      {children}
    </Button>
  );
}

/** An action that removes or discards something. */
export function DangerKey({ children, onPress, isDisabled = false }: KeyProps) {
  return (
    <Button variant="danger-soft" size="lg" className={tokens.key} onPress={onPress} isDisabled={isDisabled} accessibilityLabel={children}>
      {children}
    </Button>
  );
}

/** A quiet action inside a row or a header (back, change company). */
export function QuietKey({ children, onPress, isDisabled = false }: KeyProps) {
  return (
    <Button variant="ghost" size="md" className={tokens.key} onPress={onPress} isDisabled={isDisabled} accessibilityLabel={children}>
      {children}
    </Button>
  );
}
