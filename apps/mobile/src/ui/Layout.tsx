import type { ReactElement, ReactNode } from 'react';
import { FlatList, View, type ListRenderItem } from 'react-native';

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

/** A raised block on the page, holding a row and what belongs to it. */
export function Tile({ children }: { children: ReactNode }) {
  return <View className={`${tokens.gap.small} ${tokens.tile}`}>{children}</View>;
}

/** A long list that scrolls on its own (inside a Screen without `scroll`). */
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
    <FlatList
      data={data}
      keyExtractor={(item) => String(keyOf(item))}
      renderItem={render}
      contentContainerClassName={`${tokens.gap.medium} pb-6`}
      keyboardShouldPersistTaps="handled"
      ListEmptyComponent={empty}
      ListFooterComponent={footer}
    />
  );
}
