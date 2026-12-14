const path = require('path');
const { getDefaultConfig } = require('expo/metro-config');
const { withUniwindConfig } = require('uniwind/metro');

const config = getDefaultConfig(__dirname);

// The screenshot preview (APP_PREVIEW_WEB=1, preview/screenshots.mjs): expo-sqlite's web build keeps its
// database in a .wasm asset, and expo-secure-store, which has no web build, is replaced by a stand-in.
if (process.env.APP_PREVIEW_WEB === '1') {
  config.resolver.assetExts.push('wasm');
  config.resolver.resolveRequest = (context, moduleName, platform) =>
    platform === 'web' && moduleName === 'expo-secure-store'
      ? { type: 'sourceFile', filePath: path.join(__dirname, 'preview/secure-store.js') }
      : context.resolveRequest(context, moduleName, platform);
}

module.exports = withUniwindConfig(config, {
  cssEntryFile: './global.css',
  dtsFile: './uniwind-types.d.ts',
});
