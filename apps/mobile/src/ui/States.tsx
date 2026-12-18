import { Skeleton } from 'heroui-native/skeleton';
import { Text, View } from 'react-native';
import { useReducedMotion } from 'react-native-reanimated';

import { tokens } from './tokens';

/** Waiting for the server: skeleton rows shaped like the list to come (no spinner). */
export function LoadingState({ label = 'جارٍ التحميل…', rows = 3 }: { label?: string; rows?: number }) {
  const reduceMotion = useReducedMotion();
  return (
    <View className={tokens.gap.medium} accessibilityRole="progressbar" accessibilityLabel={label}>
      {Array.from({ length: rows }, (_, index) => (
        <View key={index} className={`${tokens.rowHeight} ${tokens.tile} justify-center ${tokens.gap.small}`}>
          <Skeleton className="h-4 w-2/3 rounded-md" animation={reduceMotion ? 'disable-all' : undefined} />
          <Skeleton className="h-3 w-1/3 rounded-md" animation={reduceMotion ? 'disable-all' : undefined} />
        </View>
      ))}
    </View>
  );
}

/** Nothing to show, said plainly. */
export function EmptyState({ label }: { label: string }) {
  return (
    <View className="items-center py-8">
      <Text className={`text-center ${tokens.text.detail}`}>{label}</Text>
    </View>
  );
}
