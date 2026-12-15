import { useContext, type ReactNode } from 'react';
import { ScrollView, View } from 'react-native';
import { SafeAreaView } from 'react-native-safe-area-context';

import { FramedContext } from './AppFrame';
import { QuietKey } from './Keys';
import { tokens } from './tokens';
import { Heading } from './Typography';

interface ScreenProps {
    children: ReactNode;
    /** The screen's title, shown as its header. */
    title?: string;
    /** Shows a back key in the header. */
    onBack?: () => void;
    /** Scrolls the content; off for screens that hold their own list. */
    scroll?: boolean;
    /** Stays under the content (the main action), fixed at the bottom. */
    footer?: ReactNode;
}

/** A full screen on the theme background, inside the safe area. */
export function Screen({ children, title, onBack, scroll = false, footer }: ScreenProps) {
    const framed = useContext(FramedContext);
    const header =
        title || onBack ? (
            <View className={`flex-row items-center ${tokens.gap.small}`}>
                {onBack ? <QuietKey onPress={onBack}>رجوع</QuietKey> : null}
                {title ? <Heading>{title}</Heading> : null}
            </View>
        ) : null;

    // The theme background is on a View: SafeAreaView's classes are missing from a page rendered at build
    // time (the web sign-in), and hydration never adds them, which left dark mode on a light ground.
    return (
        <View className="flex-1 bg-background">
            <SafeAreaView className="flex-1" edges={framed ? [] : ['top', 'bottom', 'left', 'right']}>
                {scroll ? (
                    <ScrollView contentContainerClassName={`${tokens.gap.large} ${tokens.screenPadding}`} keyboardShouldPersistTaps="handled">
                        {header}
                        {children}
                    </ScrollView>
                ) : (
                    <View className={`flex-1 ${tokens.gap.large} ${tokens.screenPadding}`}>
                        {header}
                        {children}
                    </View>
                )}
                {footer ? <View className={tokens.footer}>{footer}</View> : null}
            </SafeAreaView>
        </View>
    );
}
