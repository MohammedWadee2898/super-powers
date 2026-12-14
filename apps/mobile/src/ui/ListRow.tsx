import type { ReactNode } from 'react';
import { Pressable, Text, View } from 'react-native';

import { tokens } from './tokens';

/** A row of a list: a title, a detail line and something at its end; pressable when `onPress` is given. */
export function ListRow({ title, detail, trailing, onPress, accessibilityLabel }: { title: string; detail?: string | null; trailing?: ReactNode; onPress?: () => void; accessibilityLabel?: string }) {
  const content = (
    <>
      <View className={`flex-1 ${tokens.gap.tight}`}>
        <Text className={tokens.text.title}>{title}</Text>
        {detail ? <Text className={tokens.text.detail}>{detail}</Text> : null}
      </View>
      {trailing}
    </>
  );
  const className = `${tokens.rowHeight} flex-row items-center ${tokens.gap.medium} ${tokens.tile}`;
  if (!onPress) {
    return <View className={className}>{content}</View>;
  }
  return (
    <Pressable className={className} onPress={onPress} accessibilityRole="button" accessibilityLabel={accessibilityLabel ?? title}>
      {content}
    </Pressable>
  );
}
