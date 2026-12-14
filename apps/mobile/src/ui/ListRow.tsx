import { useContext, type ReactNode } from 'react';
import { Pressable, Text, View } from 'react-native';

import { InTileContext } from './Layout';
import { Phrase, SEPARATOR } from './Phrase';
import { tokens } from './tokens';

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
        <Phrase text={title} draw={(text, key) => <Text key={key} className={tokens.text.title}>{text}</Text>} />
        {detail ? <Phrase text={detail} draw={(text, key) => <Text key={key} className={tokens.text.detail}>{text}</Text>} /> : null}
      </View>
      {trailing}
    </>
  );
  const className = `flex-row items-center ${tokens.gap.medium} ${inTile ? '' : `${tokens.rowHeight} ${tokens.tile}`}`;
  if (!onPress) {
    return <View className={className}>{content}</View>;
  }
  return (
    <Pressable className={className} onPress={onPress} accessibilityRole="button" accessibilityLabel={accessibilityLabel ?? title.split(SEPARATOR).join('، ')}>
      {content}
    </Pressable>
  );
}
