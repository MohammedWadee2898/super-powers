/**
 * The kit's look in one place («الجولة السريعة»): surfaces, radii, spacing,
 * sizes and type, as Uniwind classes over the colour tokens in global.css.
 * Changing the look is a change to this file and global.css, never to a screen.
 */
export const tokens = {
  /** A card or a list row on the page: solid surface, 1px hairline, radius 16. */
  tile: 'rounded-2xl border border-line bg-surface px-4 py-3',
  /** The reading being typed: an amber border. */
  focusTile: 'rounded-2xl border-2 border-amber bg-surface px-4 py-4',
  /** The home hero: navy in light, amber in dark. */
  hero: 'rounded-2xl bg-hero px-5 py-5',
  /** The light chip a company logo sits on, so it reads in dark mode too. */
  logoChip: 'rounded-xl bg-white p-1',
  screenPadding: 'px-4 py-4',
  footer: 'gap-2 border-t border-line bg-background px-4 pb-4 pt-3',
  gap: { tight: 'gap-1', small: 'gap-2', medium: 'gap-3', large: 'gap-4', wide: 'gap-6' },
  font: { regular: 'font-readex', medium: 'font-readex-medium', bold: 'font-readex-bold' },
  text: {
    label: 'font-readex text-sm text-muted',
    body: 'font-readex text-base text-foreground',
    title: 'font-readex-medium text-base text-foreground',
    detail: 'font-readex text-sm text-muted',
    figure: 'font-readex-bold text-xl',
    figureLarge: 'font-readex-bold text-3xl',
    amount: 'font-bold text-[44px] leading-[52px] text-foreground',
    brand: 'font-readex-bold text-lg text-foreground',
    heroLabel: 'font-readex text-sm text-hero-foreground opacity-80',
    heroFigure: 'font-bold text-[34px] leading-[42px] text-hero-foreground',
  },
  tone: { neutral: 'text-foreground', pay: 'text-pay', owe: 'text-owe', warn: 'text-warning' },
  soft: { neutral: 'bg-default', pay: 'bg-pay-soft', owe: 'bg-owe-soft', warn: 'bg-warn-soft' },
  /** List rows are 62dp; every touch target at least 48dp; the main key 54dp. */
  rowHeight: 'min-h-[62px]',
  touchHeight: 'min-h-12',
  primaryKey: 'h-[54px] rounded-2xl',
  key: 'min-h-12 rounded-[14px]',
  readingInput: 'h-16 rounded-[14px] border border-line bg-field px-4 font-bold text-3xl text-foreground',
  pill: 'flex-row items-center gap-1 rounded-full px-3 py-1',
  /**
   * Tabular Latin digits for the figures that change while read (amount,
   * hero, reading input). Readex Pro has proportional digits, no tnum and no
   * ₪, so those three use the system font (Roboto on Android) in bold.
   */
  digits: { fontVariant: ['tabular-nums'] as ('tabular-nums')[] },
  tabBar: 'flex-row border-t border-line bg-surface px-2 pb-2 pt-1',
  tabActive: 'rounded-full bg-amber px-5 py-1',
  tabIdle: 'rounded-full px-5 py-1',
} as const;

export type Gap = keyof typeof tokens.gap;
