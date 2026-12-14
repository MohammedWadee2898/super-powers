import { useColorScheme } from 'react-native';

import { brandColors } from './theme';

/** The raw colours of the current theme, for SVG icons (which take no classes). */
export function useKitColors() {
  return useColorScheme() === 'dark' ? brandColors.dark : brandColors.light;
}
