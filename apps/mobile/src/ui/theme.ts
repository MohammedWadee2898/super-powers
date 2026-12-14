/**
 * Super Powers colours for the few places that need a raw value (status bar,
 * splash, native config, SVG icons). Screens use the theme tokens in
 * global.css instead; these mirror them.
 */
export const brandColors = {
  navy: '#0E1A2B',
  amber: '#F5A524',
  light: { background: '#F5F6F8', surface: '#FFFFFF', line: '#E2E6EC', foreground: '#0E1A2B', muted: '#5A6577', accent: '#0E1A2B', onAccent: '#FFFFFF', pay: '#147A47', owe: '#B8322A' },
  dark: { background: '#0B1424', surface: '#131F35', line: '#22304A', foreground: '#EEF2F7', muted: '#98A4B7', accent: '#F5A524', onAccent: '#0E1A2B', pay: '#4CC38A', owe: '#F07A70' },
} as const;
