import { PLATFORM_API_URL } from './app';

/** Where the app asks which company a code belongs to: the platform's API (platformApi.web.ts: the page's own site). */
export function platformApiUrl(): string {
  return PLATFORM_API_URL;
}
