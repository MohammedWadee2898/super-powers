const path = require('path');
const { getDefaultConfig } = require('expo/metro-config');
const { withUniwindConfig } = require('uniwind/metro');

const config = getDefaultConfig(__dirname);

// The web app (EXPO_WEB_BUILD=1): expo-sqlite's web build keeps its database in a .wasm asset.
if (process.env.EXPO_WEB_BUILD === '1') {
  config.resolver.assetExts.push('wasm');
}

const finalConfig = withUniwindConfig(config, {
  cssEntryFile: './global.css',
  dtsFile: './uniwind-types.d.ts',
});

// The web app runs no animation and no swipe gesture (web-shims/ explains why): Reanimated, worklets
// and Gesture Handler are replaced in the web build only. Phones are untouched.
if (process.env.EXPO_WEB_BUILD === '1') {
  const shims = {
    'react-native-reanimated': path.resolve(__dirname, 'web-shims/reanimated.js'),
    'react-native-worklets': path.resolve(__dirname, 'web-shims/worklets.js'),
    'react-native-gesture-handler': path.resolve(__dirname, 'web-shims/gesture-handler.js'),
  };
  const upstream = finalConfig.resolver.resolveRequest;
  finalConfig.resolver.resolveRequest = (context, moduleName, platform) => {
    if (platform === 'web' && shims[moduleName]) {
      return { type: 'sourceFile', filePath: shims[moduleName] };
    }
    return upstream ? upstream(context, moduleName, platform) : context.resolveRequest(context, moduleName, platform);
  };
}

module.exports = finalConfig;
