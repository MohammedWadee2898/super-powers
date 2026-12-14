// https://docs.expo.dev/guides/using-eslint/
const { defineConfig } = require('eslint/config');
const expoConfig = require('eslint-config-expo/flat');

module.exports = defineConfig([
  expoConfig,
  {
    ignores: ['dist/*', 'android/*', 'ios/*', '.expo/*', 'uniwind-types.d.ts'],
  },
  {
    // Screens take their parts from the app's kit, never from the UI library,
    // so replacing the library touches src/ui only (MOBILE-APP.md section 2.1).
    ignores: ['src/ui/**'],
    rules: {
      'no-restricted-imports': [
        'error',
        {
          paths: [{ name: 'heroui-native', message: "Import UI parts from '@/ui', not from heroui-native." }],
          patterns: [{ group: ['heroui-native/*'], message: "Import UI parts from '@/ui', not from heroui-native." }],
        },
      ],
    },
  },
]);
