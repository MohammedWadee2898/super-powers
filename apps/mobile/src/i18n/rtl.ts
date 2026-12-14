import { I18nManager } from 'react-native';

/**
 * The app is Arabic only, so it is right to left on every phone, whatever the
 * phone's language. expo-localization's `forcesRTL` sets this natively before
 * the first frame; this call keeps it set if that ever changes.
 */
export function forceRightToLeft(): void {
  if (!I18nManager.isRTL) {
    I18nManager.allowRTL(true);
    I18nManager.forceRTL(true);
  }
}
