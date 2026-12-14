import build from './build.json';

/**
 * Build identity and the one address the app knows before a company is chosen.
 * app.config.ts reads the same build.json, so the native versionCode and the
 * X-App-Build header can never disagree.
 */

/** Shown to people (Android versionName). */
export const APP_VERSION: string = build.version;

/**
 * Android versionCode and the X-App-Build header. The last Flutter build is 9;
 * this app installs over it as an update, so it must stay above 9.
 */
export const APP_BUILD: number = build.build;

/**
 * The platform's central API, used only for GET /tenants/resolve. Every other
 * request goes to the company's own api_base_url from that response.
 * EXPO_PUBLIC_PLATFORM_API_URL overrides it at build time (staging, local).
 */
export const PLATFORM_API_URL: string = process.env.EXPO_PUBLIC_PLATFORM_API_URL ?? 'https://superpowers.laravel.cloud/api/v2';
