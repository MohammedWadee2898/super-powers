import type { ExpoConfig } from 'expo/config';

import build from './src/config/build.json';

const config: ExpoConfig = {
  name: 'Super Powers',
  slug: 'super-powers',
  scheme: 'superpowers',
  version: build.version,
  // The web app (served at /app on each company's domain) is built with EXPO_WEB_BUILD=1; the APK without it.
  platforms: process.env.EXPO_WEB_BUILD === '1' ? ['android', 'ios', 'web'] : ['android', 'ios'],
  orientation: 'portrait',
  userInterfaceStyle: 'automatic',
  // Same package id as the Flutter app (owner decision D1), so it installs over it as an update.
  android: {
    package: build.androidPackage,
    versionCode: build.build,
    // The field database and tokens must not leave the phone through Android backups.
    allowBackup: false,
  },
  // Android only for now (owner decision D5); iOS stays buildable but untested.
  ios: {
    bundleIdentifier: build.androidPackage,
    buildNumber: String(build.build),
    supportsTablet: false,
  },
  plugins: [
    'expo-router',
    'expo-sqlite',
    'expo-secure-store',
    // Readex Pro (SIL OFL, assets/fonts/OFL.txt), bundled at build time, one family per weight.
    ['expo-font', { fonts: ['./assets/fonts/ReadexPro_400Regular.ttf', './assets/fonts/ReadexPro_500Medium.ttf', './assets/fonts/ReadexPro_700Bold.ttf'] }],
    // Arabic only: the whole app is laid out right to left on every phone.
    ['expo-localization', { supportsRTL: true, forcesRTL: true, supportedLocales: ['ar'] }],
  ],
  // The web app is exported as static pages: the sign-in and company-code screens paint before any script runs (app/+html.tsx is the page).
  ...(process.env.EXPO_WEB_BUILD === '1' ? { web: { output: 'static' as const } } : {}),
  experiments: {
    typedRoutes: true,
    // The web app lives at /app on each company's domain (Laravel serves it, same origin as the API).
    ...(process.env.EXPO_WEB_BUILD === '1' ? { baseUrl: '/app' } : {}),
  },
};

export default config;
