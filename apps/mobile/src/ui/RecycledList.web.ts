/**
 * The web app's long list: React Native Web's FlatList, already in the page,
 * instead of FlashList's recycler (a lighter first load; a browser handles a
 * few hundred rows without recycling).
 */
export { FlatList as RecycledList } from 'react-native';
export type { ListRenderItem } from '@shopify/flash-list';
