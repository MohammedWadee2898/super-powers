import { Image, Text, View } from 'react-native';

/**
 * The company's name and its one small logo. The logo sits on a light chip so
 * it reads in dark mode too; no other company styling is applied.
 */
export function CompanyBadge({ name, logoUrl }: { name: string; logoUrl?: string | null }) {
  return (
    <View className="flex-row items-center gap-3">
      {logoUrl ? (
        <View className="rounded-xl bg-white p-1">
          <Image source={{ uri: logoUrl }} style={{ width: 36, height: 36 }} resizeMode="contain" accessibilityIgnoresInvertColors accessible={false} />
        </View>
      ) : null}
      <Text className="flex-1 text-lg font-bold text-foreground" numberOfLines={1}>
        {name}
      </Text>
    </View>
  );
}
