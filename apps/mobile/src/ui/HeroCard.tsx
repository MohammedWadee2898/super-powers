import { Text, View } from 'react-native';

import { ltr } from './Ltr';
import { tokens } from './tokens';

/** The home hero: today's total, large, and an optional progress bar under it (navy in light, amber in dark; the bar's fill is the other of the two). */
export function HeroCard({ label, value, unit, progress, progressLabel }: { label: string; value: string; unit?: string; progress?: number | null; progressLabel?: string | null }) {
  const share = progress === null || progress === undefined ? null : Math.max(0, Math.min(1, progress));
  return (
    <View className={`${tokens.hero} ${tokens.gap.small}`} accessible accessibilityLabel={`${label}: ${value}${unit ? ` ${unit}` : ''}${progressLabel ? `، ${progressLabel}` : ''}`}>
      <Text className={tokens.text.heroLabel}>{label}</Text>
      <Text className={tokens.text.heroFigure} style={tokens.digits}>
        {ltr(value)}
        {unit ? ` ${unit}` : ''}
      </Text>
      {share !== null ? (
        <View className={tokens.gap.tight}>
          <View className="h-2 overflow-hidden rounded-full bg-hero-foreground/20">
            <View className="h-2 rounded-full bg-hero-progress" style={{ width: `${Math.round(share * 100)}%` }} />
          </View>
          {progressLabel ? <Text className={tokens.text.heroLabel}>{progressLabel}</Text> : null}
        </View>
      ) : null}
    </View>
  );
}
