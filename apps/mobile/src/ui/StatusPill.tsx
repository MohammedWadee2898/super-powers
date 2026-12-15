import { Chip } from 'heroui-native/chip';

export type StatusTone = 'neutral' | 'good' | 'warn' | 'bad' | 'info';

const chipColor = { neutral: 'default', good: 'success', warn: 'warning', bad: 'danger', info: 'accent' } as const;

/** A short state label: «جاهزة»، «غير مؤكدة»، «مرفوضة». */
export function StatusPill({ label, tone = 'neutral' }: { label: string; tone?: StatusTone }) {
  return (
    <Chip variant="soft" size="sm" color={chipColor[tone]} accessibilityLabel={label}>
      <Chip.Label>{label}</Chip.Label>
    </Chip>
  );
}
