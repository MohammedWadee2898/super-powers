const expoPreset = require('jest-expo/android/jest-preset');

/** @type {import('jest').Config} */
module.exports = {
  preset: 'jest-expo/android',
  // The UI kit's libraries ship ES modules; let Babel compile them as it does Expo's.
  transformIgnorePatterns: expoPreset.transformIgnorePatterns.map((pattern) =>
    pattern.startsWith('/node_modules/(?!(') ? pattern.replace('/node_modules/(?!(', '/node_modules/(?!(heroui-native|uniwind|tailwind-variants|tailwind-merge|@shopify/flash-list|') : pattern,
  ),
  moduleNameMapper: {
    '^@/(.*)$': '<rootDir>/src/$1',
    '\\.css$': '<rootDir>/__tests__/support/styleStub.js',
  },
  // Reanimated's own resolver picks its JS (non-native) modules under Jest.
  resolver: 'react-native-reanimated/jest/resolver',
  setupFiles: ['<rootDir>/__tests__/support/setup.js'],
  testPathIgnorePatterns: ['/node_modules/', '/__tests__/support/'],
};
