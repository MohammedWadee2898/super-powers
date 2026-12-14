import { Text, View } from 'react-native';

import { Icon } from './icons';
import { ltr } from './Ltr';
import { tokens } from './tokens';
import { useKitColors } from './useKitColors';

/**
 * Always visible at the top of the signed-in screens: whether the server
 * answers, and how many readings and operations wait on the phone.
 */
export function StatusStrip({ online, pending, onlineLabel, offlineLabel, pendingLabel }: { online: boolean; pending: number; onlineLabel: string; offlineLabel: string; pendingLabel: (count: string) => string }) {
  const colors = useKitColors();
  return (
    <View className={`flex-row ${tokens.gap.small} px-4 pt-2`}>
      <View className={`${tokens.pill} ${online ? tokens.soft.pay : tokens.soft.owe}`} accessible accessibilityLabel={online ? onlineLabel : offlineLabel}>
        <Icon name={online ? 'cloud' : 'cloudOff'} color={online ? colors.pay : colors.owe} size={16} />
        <Text className={`${tokens.font.medium} text-xs ${online ? tokens.tone.pay : tokens.tone.owe}`}>{online ? onlineLabel : offlineLabel}</Text>
      </View>
      <View className={`${tokens.pill} ${pending > 0 ? tokens.soft.warn : tokens.soft.neutral}`} accessible accessibilityLabel={pendingLabel(String(pending))}>
        <Icon name="upload" color={colors.foreground} size={16} />
        <Text className={`${tokens.font.medium} text-xs text-foreground`}>{pendingLabel(ltr(pending))}</Text>
      </View>
    </View>
  );
}
