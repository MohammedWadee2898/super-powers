/**
 * The kit's look in one place: surfaces, radii, spacing and type sizes, as
 * Uniwind classes over the theme colours in global.css. The owner has not
 * chosen the final style yet; changing it is a change to this file (and the
 * colour variables in global.css), never to a screen.
 */
export const tokens = {
  /** A raised block on the page: a list row, a card of a list. */
  tile: 'rounded-2xl bg-surface px-4 py-3',
  /** The light chip a company logo sits on, so it reads in dark mode too. */
  logoChip: 'rounded-xl bg-white p-1',
  screenPadding: 'px-5 py-6',
  footer: 'gap-3 border-t border-border bg-background px-5 py-4',
  gap: { tight: 'gap-1', small: 'gap-2', medium: 'gap-3', large: 'gap-4', wide: 'gap-6' },
  text: {
    label: 'text-sm text-muted',
    body: 'text-base text-foreground',
    title: 'text-base font-semibold text-foreground',
    detail: 'text-sm text-muted',
    figure: 'text-xl font-bold',
    figureLarge: 'text-3xl font-bold',
    brand: 'text-lg font-bold text-foreground',
  },
  tone: { neutral: 'text-foreground', pay: 'text-success', owe: 'text-danger', warn: 'text-warning' },
  rowHeight: 'min-h-16',
  touchHeight: 'min-h-12',
} as const;

export type Gap = keyof typeof tokens.gap;
