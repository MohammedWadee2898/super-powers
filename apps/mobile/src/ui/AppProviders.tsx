import { HeroUINativeProvider } from 'heroui-native/provider';
import type { ReactNode } from 'react';
import { StyleSheet } from 'react-native';
import { GestureHandlerRootView } from 'react-native-gesture-handler';

/** Everything the kit's parts need around the app; the app is right to left. */
export function AppProviders({ children }: { children: ReactNode }) {
  return (
    <GestureHandlerRootView style={styles.root}>
      <HeroUINativeProvider config={{ isRTL: true, devInfo: { stylingPrinciples: false } }}>{children}</HeroUINativeProvider>
    </GestureHandlerRootView>
  );
}

const styles = StyleSheet.create({ root: { flex: 1 } });
