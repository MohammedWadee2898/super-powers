import { useContext, type ReactNode } from 'react';
import { Pressable, Text, View } from 'react-native';

import { InTileContext } from './Layout';
import { tokens } from './tokens';

/**
 * A line that starts with a number or code (an LTR isolate) would otherwise be
 * laid out left to right as a whole; a right-to-left mark first keeps the
 * Arabic line's order on every platform.
 */
const rtl = (text: string): string => (text.startsWith('\u2066') ? `\u200F${text}` : text);

/**
 * A row of a list: a title, a detail line and something at its end; pressable
 * when `onPress` is given. On its own it is a card; inside a Tile it is
 * plain, so a card never sits in a card.
 */
export function ListRow({ title, detail, trailing, onPress, accessibilityLabel }: { title: string; detail?: string | null; trailing?: ReactNode; onPress?: () => void; accessibilityLabel?: string }) {
  const inTile = useContext(InTileContext);
  const content = (
    <>
      <View className={`flex-1 ${tokens.gap.tight}`}>
        <Text className={tokens.text.title}>{rtl(title)}</Text>
        {detail ? <Text className={tokens.text.detail}>{rtl(detail)}</Text> : null}
      </View>
      {trailing}
    </>
  );
  const className = `flex-row items-center ${tokens.gap.medium} ${inTile ? '' : `${tokens.rowHeight} ${tokens.tile}`}`;
  if (!onPress) {
    return <View className={className}>{content}</View>;
  }
  return (
    <Pressable className={className} onPress={onPress} accessibilityRole="button" accessibilityLabel={accessibilityLabel ?? title}>
      {content}
    </Pressable>
  );
}
