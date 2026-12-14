/* global jest */
// Native modules have no implementation under Jest. Gesture Handler and
// Worklets ship mocks for exactly this; Reanimated runs its JS version through
// the resolver set in jest.config.js.
require('react-native-gesture-handler/jestSetup');
// FlashList measures its layout natively; its own setup gives it a phone-sized one.
require('@shopify/flash-list/jestSetup');
jest.mock('react-native-worklets', () => require('react-native-worklets/src/mock'));
// expo-crypto is native; operation ids in tests come from Node's crypto.
jest.mock('expo-crypto', () => ({ randomUUID: () => require('crypto').randomUUID() }));
// The Keystore is native; tests keep its values in memory.
jest.mock('expo-secure-store', () => {
  const values = new Map();
  return {
    getItemAsync: async (key) => values.get(key) ?? null,
    setItemAsync: async (key, value) => {
      values.set(key, value);
    },
    deleteItemAsync: async (key) => {
      values.delete(key);
    },
  };
});
// Screens navigate through expo-router; tests check where they went.
jest.mock('expo-router', () => ({
  router: { push: jest.fn(), replace: jest.fn(), back: jest.fn() },
  useLocalSearchParams: jest.fn(() => ({})),
  usePathname: jest.fn(() => '/home'),
  Redirect: () => null,
  Stack: () => null,
}));
// Jest has no CSS step, so the theme's colour variables are missing and the UI
// library warns on every render. Those warnings are dropped; any other stays.
const themeNoise = [/Uniwind - We couldn't find your variable/, /\[colorKit\.RGB\]/, /is not a valid color or brush/, /is not a valid offset/];
for (const level of ['warn', 'error']) {
  const original = console[level];
  console[level] = (...args) => {
    if (typeof args[0] === 'string' && themeNoise.some((pattern) => pattern.test(args[0]))) {
      return;
    }
    original(...args);
  };
}
