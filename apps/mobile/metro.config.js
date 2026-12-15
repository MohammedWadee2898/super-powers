const { getDefaultConfig } = require('expo/metro-config');
const { withUniwindConfig } = require('uniwind/metro');

const config = getDefaultConfig(__dirname);

// The web app (EXPO_WEB_BUILD=1): expo-sqlite's web build keeps its database in a .wasm asset.
if (process.env.EXPO_WEB_BUILD === '1') {
  config.resolver.assetExts.push('wasm');
}

module.exports = withUniwindConfig(config, {
  cssEntryFile: './global.css',
  dtsFile: './uniwind-types.d.ts',
});
