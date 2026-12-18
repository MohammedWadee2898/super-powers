# Super Powers mobile app (Expo)

The field app: React Native (Expo) on API v2. It replaced the Flutter app, which
was removed from the repository (its code is in git history up to `c2099a0`;
installed copies still use `/api/mobile/v1`). The plan is
`docs/saas/api-v2/MOBILE-APP.md`; the screens are in `SCREENS.md` and the API in
`openapi.yaml` (same folder). An independent npm project: run everything here.

```sh
npm ci
npm run typecheck && npm run lint && npm test
```

## Run on a phone or emulator

A development build, not Expo Go (native modules). Needs Android Studio / the SDK.

```sh
npx expo run:android            # prebuild + build + install the debug app
npx expo start                  # Metro only, for an installed development build
```

`EXPO_PUBLIC_PLATFORM_API_URL` overrides the platform API used for the company code
(default in `src/config/app.ts`).

## Android release APK

No EAS and no expo-updates for now: the release is a signed APK on a GitHub
Release, as with the Flutter app. `android/` and `ios/` are generated, never committed.

```sh
npx expo prebuild --platform android --clean
cd android && ./gradlew assembleRelease
```

The generated project signs release builds with the debug key. A real release
must be signed with the owner's key, the same one as the Flutter app (same package
id `com.abuzayed.powercollect`, so it installs over it as an update); that key will
come from GitHub secrets in a release job and is never committed. Raise `build` in
`src/config/build.json` for every release (it is the versionCode and `X-App-Build`).
