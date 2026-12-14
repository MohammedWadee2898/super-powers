/* global jest */
// Native modules have no implementation under Jest. Gesture Handler and
// Worklets ship mocks for exactly this; Reanimated runs its JS version through
// the resolver set in jest.config.js.
require('react-native-gesture-handler/jestSetup');
jest.mock('react-native-worklets', () => require('react-native-worklets/src/mock'));
// expo-crypto is native; operation ids in tests come from Node's crypto.
jest.mock('expo-crypto', () => ({ randomUUID: () => require('crypto').randomUUID() }));
