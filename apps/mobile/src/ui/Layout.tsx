import { createContext, type ReactElement, type ReactNode } from 'react';
import { View } from 'react-native';

import { RecycledList, type ListRenderItem } from './RecycledList';
import { tokens, type Gap } from './tokens';

/** Things side by side, wrapping on a narrow phone. */
export function Row({ children, gap = 'small', align = 'center', spread = false }: { children: ReactNode; gap?: Gap; align?: 'start' | 'center' | 'end'; spread?: boolean }) {
  const alignClass = { start: 'items-start', center: 'items-center', end: 'items-end' }[align];
  return <View className={`flex-row flex-wrap ${alignClass} ${spread ? 'justify-between' : ''} ${tokens.gap[gap]}`}>{children}</View>;
}

/** Things one under the other. */
export function Stack({ children, gap = 'small', align }: { children: ReactNode; gap?: Gap; align?: 'end' }) {
  return <View className={`${tokens.gap[gap]} ${align === 'end' ? 'items-end' : ''}`}>{children}</View>;
}

/** Whether a row sits inside a Tile, which already draws the card (a row then draws none of its own). */
export const InTileContext = createContext(false);

/** A raised block on the page, holding a row and what belongs to it. */
export function Tile({ children }: { children: ReactNode }) {
  return (
    <InTileContext.Provider value={true}>
      <View className={`${tokens.gap.small} ${tokens.tile}`}>{children}</View>
    </InTileContext.Provider>
  );
}

/**
 * A long list that scrolls on its own (inside a Screen without `scroll`),
 * recycled by FlashList so a few hundred rows stay smooth on a modest phone
 * (FlatList on the web, RecycledList.web.ts).
 */
export function DataList<Item>({
  data,
  keyOf,
  render,
  empty,
  footer,
}: {
  data: readonly Item[];
  keyOf: (item: Item) => string | number;
  render: ListRenderItem<Item>;
  empty?: ReactElement;
  footer?: ReactElement;
}) {
  return (
    <RecycledList
      data={data}
      keyExtractor={(item) => String(keyOf(item))}
      renderItem={render}
      ItemSeparatorComponent={ListGap}
      contentContainerStyle={{ paddingBottom: 24 }}
      keyboardShouldPersistTaps="handled"
      ListEmptyComponent={empty}
      ListFooterComponent={footer ? <View className="pt-3">{footer}</View> : undefined}
    />
  );
}

function ListGap() {
  return <View className="h-3" />;
}
