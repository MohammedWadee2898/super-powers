import { Alert } from 'heroui-native/alert';
import { View } from 'react-native';

import { SecondaryKey } from './Keys';

export type NoticeTone = 'info' | 'good' | 'warn' | 'bad';

const alertStatus = { info: 'accent', good: 'success', warn: 'warning', bad: 'danger' } as const;

/** A message about the screen's state, with an optional action under it. */
export function Notice({
  tone = 'info',
  title,
  description,
  actionLabel,
  onAction,
}: {
  tone?: NoticeTone;
  title: string;
  description?: string | null;
  actionLabel?: string;
  onAction?: () => void;
}) {
  return (
    <Alert status={alertStatus[tone]} accessibilityRole="alert">
      <Alert.Indicator />
      <Alert.Content>
        <Alert.Title>{title}</Alert.Title>
        {description ? <Alert.Description>{description}</Alert.Description> : null}
        {actionLabel && onAction ? (
          <View className="pt-2">
            <SecondaryKey onPress={onAction}>{actionLabel}</SecondaryKey>
          </View>
        ) : null}
      </Alert.Content>
    </Alert>
  );
}
