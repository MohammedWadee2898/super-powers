import type { ReactNode } from 'react';
import { Pressable, Text, View } from 'react-native';

/** A row of a list: a title, a detail line and something at its end; pressable when `onPress` is given. */
export function ListRow({ title, detail, trailing, onPress, accessibilityLabel }: { title: string; detail?: string | null; trailing?: ReactNode; onPress?: () => void; accessibilityLabel?: string }) {
  const content = (
    <>
      <View className="flex-1 gap-1">
        <Text className="text-base font-semibold text-foreground">{title}</Text>
        {detail ? <Text className="text-sm text-muted">{detail}</Text> : null}
      </View>
      {trailing}
    </>
  );
  const className = 'min-h-16 flex-row items-center gap-3 rounded-2xl bg-surface px-4 py-3';
  if (!onPress) {
    return <View className={className}>{content}</View>;
  }
  return (
    <Pressable className={className} onPress={onPress} accessibilityRole="button" accessibilityLabel={accessibilityLabel ?? title}>
      {content}
    </Pressable>
  );
}
