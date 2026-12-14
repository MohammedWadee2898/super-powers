/**
 * Super Powers colours for the few places that need a raw value (status bar,
 * splash, native config). Screens use the theme tokens in global.css instead.
 */
export const brandColors = {
  navy: '#14213D',
  amber: '#F5A524',
  light: { background: '#F6F7FA', foreground: '#14213D', accent: '#14213D' },
  dark: { background: '#0B1222', foreground: '#EEF1F7', accent: '#F5A524' },
} as const;
