import { createContext, type ReactNode } from 'react';
import { View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

/** True inside the signed-in frame, which already keeps to the safe area. */
export const FramedContext = createContext(false);

/** The signed-in frame: what stays on top (the status pills), the screens, and the tab bar under them. */
export function AppFrame({ top, bottom, children }: { top: ReactNode; bottom: ReactNode; children: ReactNode }) {
    return (
        // The theme background is on a View, as in Screen (SafeAreaView's classes do not survive a prerendered page).
        <View className="flex-1 bg-background">
            <SafeAreaView className="flex-1" edges={['top', 'bottom']}>
                {top}
                <View className="flex-1">
                    <FramedContext.Provider value>{children}</FramedContext.Provider>
                </View>
                {bottom}
            </SafeAreaView>
        </View>
    );
}
