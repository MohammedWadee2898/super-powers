import { Spinner } from 'heroui-native';
import { Text, View } from 'react-native';

/** Waiting for the server. */
export function LoadingState({ label = 'جارٍ التحميل…' }: { label?: string }) {
  return (
    <View className="items-center gap-3 py-8" accessibilityRole="progressbar" accessibilityLabel={label}>
      <Spinner />
      <Text className="text-base text-muted">{label}</Text>
    </View>
  );
}

/** Nothing to show, said plainly. */
export function EmptyState({ label }: { label: string }) {
  return (
    <View className="items-center py-8">
      <Text className="text-center text-base text-muted">{label}</Text>
    </View>
  );
}
