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
  {
    // The web build's stand-ins for animation libraries (metro.config.js) do on purpose what the
    // React Compiler rules forbid in app code: module-level tracking and values kept outside React.
    files: ['web-shims/**'],
    rules: { 'react-hooks/globals': 'off', 'react-hooks/immutability': 'off', 'react-hooks/refs': 'off' },
  },
  {
    // The look lives in src/ui (tokens.ts and global.css) so the owner's final
    // style is a swap of tokens: screens pass no classes or inline styles.
    files: ['app/**/*.tsx'],
    rules: {
      'no-restricted-syntax': [
        'error',
        {
          selector: "JSXAttribute[name.name=/^(className|style|contentContainerClassName|contentContainerStyle)$/]",
          message: 'Screens take their look from @/ui parts; add or change a part in src/ui instead.',
        },
      ],
    },
  },
]);
