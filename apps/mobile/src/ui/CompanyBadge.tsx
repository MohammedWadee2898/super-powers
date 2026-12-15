import { Image, Text, View } from 'react-native';

import { tokens } from './tokens';

/**
 * The company's name and its one small logo. The logo sits on a light chip so
 * it reads in dark mode too; no other company styling is applied.
 */
export function CompanyBadge({ name, logoUrl }: { name: string; logoUrl?: string | null }) {
  return (
    <View className="flex-row items-center gap-3">
      {logoUrl ? (
        <View className={tokens.logoChip}>
          <Image source={{ uri: logoUrl }} style={{ width: 36, height: 36 }} resizeMode="contain" accessibilityIgnoresInvertColors accessible={false} />
        </View>
      ) : null}
      <Text className={`flex-1 ${tokens.text.brand}`} numberOfLines={1}>
        {/* A name not known yet keeps its line, so nothing moves when it arrives. */}
        {name || '\u00a0'}
      </Text>
    </View>
  );
}
