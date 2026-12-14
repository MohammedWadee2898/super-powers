/* global jest */
// Native modules have no implementation under Jest. Gesture Handler and
// Worklets ship mocks for exactly this; Reanimated runs its JS version through
// the resolver set in jest.config.js.
require('react-native-gesture-handler/jestSetup');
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
  Redirect: () => null,
  Stack: () => null,
}));
