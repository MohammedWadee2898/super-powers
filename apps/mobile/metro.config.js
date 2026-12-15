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

// The web app runs no animation (web-shims/reanimated.js explains why): Reanimated and worklets are
// replaced in the web build only, and Gesture Handler is told there is no Reanimated. Phones are untouched.
if (process.env.EXPO_WEB_BUILD === '1') {
  const shims = {
    'react-native-reanimated': path.resolve(__dirname, 'web-shims/reanimated.js'),
    'react-native-worklets': path.resolve(__dirname, 'web-shims/worklets.js'),
  };
  const gestureBridge = path.join('react-native-gesture-handler', 'lib', 'module', 'handlers', 'gestures', 'reanimatedWrapper.js');
  const upstream = finalConfig.resolver.resolveRequest;
  finalConfig.resolver.resolveRequest = (context, moduleName, platform) => {
    if (platform === 'web' && shims[moduleName]) {
      return { type: 'sourceFile', filePath: shims[moduleName] };
    }
    const resolved = upstream ? upstream(context, moduleName, platform) : context.resolveRequest(context, moduleName, platform);
    if (platform === 'web' && resolved.type === 'sourceFile' && resolved.filePath.endsWith(gestureBridge)) {
      return { type: 'sourceFile', filePath: path.resolve(__dirname, 'web-shims/gesture-handler-reanimated.js') };
    }
    return resolved;
  };
}

module.exports = finalConfig;
