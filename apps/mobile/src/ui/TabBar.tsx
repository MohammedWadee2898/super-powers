import { Pressable, Text, View } from 'react-native';

import { Icon, type IconName } from './icons';
import { brandColors } from './theme';
import { tokens } from './tokens';
import { useKitColors } from './useKitColors';

export interface TabItem {
  key: string;
  label: string;
  icon: IconName;
  active: boolean;
  onPress: () => void;
}

/** The bottom tab bar: four tabs at most; the active one has an amber pill (navy icon) behind its icon. */
export function TabBar({ tabs }: { tabs: TabItem[] }) {
  const colors = useKitColors();
  return (
    <View className={tokens.tabBar} accessibilityRole="tablist">
      {tabs.map((tab) => (
        <Pressable
          key={tab.key}
          onPress={tab.onPress}
          className={`flex-1 items-center ${tokens.gap.tight} ${tokens.touchHeight} justify-center pt-1`}
          accessibilityRole="tab"
          accessibilityLabel={tab.label}
          accessibilityState={{ selected: tab.active }}
        >
          <View className={tab.active ? tokens.tabActive : tokens.tabIdle}>
            <Icon name={tab.icon} color={tab.active ? brandColors.navy : colors.muted} />
          </View>
          <Text className={`${tab.active ? tokens.font.medium : tokens.font.regular} text-xs ${tab.active ? 'text-foreground' : 'text-muted'}`}>{tab.label}</Text>
        </Pressable>
      ))}
    </View>
  );
}
